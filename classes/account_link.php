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

/**
 * The VECOS account linked by a Moodle user.
 *
 * No VECOS password ever enters Moodle: the teacher confirms a short code on VECOS, and the plugin keeps only the refresh token,
 * encrypted. Courses sent arrive in that VECOS account (the token subject).
 *
 * @package    local_vecos
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class account_link {
    /** The table. */
    const TABLE = 'local_vecos_link';

    /**
     * The link of a user, if any.
     *
     * @param int $userid
     * @return \stdClass|null
     */
    public static function get(int $userid): ?\stdClass {
        global $DB;
        $link = $DB->get_record(self::TABLE, ['userid' => $userid]);
        return $link ?: null;
    }

    /**
     * The claims of an access token (the signature is not checked: the token has just arrived from the identity server over HTTPS).
     *
     * @param string $jwt
     * @return array
     */
    public static function claims(string $jwt): array {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return [];
        }
        $json = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/')), true);
        return is_array($json) ? $json : [];
    }

    /**
     * Saves the link once the code is confirmed.
     *
     * @param int $userid
     * @param array $tokens the identity server response (access_token, refresh_token)
     * @return \stdClass
     */
    public static function save(int $userid, array $tokens): \stdClass {
        global $DB;
        if (empty($tokens['access_token']) || empty($tokens['refresh_token'])) {
            throw new \moodle_exception('error_vecos', 'local_vecos', '', 'incomplete tokens');
        }
        $claims = self::claims($tokens['access_token']);
        if (($claims['azp'] ?? '') !== client::CLIENT_ID || empty($claims['sub'])) {
            throw new \moodle_exception('error_vecos', 'local_vecos', '', 'unexpected token');
        }
        $now = time();
        $link = (object) [
            'userid' => $userid,
            'sub' => substr((string) $claims['sub'], 0, 64),
            'displayname' => \core_text::substr((string) ($claims['name'] ?? $claims['preferred_username'] ?? ''), 0, 255),
            'token' => \core\encryption::encrypt($tokens['refresh_token']),
            'timemodified' => $now,
        ];
        if ($previous = self::get($userid)) {
            $link->id = $previous->id;
            $DB->update_record(self::TABLE, $link);
            try {
                $old = \core\encryption::decrypt($previous->token);
                if ($old !== $tokens['refresh_token']) {
                    client::logout($old);
                }
            } catch (\Throwable $e) {
                debugging('local_vecos: previous VECOS session not closed', DEBUG_DEVELOPER);
            }
        } else {
            $link->timecreated = $now;
            $link->id = $DB->insert_record(self::TABLE, $link);
        }
        return $link;
    }

    /**
     * A fresh access token for this user. The refresh token rotates each time.
     *
     * @param int $userid
     * @return string
     */
    public static function access_token(int $userid): string {
        global $DB;
        $link = self::get($userid);
        if (!$link) {
            throw new \moodle_exception('link_missing', 'local_vecos');
        }
        [$status, $json] = client::refresh(\core\encryption::decrypt($link->token));
        if ($status === 400 && in_array($json['error'] ?? '', ['invalid_grant', 'unauthorized_client', 'invalid_client'], true)) {
            // The session ended on the VECOS side (unlinked elsewhere, account disabled, unused for too long): link again.
            $DB->delete_records(self::TABLE, ['id' => $link->id]);
            throw new \moodle_exception('link_lost', 'local_vecos');
        }
        if ($status !== 200 || empty($json['access_token'])) {
            throw new \moodle_exception(
                'error_vecos',
                'local_vecos',
                '',
                (string) ($json['error_description'] ?? $json['error'] ?? $status)
            );
        }
        if (!empty($json['refresh_token'])) {
            $DB->update_record(self::TABLE, (object) ['id' => $link->id,
                'token' => \core\encryption::encrypt($json['refresh_token']), 'timemodified' => time()]);
        }
        return $json['access_token'];
    }

    /**
     * Unlinks: ends the session on the VECOS side and deletes the token.
     *
     * @param int $userid
     */
    public static function unlink(int $userid): void {
        global $DB;
        if ($link = self::get($userid)) {
            try {
                client::logout(\core\encryption::decrypt($link->token));
            } catch (\Throwable $e) {
                debugging('local_vecos: VECOS session not closed', DEBUG_DEVELOPER);
            }
            $DB->delete_records(self::TABLE, ['id' => $link->id]);
        }
    }
}
