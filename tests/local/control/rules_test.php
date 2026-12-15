<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace tool_behatcontrol\local\control;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the rules that control a Behat run.
 *
 * Attributes are for PHPUnit 11 and the matching annotations are for PHPUnit 9.6, used by Moodle 4.5.
 *
 * @package    tool_behatcontrol
 * @category   test
 * @copyright  2026 David OC <davidherzlos@gmail.com>
 * @author     David OC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_behatcontrol\local\control\rules
 */
#[CoversClass(rules::class)]
final class rules_test extends \basic_testcase {
    /**
     * Breakpoints match plain text or a regular expression.
     *
     * @dataProvider matches_break_provider
     * @param string $pattern The breakpoint.
     * @param string $steptext The text of the step.
     * @param bool $expected Whether they should match.
     */
    #[DataProvider('matches_break_provider')]
    public function test_matches_break(string $pattern, string $steptext, bool $expected): void {
        $this->assertSame($expected, rules::matches_break($pattern, $steptext));
    }

    /**
     * Data provider for test_matches_break().
     *
     * @return array
     */
    public static function matches_break_provider(): array {
        return [
            'Empty pattern' => ['', 'I press "Save"', false],
            'Only spaces' => ['   ', 'I press "Save"', false],
            'Empty step' => ['I press', '', false],
            'Plain text' => ['I press', 'And I press "Save"', true],
            'Plain text, other case' => ['i PRESS', 'I press "Save"', true],
            'Plain text, spaces around it' => [' I press ', 'I press "Save"', true],
            'No match' => ['I follow', 'I press "Save"', false],
            'Regular expression' => ['^I (press|follow)', 'I follow "Link"', true],
            'Regular expression, other case' => ['^i press .save', 'I press "Save"', true],
            'Regular expression, no match' => ['^press', 'I press "Save"', false],
            'Special characters as plain text' => ['a(b', 'has a(b in it', true],
            'Special characters, other case' => ['A(B', 'has a(b in it', true],
            'Invalid regular expression' => ['a(b', 'I press "Save"', false],
            'Contains the delimiter' => ['a~b+', 'xa~bbb', true],
        ];
    }
}
