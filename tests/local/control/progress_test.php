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

#[CoversClass(progress::class)]
/**
 * Tests for how far a Behat run has got: scenario and step numbers, time spent and the step log.
 *
 * Attributes are for PHPUnit 11 and the matching annotations are for PHPUnit 9.6, used by Moodle 4.5.
 *
 * @package    tool_behatcontrol
 * @category   test
 * @copyright  2026 David OC <davidherzlos@gmail.com>
 * @author     David OC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_behatcontrol\local\control\progress
 */
final class progress_test extends \advanced_testcase {
    /** @var \frozen_clock Time stands still until a test moves it. */
    private \frozen_clock $clock;

    /** @var progress The progress under test. */
    private progress $progress;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->clock = $this->mock_clock_with_frozen(1000);
        $this->progress = new progress($this->clock);
    }

    /**
     * Before anything has run, there is nothing to show.
     */
    public function test_start_of_run(): void {
        $expected = ['scenario' => '', 'stepindex' => 0, 'totalsteps' => 0, 'scenarionumber' => 0];

        $this->assertSame($expected, $this->progress->fields());
        $this->assertSame([], $this->progress->steps());
        $this->assertSame(0.0, $this->progress->runtime());
    }

    /**
     * Steps are counted within a scenario.
     */
    public function test_start_step(): void {
        $this->progress->start_scenario('Log in', 3);
        $this->progress->start_step();
        $this->progress->start_step();

        $expected = ['scenario' => 'Log in', 'stepindex' => 2, 'totalsteps' => 3, 'scenarionumber' => 1];
        $this->assertSame($expected, $this->progress->fields());
    }

    /**
     * A new scenario starts its own step count and log, while the scenario number and time carry on.
     */
    public function test_start_scenario(): void {
        $this->progress->start_scenario('First', 5);
        $this->run_step('Given', 'I log in', 2);

        $this->progress->start_scenario('Second', 3);

        $expected = ['scenario' => 'Second', 'stepindex' => 0, 'totalsteps' => 3, 'scenarionumber' => 2];
        $this->assertSame($expected, $this->progress->fields());
        $this->assertSame([], $this->progress->steps());
        $this->assertSame(2.0, $this->progress->runtime());
    }

    /**
     * A step takes the time from when it starts running to when it finishes, and is added to the log.
     */
    public function test_finish_step(): void {
        $this->progress->start_scenario('Log in', 2);

        $duration = $this->run_step('Given', 'I log in as "admin"', 2, false, 'not shown');

        $this->assertSame(2.0, $duration);
        $this->assertSame([[
            'index' => 1,
            'keyword' => 'Given',
            'text' => 'I log in as "admin"',
            'result' => 'passed',
            'duration' => 2.0,
            'message' => '',
        ]], $this->progress->steps());
        $this->assertSame(2.0, $this->progress->runtime());
    }

    /**
     * A failed step keeps its message in the log.
     */
    public function test_finish_failed_step(): void {
        $this->progress->start_scenario('Log in', 1);

        $this->run_step('Then', 'I should see "Hi"', 1, true, 'Text not found');

        $this->assertSame('failed', $this->progress->steps()[0]['result']);
        $this->assertSame('Text not found', $this->progress->steps()[0]['message']);
    }

    /**
     * Time spent paused before a step runs is not counted.
     */
    public function test_paused_time_not_counted(): void {
        $this->progress->start_scenario('Log in', 1);
        $this->progress->start_step();
        $this->clock->bump(60);
        $this->progress->step_running();
        $this->clock->bump(3);

        $this->assertSame(3.0, $this->progress->finish_step('Given', 'I log in', false, ''));
    }

    /**
     * A step that never started running, or was already finished, takes no time.
     */
    public function test_finish_step_not_running(): void {
        $this->progress->start_scenario('Log in', 2);
        $this->progress->start_step();
        $this->clock->bump(5);

        $this->assertSame(0.0, $this->progress->finish_step('Given', 'I log in', false, ''));
        $this->assertSame(0.0, $this->progress->finish_step('Given', 'I log in', false, ''));
        $this->assertSame(0.0, $this->progress->runtime());
    }

    /**
     * A step still marked as running when the scenario changes does not count in the next one.
     */
    public function test_start_scenario_forgets_running_step(): void {
        $this->progress->start_scenario('First', 1);
        $this->progress->start_step();
        $this->progress->step_running();
        $this->clock->bump(4);

        $this->progress->start_scenario('Second', 1);

        $this->assertSame(0.0, $this->progress->finish_step('Given', 'I log in', false, ''));
    }

    /**
     * Time adds up across steps and scenarios.
     */
    public function test_runtime_adds_up(): void {
        $this->progress->start_scenario('First', 1);
        $this->run_step('Given', 'one', 2);
        $this->progress->start_scenario('Second', 1);
        $this->run_step('Given', 'two', 3);

        $this->assertSame(5.0, $this->progress->runtime());
    }

    /**
     * Only the most recent steps are kept in the log.
     */
    public function test_log_keeps_last_steps(): void {
        $this->progress->start_scenario('Long', 45);
        for ($i = 1; $i <= 45; $i++) {
            $this->run_step('And', 'step ' . $i, 0);
        }

        $steps = $this->progress->steps();
        $this->assertSame(40, progress::LOG_LENGTH);
        $this->assertCount(progress::LOG_LENGTH, $steps);
        $this->assertSame(6, $steps[0]['index']);
        $this->assertSame(45, $steps[39]['index']);
    }

    /**
     * Start, run and finish one step.
     *
     * @param string $keyword
     * @param string $text
     * @param int $seconds How long it takes.
     * @param bool $failed
     * @param string $message
     * @return float The duration reported.
     */
    private function run_step(string $keyword, string $text, int $seconds, bool $failed = false, string $message = ''): float {
        $this->progress->start_step();
        $this->progress->step_running();
        $this->clock->bump($seconds);

        return $this->progress->finish_step($keyword, $text, $failed, $message);
    }
}
