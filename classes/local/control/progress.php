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

/**
 * How far a Behat run has got: scenario and step numbers, time spent running steps and the step log.
 *
 * One object lives for the whole run. The hooks report what happened, in plain values, so this class
 * knows nothing about Behat.
 *
 * @package    tool_behatcontrol
 * @copyright  2026 David OC <davidherzlos@gmail.com>
 * @author     David OC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class progress {
    /** @var int How many executed steps to keep in the on-screen log. */
    public const LOG_LENGTH = 40;

    /** @var int How many scenarios have started in this run. */
    protected int $scenarionumber = 0;

    /** @var string Title of the scenario being executed. */
    protected string $scenarioname = '';

    /** @var int Steps in the current scenario, background included, for the progress bar. */
    protected int $totalsteps = 0;

    /** @var int Step counter within the current scenario. */
    protected int $stepindex = 0;

    /** @var float|null When the pending step actually started executing. */
    protected ?float $stepstarted = null;

    /** @var float Seconds spent executing steps, excluding time spent paused. */
    protected float $runtime = 0.0;

    /**
     * Steps executed so far in this scenario, oldest first.
     *
     * Kept on the PHP side rather than in the browser because the bar is destroyed and rebuilt on every
     * page navigation; a log accumulated in JavaScript would reset several times per scenario.
     *
     * @var array
     */
    protected array $steplog = [];

    /**
     * Constructor.
     *
     * @param \core\clock $clock Where the time comes from.
     */
    public function __construct(
        /** @var \core\clock Where the time comes from. */
        protected readonly \core\clock $clock,
    ) {
    }

    /**
     * A new scenario starts: count it, and start its steps and log afresh.
     *
     * @param string $name Title of the scenario.
     * @param int $totalsteps Steps in the scenario, background included.
     */
    public function start_scenario(string $name, int $totalsteps): void {
        $this->scenarionumber++;
        $this->scenarioname = $name;
        $this->totalsteps = $totalsteps;
        $this->stepindex = 0;
        $this->stepstarted = null;
        $this->steplog = [];
    }

    /**
     * A new step is about to be shown, before any pause.
     */
    public function start_step(): void {
        $this->stepindex++;
    }

    /**
     * The step starts executing now, after any pause, so time spent paused is not counted.
     */
    public function step_running(): void {
        $this->stepstarted = $this->now();
    }

    /**
     * The step has finished: add it to the log and to the time spent.
     *
     * @param string $keyword Such as "Given".
     * @param string $text The step text.
     * @param bool $failed Whether the step failed.
     * @param string $message What went wrong; kept only when the step failed.
     * @return float How long the step took, in seconds; 0 if it never started running.
     */
    public function finish_step(string $keyword, string $text, bool $failed, string $message): float {
        $duration = $this->stepstarted === null ? 0.0 : $this->now() - $this->stepstarted;
        $this->stepstarted = null;
        $this->runtime += $duration;

        $this->steplog[] = [
            'index' => $this->stepindex,
            'keyword' => $keyword,
            'text' => $text,
            'result' => $failed ? 'failed' : 'passed',
            'duration' => round($duration, 2),
            'message' => $failed ? $message : '',
        ];
        if (count($this->steplog) > self::LOG_LENGTH) {
            $this->steplog = array_slice($this->steplog, -self::LOG_LENGTH);
        }

        return $duration;
    }

    /**
     * Where the run is, for the bar and the state file.
     *
     * @return array The scenario, stepindex, totalsteps and scenarionumber fields.
     */
    public function fields(): array {
        return [
            'scenario' => $this->scenarioname,
            'stepindex' => $this->stepindex,
            'totalsteps' => $this->totalsteps,
            'scenarionumber' => $this->scenarionumber,
        ];
    }

    /**
     * Steps executed so far in this scenario.
     *
     * @return array Oldest first, at most LOG_LENGTH.
     */
    public function steps(): array {
        return $this->steplog;
    }

    /**
     * Seconds spent executing steps in this run.
     *
     * @return float Time spent paused is not included.
     */
    public function runtime(): float {
        return $this->runtime;
    }

    /**
     * The current time in seconds, with microseconds.
     *
     * @return float
     */
    protected function now(): float {
        return (float) $this->clock->now()->format('U.u');
    }
}
