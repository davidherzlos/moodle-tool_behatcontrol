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

#[CoversClass(rules::class)]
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

    /**
     * Commands change only their own field, in order, and unknown ones change nothing.
     *
     * @dataProvider apply_commands_provider
     * @param command[] $commands The commands, in the order they were sent.
     * @param array $changes The fields expected to change.
     */
    #[DataProvider('apply_commands_provider')]
    public function test_apply_commands(array $commands, array $changes): void {
        $start = self::start();

        $this->assertSame(array_merge($start, $changes), rules::apply_commands($start, $commands));
    }

    /**
     * Data provider for test_apply_commands().
     *
     * @return array
     */
    public static function apply_commands_provider(): array {
        return [
            'No commands' => [[], []],
            'Play' => [[new command(command::PLAY)], ['state' => rules::PLAYING]],
            'Pause' => [[new command(command::PLAY), new command(command::PAUSE)], ['state' => rules::PAUSED]],
            'Next' => [[new command(command::NEXT)], ['state' => rules::STEP]],
            'Abort' => [[new command(command::ABORT)], ['state' => rules::ABORTED]],
            'Last one wins' => [[new command(command::ABORT), new command(command::PLAY)], ['state' => rules::PLAYING]],
            'Speed' => [[new command(command::SPEED, '500')], ['speed' => 500]],
            'Negative speed' => [[new command(command::SPEED, '-5')], ['speed' => 0]],
            'Speed that is not a number' => [[new command(command::SPEED, 'fast')], ['speed' => 0]],
            'Break, trimmed' => [[new command(command::BREAK, ' I press ')], ['break' => 'I press']],
            'Break with a colon' => [[new command(command::BREAK, 'a:b')], ['break' => 'a:b']],
            'Clear break' => [[new command(command::BREAK)], ['break' => '']],
            'Pause on fail, on' => [[new command(command::PAUSEONFAIL), new command(command::PAUSEONFAIL, '1')],
                ['pauseonfail' => true]],
            'Pause on fail, empty' => [[new command(command::PAUSEONFAIL)], ['pauseonfail' => false]],
            'Pause on fail, zero' => [[new command(command::PAUSEONFAIL, '0')], ['pauseonfail' => false]],
            'Pause on fail, false' => [[new command(command::PAUSEONFAIL, 'false')], ['pauseonfail' => false]],
            'Unknown command' => [[new command('dance', 'x')], []],
        ];
    }

    /**
     * A single command gives the same result as a list holding only that command.
     */
    public function test_apply_command(): void {
        $start = self::start();
        $command = new command(command::SPEED, '250');

        $this->assertSame(rules::apply_commands($start, [$command]), rules::apply_command($start, $command));
        $this->assertSame(250, rules::apply_command($start, $command)['speed']);
    }

    /**
     * The MOODLE_BEHAT_CONTROL value switches the bar off only with an "off" word.
     *
     * @dataProvider enabled_by_setting_provider
     * @param string $value The value of the setting.
     * @param bool $enabled Whether the bar is expected to be on.
     */
    #[DataProvider('enabled_by_setting_provider')]
    public function test_enabled_by_setting(string $value, bool $enabled): void {
        $this->assertSame($enabled, rules::enabled_by_setting($value));
    }

    /**
     * Data provider for test_enabled_by_setting().
     *
     * @return array
     */
    public static function enabled_by_setting_provider(): array {
        return [
            'Empty, also what an unset variable gives' => ['', false],
            'Zero' => ['0', false],
            'Off' => ['off', false],
            'False, in capitals' => ['FALSE', false],
            'No, with spaces' => [' no ', false],
            'One' => ['1', true],
            'On' => ['on', true],
            'Anything else' => ['please', true],
        ];
    }

    /**
     * A run with the bar on starts paused; without it, it just plays.
     */
    public function test_start_of_run(): void {
        $this->assertSame(['enabled' => true, 'state' => rules::PAUSED], rules::start_of_run(true));
        $this->assertSame(['enabled' => false, 'state' => rules::PLAYING], rules::start_of_run(false));
    }

    /**
     * Taking control turns the bar on and pauses, keeping everything else.
     */
    public function test_take_control(): void {
        $start = ['enabled' => false, 'state' => rules::PLAYING, 'speed' => 250, 'break' => 'x'];

        $this->assertSame(
            ['enabled' => true, 'state' => rules::PAUSED, 'speed' => 250, 'break' => 'x'],
            rules::take_control($start)
        );
    }

    /**
     * A state to start from, with a field no command touches.
     *
     * @return array
     */
    private static function start(): array {
        return ['state' => rules::PAUSED, 'speed' => 100, 'break' => 'old', 'pauseonfail' => true,
            'scenario' => 'Not touched by commands'];
    }
}
