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
use tool_behatcontrol\fake_bar;
use tool_behatcontrol\local\browser\bar;
use tool_behatcontrol\memory_state_store;
use tool_behatcontrol\state;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../../fixtures/memory_state_store.php');
require_once(__DIR__ . '/../../fixtures/fake_bar.php');

#[CoversClass(controller::class)]
/**
 * Tests for the wait before each step: showing it in the bar, applying clicks and holding while paused.
 *
 * Attributes are for PHPUnit 11 and the matching annotations are for PHPUnit 9.6, used by Moodle 4.5.
 *
 * @package    tool_behatcontrol
 * @category   test
 * @copyright  2026 David OC <davidherzlos@gmail.com>
 * @author     David OC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_behatcontrol\local\control\controller
 */
final class controller_test extends \advanced_testcase {
    /** @var memory_state_store Where the run state is kept. */
    private memory_state_store $store;

    /** @var progress How far the run has got. */
    private progress $progress;

    /** @var \frozen_clock Time for the progress. */
    private \frozen_clock $clock;

    /** @var fake_bar The bar, with clicks prepared by each test. */
    private fake_bar $bar;

    /** @var int[] Every sleep asked for, in microseconds. */
    private array $sleeps = [];

    /** @var callable|null Run during each sleep, as another process such as the CLI would. */
    private $duringsleep = null;

    /** @var controller The controller under test. */
    private controller $controller;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->store = new memory_state_store();
        $this->clock = $this->mock_clock_with_frozen(1000);
        $this->progress = new progress($this->clock);
        $this->bar = new fake_bar();
        $sleep = function (int $microseconds): void {
            $this->sleeps[] = $microseconds;
            if ($this->duringsleep) {
                ($this->duringsleep)();
            }
        };
        $this->controller = new controller(new state($this->store), $this->progress, $this->bar, $sleep);
    }

    /**
     * A playing run shows the step once and lets it run, without waiting.
     */
    public function test_playing(): void {
        $this->store->values = ['enabled' => true, 'state' => rules::PLAYING];
        $this->bar->clicks = [[]];

        $this->assertFalse($this->controller->wait(self::stepinfo()));

        $this->assertCount(1, $this->bar->payloads);
        $this->assertSame(rules::PLAYING, $this->bar->payloads[0]['state']);
        $this->assertSame([], $this->sleeps);
        $this->assertSame('I log in', $this->store->values['steptext']);
    }

    /**
     * Slow motion waits before the step runs.
     */
    public function test_slow_motion(): void {
        $this->store->values = ['enabled' => true, 'state' => rules::PLAYING, 'speed' => 300];
        $this->bar->clicks = [[]];

        $this->assertFalse($this->controller->wait(self::stepinfo()));

        $this->assertSame([300000], $this->sleeps);
    }

    /**
     * A paused run waits, checking again, until play is pressed; then the bar shows the step running.
     */
    public function test_paused_until_play(): void {
        $this->store->values = ['enabled' => true, 'state' => rules::PAUSED];
        $this->bar->clicks = [[], ['play']];

        $this->assertFalse($this->controller->wait(self::stepinfo()));

        $this->assertSame([controller::POLL_INTERVAL], $this->sleeps);
        $this->assertCount(3, $this->bar->payloads);
        $this->assertSame(['state' => bar::RUNNING] + self::stepinfo(), $this->bar->payloads[2]);
        $this->assertSame(rules::PLAYING, $this->store->values['state']);
    }

    /**
     * Next lets one step run and leaves the run paused for the step after it.
     */
    public function test_next(): void {
        $this->store->values = ['enabled' => true, 'state' => rules::PAUSED];
        $this->bar->clicks = [['next']];

        $this->assertFalse($this->controller->wait(self::stepinfo()));

        $this->assertSame([], $this->sleeps);
        $this->assertSame(['state' => bar::RUNNING] + self::stepinfo(), end($this->bar->payloads));
        $this->assertSame(rules::PAUSED, $this->store->values['state']);
    }

    /**
     * Stop in the bar aborts the run.
     */
    public function test_abort(): void {
        $this->store->values = ['enabled' => true, 'state' => rules::PAUSED];
        $this->bar->clicks = [['abort']];

        $this->assertTrue($this->controller->wait(self::stepinfo()));
    }

    /**
     * A step matching the breakpoint pauses a playing run before it runs.
     */
    public function test_breakpoint(): void {
        $this->store->values = ['enabled' => true, 'state' => rules::PLAYING, 'break' => 'log in'];
        $this->bar->clicks = [['play']];

        $this->assertFalse($this->controller->wait(self::stepinfo()));

        $this->assertSame(rules::PAUSED, $this->bar->payloads[0]['state']);
    }

    /**
     * A state forced by the caller, such as pausing on a failure, holds a playing run.
     */
    public function test_forced_state(): void {
        $this->store->values = ['enabled' => true, 'state' => rules::PLAYING];
        $this->bar->clicks = [['play']];

        $this->assertFalse($this->controller->wait(self::stepinfo(), rules::PAUSED));

        $this->assertSame(rules::PAUSED, $this->bar->payloads[0]['state']);
    }

    /**
     * A change saved by another process while paused, such as a command from the CLI, is picked up.
     */
    public function test_change_from_cli(): void {
        $this->store->values = ['enabled' => true, 'state' => rules::PAUSED];
        $this->bar->clicks = [[], []];
        $this->duringsleep = function (): void {
            $this->store->values['state'] = rules::PLAYING;
        };

        $this->assertFalse($this->controller->wait(self::stepinfo()));

        $this->assertSame([controller::POLL_INTERVAL], $this->sleeps);
        $this->assertCount(2, $this->bar->payloads);
        $this->assertSame(rules::PLAYING, $this->bar->payloads[1]['state']);
    }

    /**
     * The bar is shown the run state, the step log and the step, with the types it expects.
     */
    public function test_payload(): void {
        $this->store->values = [
            'enabled' => true,
            'state' => rules::PLAYING,
            'speed' => '250',
            'pauseonfail' => 1,
            'result' => 'passed',
            'prevkeyword' => 'Given',
            'prevtext' => 'I am on the home page',
            'prevduration' => '1.5',
            'runtime' => 3,
        ];
        $this->progress->start_scenario('Log in', 2);
        $this->progress->start_step();
        $this->progress->step_running();
        $this->clock->bump(2);
        $this->progress->finish_step('Given', 'I am on the home page', false, '');
        $this->bar->clicks = [[]];

        $this->controller->wait(self::stepinfo());

        $expected = [
            'state' => rules::PLAYING,
            'speed' => 250,
            'pauseonfail' => true,
            'break' => '',
            'result' => 'passed',
            'resultmessage' => '',
            'prevkeyword' => 'Given',
            'prevtext' => 'I am on the home page',
            'prevduration' => 1.5,
            'runtime' => 3.0,
            'steps' => $this->progress->steps(),
        ] + self::stepinfo();
        $this->assertSame($expected, $this->bar->payloads[0]);
    }

    /**
     * The step about to run, as the Behat hooks describe it.
     *
     * @return array
     */
    private static function stepinfo(): array {
        return [
            'keyword' => 'Given',
            'steptext' => 'I log in',
            'location' => 'login.feature:7',
            'scenario' => 'Log in',
            'stepindex' => 2,
            'totalsteps' => 2,
            'scenarionumber' => 1,
        ];
    }
}
