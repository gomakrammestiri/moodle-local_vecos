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

#[\PHPUnit\Framework\Attributes\CoversClass(\local_vecos\rewriter::class)]
/**
 * Tests for the rewriter: replaying the changes of a VECOS version on the original HTML.
 *
 * @package    local_vecos
 * @category   test
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_vecos\rewriter
 */
final class rewriter_test extends \basic_testcase {
    /**
     * Replays one replacement.
     *
     * @param string $original
     * @param string $html the version HTML
     * @param string $before
     * @param string $after
     * @return array [html, kept]
     */
    private function replace(string $original, string $html, string $before, string $after): array {
        return rewriter::rewrite($original, ['html' => $html, 'changements' => [
            ['genre' => 'remplace', 'avant' => $before, 'apres' => $after, 'html' => ''],
        ]]);
    }

    /**
     * Formatting is kept when the change sits inside one text run.
     */
    public function test_formatting_kept(): void {
        $this->assertSame(['<p>A <strong>word</strong> there.</p>', true], rewriter::rewrite(
            '<p>A <strong>word</strong> here.</p>',
            ['html' => '<p>A word there.</p>', 'changements' => [
                ['genre' => 'remplace', 'avant' => 'here.', 'apres' => 'there.', 'html' => '<p>there.</p>'],
            ]]
        ));
        $this->assertSame(['<h4>Présentation séance n°3 : Décrire</h4>', true], $this->replace(
            '<h4>Présentation séance n°3</h4>',
            '<p>Présentation séance n°3 : Décrire</p>',
            'Présentation séance n°3',
            'Présentation séance n°3 : Décrire'
        ));
    }

    /**
     * A tag reads as white space; a change that adds paragraphs rewrites its block as paragraphs.
     */
    public function test_tag_as_space_and_paragraphs(): void {
        $this->assertSame(
            ['<p>This task counts for 60% of the final grade.</p>' . "\n" . '<p>Criteria:<br>- A (/4)</p>' . "\n"
            . '<p><img src="@@PLUGINFILE@@/x.png"></p>', true],
            $this->replace(
                '<p>This task <strong>counts for 60% of the final grade</strong>.</p>' . "\n"
                . '<p><img src="@@PLUGINFILE@@/x.png"></p>',
                '<p>This task counts for 60% of the final grade.</p>' . "\n" . '<p>Criteria:<br>- A (/4)</p>',
                'This task counts for 60% of the final grade .',
                "This task counts for 60% of the final grade.\n\nCriteria:\n- A (/4)"
            )
        );
    }

    /**
     * A change across a tag boundary.
     */
    public function test_across_a_tag(): void {
        $this->assertSame(
            ['<p>Start NEW end rest.</p><p><img src="a.png"></p>', true],
            $this->replace(
                '<p>Start <em>word end</em> rest.</p><p><img src="a.png"></p>',
                '<p>Start NEW end rest.</p>',
                'Start word',
                'Start NEW'
            )
        );
        $this->assertFalse(rewriter::rewrite('<p>A <strong>word here</strong> end.</p>', ['html' => '<p>A X end.</p>',
            'changements' => [['genre' => 'remplace', 'avant' => 'A word', 'apres' => 'A X', 'html' => '']]])[1]);
    }

    /**
     * Last resort: the version HTML, and the images follow.
     */
    public function test_last_resort_keeps_images(): void {
        $this->assertSame(
            ['<p>Other here</p>' . "\n" . '<p><img src="b.png"></p>', false],
            $this->replace('Text <b>without block</b> here <img src="b.png">', '<p>Other here</p>', 'Text without', 'Other')
        );
    }

    /**
     * Additions and XML helpers.
     */
    public function test_addition_and_xml(): void {
        $this->assertSame(["<p>A</p>\n<p>B</p>", true], rewriter::rewrite('<p>A</p>', ['html' => "<p>A</p>\n<p>B</p>",
            'changements' => [['genre' => 'ajoute', 'avant' => null, 'apres' => 'B', 'html' => '<p>B</p>']]]));
        $xml = '<course><fullname>Course &amp; co</fullname><summary/><summaryformat>1</summaryformat></course>';
        $this->assertSame('Course & co', rewriter::element($xml, 'fullname')['value']);
        $this->assertSame('<course><fullname>Course &amp; co</fullname><summary>&lt;p&gt;x&lt;/p&gt;</summary>'
            . '<summaryformat>1</summaryformat></course>', rewriter::set($xml, 'summary', '<p>x</p>'));
        $this->assertNull(rewriter::element($xml, 'intro'));
    }
}
