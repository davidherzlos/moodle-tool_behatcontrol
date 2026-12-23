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

#[CoversClass(command::class)]
/**
 * Tests for the commands sent by the control bar and the CLI.
 *
 * Attributes are for PHPUnit 11 and the matching annotations are for PHPUnit 9.6, used by Moodle 4.5.
 *
 * @package    tool_behatcontrol
 * @category   test
 * @copyright  2026 David OC <davidherzlos@gmail.com>
 * @author     David OC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_behatcontrol\local\control\command
 */
final class command_test extends \basic_testcase {
    /**
     * A command is built directly from a name and a value.
     */
    public function test_constructor(): void {
        $command = new command(command::SPEED, '500');

        $this->assertSame('speed', $command->name);
        $this->assertSame('500', $command->value);
        $this->assertSame('', (new command(command::PLAY))->value);
    }

    /**
     * The names are the words the control bar sends.
     */
    public function test_names(): void {
        $this->assertSame('play', command::PLAY);
        $this->assertSame('pause', command::PAUSE);
        $this->assertSame('next', command::NEXT);
        $this->assertSame('abort', command::ABORT);
        $this->assertSame('speed', command::SPEED);
        $this->assertSame('break', command::BREAK);
        $this->assertSame('pauseonfail', command::PAUSEONFAIL);
    }

    /**
     * Text from the control bar is split into a name and a value.
     *
     * @dataProvider from_string_provider
     * @param string $text What the bar sent.
     * @param string $name The expected name.
     * @param string $value The expected value.
     */
    #[DataProvider('from_string_provider')]
    public function test_from_string(string $text, string $name, string $value): void {
        $command = command::from_string($text);

        $this->assertSame($name, $command->name);
        $this->assertSame($value, $command->value);
    }

    /**
     * Data provider for test_from_string().
     *
     * @return array
     */
    public static function from_string_provider(): array {
        return [
            'No value' => ['play', 'play', ''],
            'With a value' => ['speed:500', 'speed', '500'],
            'Split at the first colon' => ['break:a:b', 'break', 'a:b'],
            'Empty value' => ['break:', 'break', ''],
            'Spaces around the name' => [' play ', 'play', ''],
            'Spaces in the value are kept' => ['break: I press ', 'break', ' I press '],
            'Unknown name' => ['dance', 'dance', ''],
        ];
    }

    /**
     * A list from the control bar becomes commands, in order, without anything that is not text.
     */
    public function test_from_list(): void {
        $commands = command::from_list(['speed:500', 5, null, ['play'], 'pause']);

        $this->assertCount(2, $commands);
        $this->assertContainsOnlyInstancesOf(command::class, $commands);
        $this->assertSame(['speed', 'pause'], array_column($commands, 'name'));
        $this->assertSame(['500', ''], array_column($commands, 'value'));
    }

    /**
     * An empty list gives no commands.
     */
    public function test_from_list_empty(): void {
        $this->assertSame([], command::from_list([]));
    }
}
