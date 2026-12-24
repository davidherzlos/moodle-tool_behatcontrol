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

use tool_behatcontrol\local\browser\bar;
use tool_behatcontrol\state;

/**
 * The wait before each step: shows the step in the bar, applies the user's clicks and holds while paused.
 *
 * @package    tool_behatcontrol
 * @copyright  2026 David OC <davidherzlos@gmail.com>
 * @author     David OC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class controller {
    /** @var int Microseconds between polls of the browser and the state file while paused. */
    public const POLL_INTERVAL = 200000;

    /**
     * Constructor.
     *
     * @param state $state The run state.
     * @param progress $progress How far the run has got.
     * @param bar $bar The control bar in the browser.
     * @param \Closure $sleep Waits for the given number of microseconds, such as usleep(...).
     */
    public function __construct(
        /** @var state The run state. */
        protected readonly state $state,
        /** @var progress How far the run has got. */
        protected readonly progress $progress,
        /** @var bar The control bar in the browser. */
        protected readonly bar $bar,
        /** @var \Closure Waits for the given number of microseconds. */
        protected readonly \Closure $sleep,
    ) {
    }

    /**
     * The step is about to run: show it, wait while paused, then time it from here.
     *
     * @param array $step The step's keyword, steptext and location.
     * @return bool Whether the user asked for the run to be aborted.
     */
    public function step_starting(array $step): bool {
        $aborted = $this->wait($step + $this->progress->fields());

        // Started after the wait, so that a step's reported duration is how long the step took and not
        // how long somebody left the run paused looking at it.
        $this->progress->step_running();

        return $aborted;
    }

    /**
     * The step has run: log it, save its result for the bar and the CLI, and hold on a failure if asked.
     *
     * @param array $step The step's keyword, steptext and location.
     * @param bool $failed Whether the step failed.
     * @param string $message What went wrong, if anything.
     */
    public function step_finished(array $step, bool $failed, string $message): void {
        $duration = $this->progress->finish_step($step['keyword'], $step['steptext'], $failed, $message);

        $state = $this->state->update([
            'result' => $failed ? 'failed' : 'passed',
            'resultmessage' => $message,
            'prevkeyword' => $step['keyword'],
            'prevtext' => $step['steptext'],
            'prevduration' => round($duration, 2),
            'runtime' => round($this->progress->runtime(), 1),
        ]);

        if (!$failed || empty($state['pauseonfail'])) {
            return;
        }

        // Freeze on the failure. An abort chosen here is left in the state file: the remaining steps of a
        // failed scenario are skipped by Behat, so it takes effect at the next scenario.
        $this->wait($step + $this->progress->fields(), rules::PAUSED);
    }

    /**
     * Render the bar, apply whatever the user clicked, and block while the state says paused.
     *
     * @param array $stepinfo Display fields describing the step in question.
     * @param string|null $forcestate State to switch to before waiting, e.g. pause on failure.
     * @return bool Whether the user asked for the run to be aborted.
     */
    public function wait(array $stepinfo, ?string $forcestate = null): bool {
        $state = $this->state->update($stepinfo + ($forcestate ? ['state' => $forcestate] : []));

        // Saved only when the breakpoint changes the state.
        if (rules::arrive($state, $stepinfo['steptext']) !== $state) {
            $state = $this->state->change(fn(array $current) => rules::arrive($current, $stepinfo['steptext']));
        }

        while (true) {
            $sentstate = $state['state'];
            $commands = $this->bar->sync($this->payload($state) + $stepinfo);

            if ($commands) {
                $state = $this->state->change(
                    fn(array $current) => rules::apply_commands($current, command::from_list($commands))
                );
            }

            $move = rules::next_move($state);
            if ($move === rules::MOVE_ABORT) {
                return true;
            }

            if ($move === rules::MOVE_RUN) {
                if ($state['state'] === rules::STEP) {
                    $this->state->change(fn(array $current) => rules::step_taken($current));
                }
                if (rules::show_running($sentstate, $state['state'])) {
                    $this->bar->sync(['state' => bar::RUNNING] + $stepinfo);
                }
                $delay = rules::delay_ms($state);
                if ($delay > 0) {
                    ($this->sleep)($delay * 1000);
                }
                return false;
            }

            // Paused. The poll doubles as keepalive traffic: the Selenium node kills sessions that are
            // idle for sessionTimeout (300s by default), which an unattended pause would otherwise hit.
            ($this->sleep)(self::POLL_INTERVAL);

            // Re-read so that changes made by cli/control.php are picked up too.
            $state = $this->state->read();
        }
    }

    /**
     * What the bar shows about the run, with the types it expects.
     *
     * @param array $state The run state.
     * @return array
     */
    protected function payload(array $state): array {
        return [
            'state' => $state['state'],
            'speed' => (int) $state['speed'],
            'pauseonfail' => !empty($state['pauseonfail']),
            'break' => (string) $state['break'],
            'result' => (string) $state['result'],
            'resultmessage' => (string) $state['resultmessage'],
            'prevkeyword' => (string) $state['prevkeyword'],
            'prevtext' => (string) $state['prevtext'],
            'prevduration' => (float) $state['prevduration'],
            'runtime' => (float) $state['runtime'],
            'steps' => $this->progress->steps(),
        ];
    }
}
