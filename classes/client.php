<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_vecos;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/filelib.php');

/**
 * HTTP calls made by the plugin: to the VECOS sign-in (OAuth 2.0 device authorization grant) and to the VECOS
 * service (the /v1/moodle/* routes only). Only Moodle calls VECOS; VECOS never calls Moodle.
 *
 * @package    local_vecos
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class client {
    /** The public VECOS client for this plugin: device authorization grant only. */
    const CLIENT_ID = 'vecos-moodle';
    /** Requested scopes: `moodle` (the /v1/moodle/* routes) and `offline_access` (the link survives between sessions). */
    const SCOPE = 'openid moodle offline_access';
    /** The default VECOS address. */
    const DEFAULT_URL = 'https://start.vecos.us';

    /**
     * The VECOS address, without a trailing slash.
     *
     * @return string
     */
    public static function base_url(): string {
        $url = trim((string) get_config('local_vecos', 'serviceurl'));
        return rtrim($url !== '' ? $url : self::DEFAULT_URL, '/');
    }

    /**
     * The OpenID Connect endpoint of the "vecos" realm.
     *
     * @return string
     */
    public static function oidc_endpoint(): string {
        return self::base_url() . '/auth/realms/vecos/protocol/openid-connect';
    }

    /**
     * Posts a form to the identity server.
     *
     * @param string $url
     * @param array $fields
     * @return array [HTTP status, decoded JSON response]
     */
    public static function post_form(string $url, array $fields): array {
        $curl = new \curl();
        $curl->setHeader(['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json']);
        $body = $curl->post($url, http_build_query($fields, '', '&'), ['CURLOPT_TIMEOUT' => 30]);
        $status = (int) ($curl->get_info()['http_code'] ?? 0);
        $json = json_decode((string) $body, true);
        return [$status, is_array($json) ? $json : []];
    }

    /**
     * Requests a device code (RFC 8628).
     *
     * @return array device_code, user_code, verification_uri, verification_uri_complete, expires_in, interval
     */
    public static function request_device_code(): array {
        [$status, $json] = self::post_form(
            self::oidc_endpoint() . '/auth/device',
            ['client_id' => self::CLIENT_ID, 'scope' => self::SCOPE]
        );
        if ($status !== 200 || empty($json['device_code']) || empty($json['user_code'])) {
            throw new \moodle_exception(
                'error_vecos',
                'local_vecos',
                '',
                (string) ($json['error_description'] ?? $json['error'] ?? $status)
            );
        }
        return $json;
    }

    /**
     * Asks once whether the device code has been confirmed.
     *
     * @param string $devicecode
     * @return array [status, response]: 200 with the tokens, or 400 with an error
     *     (authorization_pending, slow_down, expired_token, access_denied)
     */
    public static function poll_device_code(string $devicecode): array {
        return self::post_form(self::oidc_endpoint() . '/token', [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:device_code',
            'client_id' => self::CLIENT_ID,
            'device_code' => $devicecode,
        ]);
    }

    /**
     * Gets a new access token from the refresh token.
     *
     * @param string $refreshtoken
     * @return array [status, response]
     */
    public static function refresh(string $refreshtoken): array {
        return self::post_form(self::oidc_endpoint() . '/token', [
            'grant_type' => 'refresh_token',
            'client_id' => self::CLIENT_ID,
            'refresh_token' => $refreshtoken,
        ]);
    }

    /**
     * Ends the offline session on the VECOS side (unlink).
     *
     * @param string $refreshtoken
     */
    public static function logout(string $refreshtoken): void {
        self::post_form(self::oidc_endpoint() . '/logout', ['client_id' => self::CLIENT_ID, 'refresh_token' => $refreshtoken]);
    }

    /**
     * Calls the VECOS service.
     *
     * @param string $method GET, POST or PUT
     * @param string $path starting with /v1/moodle/
     * @param string $accesstoken
     * @param string|null $body a binary body
     * @param array $headers extra headers
     * @return array [status, decoded JSON response or null, raw response]
     */
    public static function call(
        string $method,
        string $path,
        string $accesstoken,
        ?string $body = null,
        array $headers = []
    ): array {
        if (strpos($path, '/v1/moodle/') !== 0) {
            throw new \coding_exception('The plugin only calls the /v1/moodle/ routes of VECOS.');
        }
        $curl = new \curl();
        $curl->setHeader(array_merge(['Authorization: Bearer ' . $accesstoken, 'Accept: application/json'], $headers));
        $url = self::base_url() . $path;
        $options = ['CURLOPT_TIMEOUT' => 900, 'CURLOPT_CONNECTTIMEOUT' => 20];
        if ($method === 'GET') {
            $raw = $curl->get($url, [], $options);
        } else {
            if ($method !== 'POST') {
                $options['CURLOPT_CUSTOMREQUEST'] = $method;
            }
            $raw = $curl->post($url, (string) $body, $options);
        }
        if ($curl->get_errno()) {
            throw new \moodle_exception('error_network', 'local_vecos', '', $curl->error);
        }
        $status = (int) ($curl->get_info()['http_code'] ?? 0);
        $json = json_decode((string) $raw, true);
        return [$status, is_array($json) ? $json : null, (string) $raw];
    }

    /**
     * The error message of a service response (RFC 7807), for the log and the screen.
     *
     * @param int $status
     * @param array|null $json
     * @return string
     */
    public static function reason(int $status, ?array $json): string {
        $detail = $json['detail'] ?? $json['title'] ?? $json['message'] ?? '';
        return trim($status . ' ' . (is_string($detail) ? $detail : ''));
    }
}
