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

namespace tool_behatcontrol\local\browser;

use Behat\Mink\Mink;
use Behat\Mink\Session;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(mink_bar::class)]
/**
 * Tests for the control bar in the browser under test, driven through a fake Mink session.
 *
 * Attributes are for PHPUnit 11 and the matching annotations are for PHPUnit 9.6, used by Moodle 4.5.
 *
 * @package    tool_behatcontrol
 * @category   test
 * @copyright  2026 David OC <davidherzlos@gmail.com>
 * @author     David OC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_behatcontrol\local\browser\mink_bar
 */
final class mink_bar_test extends \basic_testcase {
    /** @var array What the page answers when it has no Moodle JavaScript loader. */
    private const NO_LOADER = ['loader' => false];

    /** @var string[] Scripts evaluated in the page, in order. */
    private array $evaluated = [];

    /** @var string[] Scripts executed in the page, in order. */
    private array $executed = [];

    /** @var int[] Every sleep asked for, in microseconds. */
    private array $sleeps = [];

    /** @var string[] Every message printed for the terminal. */
    private array $notices = [];

    /** @var string The address of the page in the fake browser. */
    private string $url = 'http://localhost/course/view.php?id=2';

    /**
     * A bar on a fake browser.
     *
     * @param array $answers What the page returns to each evaluated script, in order; the last one repeats.
     *     Null means the module is not loaded yet.
     * @param bool $started Whether the browser session has started.
     * @return mink_bar
     */
    private function bar(array $answers, bool $started = true): mink_bar {
        $session = $this->createMock(Session::class);
        $session->method('isStarted')->willReturn($started);
        $session->method('getCurrentUrl')->willReturnCallback(fn() => $this->url);
        $session->method('evaluateScript')->willReturnCallback(function (string $script) use (&$answers) {
            $this->evaluated[] = $script;
            return count($answers) > 1 ? array_shift($answers) : reset($answers);
        });
        $session->method('executeScript')->willReturnCallback(function (string $script): void {
            $this->executed[] = $script;
        });

        $mink = $this->createStub(Mink::class);
        $mink->method('getSession')->willReturn($session);

        return new mink_bar(
            $mink,
            function (int $microseconds): void {
                $this->sleeps[] = $microseconds;
            },
            function (string $message): void {
                $this->notices[] = $message;
            }
        );
    }

    /**
     * Without a browser there is nothing to show and nothing clicked.
     */
    public function test_sync_without_browser(): void {
        $bar = $this->bar([['commands' => ['play']]], false);

        $this->assertSame([], $bar->sync(['state' => 'paused']));
        $this->assertSame([], $this->evaluated);
        $this->assertSame([], $this->executed);
    }

    /**
     * A bar already loaded on the page gets the payload and gives back the clicks, oldest first.
     */
    public function test_sync_with_bar_on_page(): void {
        $bar = $this->bar([['commands' => ['play', 'speed:500']]]);

        $this->assertSame(['play', 'speed:500'], $bar->sync(['state' => 'paused', 'break' => 'a/b']));
        $this->assertCount(1, $this->evaluated);
        $this->assertStringContainsString("require('" . mink_bar::MODULE . "').sync(", $this->evaluated[0]);
        $this->assertStringContainsString('"break":"a/b"', $this->evaluated[0]);
        $this->assertSame([], $this->executed);
        $this->assertSame([], $this->sleeps);
    }

    /**
     * Only the first sync of a run asks the bar to discard clicks left over from an earlier run.
     */
    public function test_sync_resets_once(): void {
        $bar = $this->bar([['commands' => []]]);

        $bar->sync(['state' => 'paused']);
        $bar->sync(['state' => 'paused']);

        $this->assertStringContainsString('"reset":true', $this->evaluated[0]);
        $this->assertStringNotContainsString('reset', $this->evaluated[1]);
    }

    /**
     * After a page change the module is loaded, then synced as soon as it is ready.
     */
    public function test_sync_loads_module(): void {
        $bar = $this->bar([null, null, ['commands' => ['next']]]);

        $this->assertSame(['next'], $bar->sync(['state' => 'paused']));
        $this->assertSame(["require(['" . mink_bar::MODULE . "']);"], $this->executed);
        $this->assertSame([mink_bar::LOAD_INTERVAL, mink_bar::LOAD_INTERVAL], $this->sleeps);
        $this->assertCount(3, $this->evaluated);
    }

    /**
     * A module that does not load in time gives no clicks, and the reset waits until it reaches the bar.
     */
    public function test_sync_module_never_loads(): void {
        $bar = $this->bar([null]);

        $this->assertSame([], $bar->sync(['state' => 'paused']));
        $this->assertCount(mink_bar::LOAD_ATTEMPTS, $this->sleeps);

        $bar->sync(['state' => 'paused']);
        $this->assertStringContainsString('"reset":true', end($this->evaluated));
    }

    /**
     * A page without Moodle's JavaScript loader gets no bar, and the terminal is told once per page.
     */
    public function test_sync_without_loader(): void {
        $bar = $this->bar([self::NO_LOADER]);

        $this->assertSame([], $bar->sync(['state' => 'paused']));
        $bar->sync(['state' => 'paused']);
        $this->url = 'http://localhost/pluginfile.php/1/file.pdf';
        $bar->sync(['state' => 'paused']);

        $this->assertSame([], $this->executed);
        $this->assertSame([], $this->sleeps);
        $this->assertCount(2, $this->notices);
        $this->assertStringContainsString('http://localhost/course/view.php?id=2', $this->notices[0]);
        $this->assertStringContainsString('cli/control.php', $this->notices[0]);
        $this->assertStringContainsString('file.pdf', $this->notices[1]);
    }

    /**
     * An answer without a list of clicks counts as no clicks.
     *
     * @dataProvider unusable_answer_provider
     * @param mixed $answer What the page returns.
     */
    #[DataProvider('unusable_answer_provider')]
    public function test_sync_unusable_answer($answer): void {
        $this->assertSame([], $this->bar([$answer])->sync(['state' => 'paused']));
    }

    /**
     * Data provider for test_sync_unusable_answer().
     *
     * @return array
     */
    public static function unusable_answer_provider(): array {
        return [
            'Empty' => [[]],
            'Commands that are not a list' => [['commands' => 'play']],
            'No commands' => [['commands' => []]],
            'Not an object' => ['text'],
        ];
    }
}
