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
 * Writes the texts of a VECOS version into the backup of the original course.
 *
 * It follows the same rule as the VECOS web page: a changed field keeps its formatting when each change can be replayed on the
 * original HTML and the resulting text is exactly the version text; otherwise it is rewritten as plain paragraphs, without losing
 * its images or videos. Field names in the version (champs, champ, changements, genre, avant, apres...) are part of the VECOS API.
 *
 * @package    local_vecos
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rewriter {
    /** Named entities that are decoded. */
    const ENTITIES = [
        'lt' => '<', 'gt' => '>', 'amp' => '&', 'quot' => '"', 'apos' => "'", 'nbsp' => "\u{00A0}",
        'eacute' => 'é', 'egrave' => 'è', 'ecirc' => 'ê', 'euml' => 'ë', 'agrave' => 'à', 'acirc' => 'â', 'auml' => 'ä',
        'ccedil' => 'ç', 'icirc' => 'î', 'iuml' => 'ï', 'ocirc' => 'ô', 'ouml' => 'ö', 'ugrave' => 'ù', 'ucirc' => 'û',
        'uuml' => 'ü', 'oelig' => 'œ', 'aelig' => 'æ', 'Eacute' => 'É', 'Egrave' => 'È', 'Ecirc' => 'Ê', 'Agrave' => 'À',
        'Ccedil' => 'Ç', 'laquo' => '«', 'raquo' => '»', 'rsquo' => '’', 'lsquo' => '‘', 'ldquo' => '“', 'rdquo' => '”',
        'hellip' => '…', 'ndash' => '–', 'mdash' => '—', 'deg' => '°', 'euro' => '€', 'copy' => '©', 'shy' => '',
    ];
    /** Tags that read as a line break. */
    const BLOCKS = '/^(p|div|br|li|ul|ol|h[1-6]|tr|td|th|table|blockquote|section|article|hr)$/i';
    /** Void tags. */
    const VOIDS = '/^(br|img|hr|input|source|track|wbr|area|col|embed|meta|link|param)$/i';
    /** Blocks that can wrap a passage. */
    const WRAPPERS = '/^(p|div|blockquote|li|h[1-6]|td|th)$/i';
    /** The format field of each text field. */
    const FORMATS = ['summary' => 'summaryformat', 'intro' => 'introformat', 'content' => 'contentformat'];

    /**
     * An entity: its character, or null if unknown.
     *
     * @param string $entity
     * @return string|null
     */
    public static function entity(string $entity): ?string {
        if ($entity !== '' && $entity[0] === '#') {
            $hex = ($entity[1] ?? '') === 'x' || ($entity[1] ?? '') === 'X';
            $n = $hex ? hexdec(substr($entity, 2)) : (int) substr($entity, 1);
            return $n > 0 && $n <= 0x10ffff ? \core_text::code2utf8((int) $n) : '';
        }
        return self::ENTITIES[$entity] ?? null;
    }

    /**
     * The text of an XML element body.
     *
     * @param string $s
     * @return string
     */
    public static function xml_to_text(string $s): string {
        if (strpos($s, '<![CDATA[') === 0 && substr($s, -3) === ']]>') {
            return substr($s, 9, -3);
        }
        return preg_replace_callback('/&(#x[0-9a-f]+|#\d+|lt|gt|amp|quot|apos);/i', function ($m) {
            return self::entity($m[1]) ?? $m[0];
        }, $s);
    }

    /**
     * A text written in an XML element body.
     *
     * @param string $s
     * @return string
     */
    public static function text_to_xml(string $s): string {
        return str_replace(['&', '<', '>', '"'], ['&amp;', '&lt;', '&gt;', '&quot;'], $s);
    }

    /**
     * The first `<tag>` element (not `<tagformat>`): its position and decoded text.
     *
     * @param string $xml
     * @param string $tag
     * @return array|null start, end, inner [a, b], value, empty
     */
    public static function element(string $xml, string $tag): ?array {
        $re = '#<' . $tag . '(?:\s[^>]*)?(?:/>|>([\s\S]*?)</' . $tag . '>)#';
        if (!preg_match($re, $xml, $m, PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL)) {
            return null;
        }
        $start = $m[0][1];
        $open = strpos($m[0][0], '>') + 1;
        $raw = $m[1][0] ?? '';
        return ['start' => $start, 'end' => $start + strlen($m[0][0]), 'inner' => [$start + $open, $start + $open + strlen($raw)],
            'value' => self::xml_to_text($raw), 'empty' => $m[1][0] === null];
    }

    /**
     * Replaces the text of the first `<tag>`.
     *
     * @param string $xml
     * @param string $tag
     * @param string $value
     * @return string
     */
    public static function set(string $xml, string $tag, string $value): string {
        $e = self::element($xml, $tag);
        if (!$e) {
            return $xml;
        }
        $v = self::text_to_xml($value);
        if ($e['empty']) {
            return substr($xml, 0, $e['start']) . '<' . $tag . '>' . $v . '</' . $tag . '>' . substr($xml, $e['end']);
        }
        return substr($xml, 0, $e['inner'][0]) . $v . substr($xml, $e['inner'][1]);
    }

    /**
     * The text read from some HTML, without white space: for comparison (as VECOS reads it).
     *
     * @param string|null $html
     * @return string
     */
    public static function compare_text(?string $html): string {
        $s = (string) $html;
        for ($k = 0; $k < 3; $k++) {
            $before = $s;
            $s = preg_replace_callback('/&(#x[0-9a-f]+|#\d+|[a-z]+);/i', function ($m) {
                return self::entity($m[1]) ?? $m[0];
            }, $s);
            if ($s === $before || !preg_match('/&[#a-z]/i', $s)) {
                break;
            }
        }
        $s = preg_replace('/<(script|style)[\s\S]*?<\/\1>/i', ' ', $s);
        $s = preg_replace('/<[^>]+>/', ' ', $s);
        return preg_replace('/(*UCP)\s+/u', '', str_replace("\0", '', $s));
    }

    /**
     * The text of some HTML, one character per cell, each with its byte range in the HTML.
     *
     * @param string $html
     * @return array [characters, ranges]
     */
    public static function map(string $html): array {
        $chars = [];
        $ranges = [];
        $i = 0;
        $n = strlen($html);
        while ($i < $n) {
            $c = $html[$i];
            if ($c === '<') {
                $j = strpos($html, '>', $i);
                if ($j === false) {
                    $chars[] = $c;
                    $ranges[] = [$i, $i + 1];
                    $i++;
                    continue;
                }
                $name = preg_match('/^<\/?\s*([a-z0-9]+)/i', substr($html, $i, $j + 1 - $i), $m) ? $m[1] : '';
                $chars[] = preg_match(self::BLOCKS, $name) ? "\n" : ' ';
                $ranges[] = [$i, $j + 1];
                $i = $j + 1;
                continue;
            }
            if ($c === '&' && preg_match('/^&(#x[0-9a-f]+|#\d+|[a-z]+);/i', substr($html, $i, 12), $m)) {
                $d = self::entity($m[1]);
                if ($d !== null) {
                    foreach (preg_split('//u', $d === '' ? ' ' : $d, -1, PREG_SPLIT_NO_EMPTY) as $x) {
                        $chars[] = $x;
                        $ranges[] = [$i, $i + strlen($m[0])];
                    }
                    $i += strlen($m[0]);
                    continue;
                }
            }
            $o = ord($c);
            $len = $o < 0x80 ? 1 : ($o < 0xe0 ? 2 : ($o < 0xf0 ? 3 : 4));
            $chars[] = substr($html, $i, $len);
            $ranges[] = [$i, $i + $len];
            $i += $len;
        }
        return [$chars, $ranges];
    }

    /**
     * A pattern for the `before` passage, ignoring white space, case and quote styles (the VECOS rule).
     *
     * @param string|null $before
     * @return string|null the regular expression
     */
    public static function pattern(?string $before): ?string {
        $words = preg_split('/(*UCP)\s+/u', trim((string) $before), -1, PREG_SPLIT_NO_EMPTY);
        if (!$words) {
            return null;
        }
        $parts = [];
        foreach ($words as $w) {
            $w = class_exists('\Normalizer') ? (\Normalizer::normalize($w, \Normalizer::FORM_KC) ?: $w) : $w;
            $w = preg_quote($w, '/');
            $w = preg_replace_callback("/['’‘\x60´]/u", function () {
                return "['’‘\x60´]";
            }, $w);
            $w = preg_replace_callback('/["«»“”]/u', function () {
                return '["«»“”]\s*';
            }, $w);
            $parts[] = $w;
        }
        return '/(*UCP)' . implode('\s+', $parts) . '/iu';
    }

    /**
     * Do all the tags of a piece of HTML open and close inside it?
     *
     * @param string $html
     * @return bool
     */
    public static function balanced(string $html): bool {
        $stack = [];
        preg_match_all('/<(\/?)\s*([a-z0-9]+)[^>]*?(\/?)>/i', $html, $ms, PREG_SET_ORDER);
        foreach ($ms as $m) {
            $name = strtolower($m[2]);
            if (preg_match(self::VOIDS, $name) || $m[3] !== '') {
                continue;
            }
            if ($m[1] === '') {
                $stack[] = $name;
            } else if (array_pop($stack) !== $name) {
                return false;
            }
        }
        return !$stack && !preg_match('/<(?![a-z\/!])/i', preg_replace('/<[^>]*>/', '', $html));
    }

    /**
     * A text as one line of HTML (line breaks become <br>).
     *
     * @param string $text
     * @return string
     */
    public static function inline(string $text): string {
        return implode('<br>', array_map([self::class, 'text_to_xml'], explode("\n", str_replace("\r", '', $text))));
    }

    /**
     * A text as paragraphs.
     *
     * @param string|null $text
     * @return string
     */
    public static function paragraphs(?string $text): string {
        $ps = array_filter(array_map('trim', preg_split('/\n\s*\n/', str_replace("\r", '', (string) $text))), 'strlen');
        return implode("\n", array_map(function ($p) {
            return '<p>' . self::inline($p) . '</p>';
        }, $ps));
    }

    /**
     * The text of a piece of HTML, white space collapsed but kept at the edges.
     *
     * @param string $html
     * @return string
     */
    public static function text_of(string $html): string {
        $t = implode('', self::map($html)[0]);
        $t = preg_replace('/[ \t\x{00A0}]+/u', ' ', $t);
        return preg_replace('/ *\n+ */', "\n", $t);
    }

    /**
     * The smallest block that contains [start, end).
     *
     * @param string $html
     * @param int $start
     * @param int $end
     * @return array|null name, start, inner, close, end
     */
    public static function enclosing_block(string $html, int $start, int $end): ?array {
        preg_match_all('/<([a-z0-9]+)\b[^>]*>/i', substr($html, 0, $start), $ms, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $openings = array_reverse(array_filter($ms, function ($m) {
            return preg_match(self::WRAPPERS, $m[1][0]);
        }));
        foreach ($openings as $o) {
            $name = strtolower($o[1][0]);
            $re = '/<(\/?)' . $name . '\b[^>]*>/i';
            $offset = $o[0][1] + strlen($o[0][0]);
            $depth = 1;
            $found = null;
            while (preg_match($re, $html, $m, PREG_OFFSET_CAPTURE, $offset)) {
                $depth += $m[1][0] !== '' ? -1 : 1;
                $offset = $m[0][1] + strlen($m[0][0]);
                if (!$depth) {
                    $found = $m;
                    break;
                }
            }
            if ($found && $found[0][1] >= $end) {
                return ['name' => $name, 'start' => $o[0][1], 'inner' => $o[0][1] + strlen($o[0][0]), 'close' => $found[0][1],
                    'end' => $found[0][1] + strlen($found[0][0])];
            }
        }
        return null;
    }

    /**
     * The images, sounds, videos and frames of some HTML.
     *
     * @param string|null $html
     * @return array
     */
    public static function media(?string $html): array {
        preg_match_all('/<img\b[^>]*>|<(video|audio|iframe|object)\b[\s\S]*?<\/\1>/i', (string) $html, $ms);
        return $ms[0];
    }

    /**
     * The original HTML of a field, with the changes of the version replayed on it, in order.
     *
     * @param string|null $original
     * @param array $field {html, changements: [{genre, avant, apres, html}]}
     * @return array [html, kept] (kept: the original formatting is kept)
     */
    public static function rewrite(?string $original, array $field): array {
        $html = (string) $original;
        $ok = true;
        foreach ($field['changements'] ?? [] as $change) {
            if (($change['genre'] ?? '') === 'ajoute') {
                $html = trim($html) !== '' ? rtrim($html) . "\n" . $change['html'] : (string) $change['html'];
                continue;
            }
            $re = self::pattern($change['avant'] ?? '');
            [$chars, $ranges] = self::map($html);
            $text = implode('', $chars);
            if (!$re || !preg_match($re, $text, $m, PREG_OFFSET_CAPTURE)) {
                $ok = false;
                break;
            }
            // From a byte offset in the text to a cell: each cell starts at a known byte.
            $cells = [];
            $offset = 0;
            foreach ($chars as $i => $x) {
                $cells[$offset] = $i;
                $offset += strlen($x);
            }
            $first = $cells[$m[0][1]] ?? null;
            $after = $m[0][1] + strlen($m[0][0]);
            $last = ($cells[$after] ?? count($chars)) - 1;
            if ($first === null || $last < $first) {
                $ok = false;
                break;
            }
            $start = $ranges[$first][0];
            $end = $ranges[$last][1];
            $block = self::enclosing_block($html, $start, $end);
            $new = (string) ($change['apres'] ?? '');
            $several = preg_match('/\n\s*\n/', $new) && $block && preg_match('/^(p|div|blockquote)$/', $block['name']);
            if (self::balanced(substr($html, $start, $end - $start)) && !$several) {
                $html = substr($html, 0, $start) . self::inline($new) . substr($html, $end);
                continue;
            }
            if (!$block) {
                $ok = false;
                break;
            }
            $text = ltrim(self::text_of(substr($html, $block['inner'], $start - $block['inner']))) . $new
                . rtrim(self::text_of(substr($html, $end, $block['close'] - $end)));
            $html = preg_match('/^(p|div|blockquote)$/', $block['name'])
                ? substr($html, 0, $block['start']) . self::paragraphs($text) . substr($html, $block['end'])
                : substr($html, 0, $block['inner']) . self::inline($text) . substr($html, $block['close']);
        }
        $target = (string) ($field['html'] ?? '');
        if ($ok && self::compare_text($html) === self::compare_text($target)) {
            return [$html, true];
        }
        $left = array_values(array_filter(self::media($original), function ($x) use ($target) {
            return strpos($target, $x) === false;
        }));
        return [$left ? $target . "\n<p>" . implode('', $left) . '</p>' : $target, false];
    }

    /**
     * Writes a field into its XML.
     *
     * @param string $xml
     * @param string $tag summary, intro or content
     * @param array $field
     * @param array $report
     * @return string
     */
    public static function write_field(string $xml, string $tag, array $field, array &$report): string {
        $e = self::element($xml, $tag);
        if (!$e) {
            $report['notfound'][] = $field;
            return $xml;
        }
        $fmt = self::element($xml, self::FORMATS[$tag]);
        $format = $fmt ? (int) $fmt['value'] : (int) FORMAT_HTML;
        [$html, $kept] = $format === (int) FORMAT_HTML || $format === (int) FORMAT_MOODLE
            ? self::rewrite($e['value'] === '$@NULL@$' ? '' : $e['value'], $field)
            : [(string) $field['html'], false];
        $x = self::set($xml, $tag, $html);
        if (!$kept && $fmt && $format !== (int) FORMAT_HTML) {
            $x = self::set($x, self::FORMATS[$tag], (string) FORMAT_HTML);
        }
        $report[$kept ? 'kept' : 'rewritten'][] = $field;
        return $x;
    }

    /**
     * Writes the version into the extracted backup of the original course (the directory is changed in place).
     *
     * @param string $dir the extracted backup
     * @param array $version the VECOS response to `nouveau-cours?format=moodle`
     * @return array the report: kept, rewritten, notfound
     */
    public static function write_version(string $dir, array $version): array {
        $read = function (string $name) use ($dir) {
            $f = $dir . '/' . $name;
            return is_readable($f) ? file_get_contents($f) : null;
        };
        $backup = $read('moodle_backup.xml');
        $course = $read('course/course.xml');
        if ($backup === null || $course === null) {
            throw new \moodle_exception('error_backup', 'local_vecos');
        }
        // Recognise the right course: its activities are the ones VECOS read.
        preg_match_all('#<moduleid>(\d+)</moduleid>#', $backup, $ms);
        $cmids = array_flip(array_map('intval', $ms[1]));
        $expected = $version['origine']['activites'] ?? [];
        $common = count(array_filter($expected, function ($id) use ($cmids) {
            return isset($cmids[(int) $id]);
        }));
        $touched = array_filter(array_map(function ($c) {
            return $c['activite'] ?? null;
        }, $version['champs'] ?? []), function ($x) {
            return $x !== null;
        });
        $fullname = self::element($course, 'fullname')['value'] ?? '';
        $shortname = self::element($course, 'shortname')['value'] ?? '';
        $foreign = $shortname !== ($version['origine']['nomCourt'] ?? null)
            && $fullname !== ($version['origine']['nomComplet'] ?? null)
            && $common < count($expected) * 0.8;
        foreach ($touched as $id) {
            if (!isset($cmids[(int) $id])) {
                $foreign = true;
            }
        }
        if ($foreign) {
            throw new \moodle_exception('restore_othercourse', 'local_vecos', '', $version['origine']['nomComplet'] ?? '');
        }
        $sections = [];
        foreach (glob($dir . '/sections/*/section.xml') ?: [] as $f) {
            $number = self::element(file_get_contents($f), 'number')['value'] ?? null;
            if ($number !== null) {
                $sections[(int) $number] = substr($f, strlen($dir) + 1);
            }
        }
        $byfile = [];
        $report = ['kept' => [], 'rewritten' => [], 'notfound' => []];
        foreach ($version['champs'] ?? [] as $c) {
            $field = $c['champ'] ?? '';
            if ($field === 'cours.resume') {
                $byfile['course/course.xml'][] = ['summary', $c];
            } else if ($field === 'section.resume') {
                if (isset($sections[(int) ($c['section'] ?? -1)])) {
                    $byfile[$sections[(int) $c['section']]][] = ['summary', $c];
                } else {
                    $report['notfound'][] = $c;
                }
            } else if (($c['activite'] ?? null) !== null && !empty($c['module']) && preg_match('/^[a-z0-9]+$/', $c['module'])) {
                $byfile['activities/' . $c['module'] . '_' . (int) $c['activite'] . '/' . $c['module'] . '.xml'][] =
                    [$field === 'activite.contenu' ? 'content' : 'intro', $c];
            } else {
                $report['notfound'][] = $c;
            }
        }
        $new = $version['nouveau'] ?? [];
        $course = self::set($course, 'fullname', (string) ($new['nomComplet'] ?? $fullname));
        $course = self::set($course, 'shortname', (string) ($new['nomCourt'] ?? $shortname));
        $byfile['course/course.xml'] = $byfile['course/course.xml'] ?? [];
        $backup = self::set($backup, 'original_course_fullname', (string) ($new['nomComplet'] ?? $fullname));
        $backup = self::set($backup, 'original_course_shortname', (string) ($new['nomCourt'] ?? $shortname));
        file_put_contents($dir . '/moodle_backup.xml', $backup);
        foreach ($byfile as $name => $changes) {
            $x = $name === 'course/course.xml' ? $course : $read($name);
            if ($x === null) {
                foreach ($changes as [, $c]) {
                    $report['notfound'][] = $c;
                }
                continue;
            }
            foreach ($changes as [$tag, $c]) {
                $x = self::write_field($x, $tag, $c, $report);
            }
            file_put_contents($dir . '/' . $name, $x);
        }
        return $report;
    }
}
