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

/**
 * Interactive play/pause control of Behat step execution, driven from the browser under test.
 *
 * @package    tool_behatcontrol
 * @category   test
 * @copyright  2026 David OC <davidherzlos@gmail.com>
 * @author     David OC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

use Behat\Behat\Hook\Scope\AfterStepScope;
use Behat\Behat\Hook\Scope\BeforeScenarioScope;
use Behat\Behat\Hook\Scope\BeforeStepScope;
use Behat\Mink\Exception\ExpectationException;
use Behat\Testwork\Hook\Scope\BeforeSuiteScope;
use Behat\Testwork\Tester\Result\TestResult;
use tool_behatcontrol\local\browser\bar;
use tool_behatcontrol\local\browser\mink_bar;
use tool_behatcontrol\local\control\command;
use tool_behatcontrol\local\control\progress;
use tool_behatcontrol\local\control\rules;
use tool_behatcontrol\state;

/**
 * Hooks that pause the run at step boundaries and render a control bar in the browser.
 *
 * The bar is injected into a shadow root, so it is unreachable by the XPath and CSS lookups that step
 * definitions perform, and every hook here is wrapped so that a control bar problem can never be the
 * reason a scenario fails.
 *
 * Disabled unless MOODLE_BEHAT_CONTROL is set in the environment, or the "I take control of the behat
 * run" step is used, so normal and CI runs are unaffected.
 *
 * @package    tool_behatcontrol
 * @category   test
 * @copyright  2026 David OC <davidherzlos@gmail.com>
 * @author     David OC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_tool_behatcontrol extends behat_base {
    /** @var int Microseconds between polls of the browser and the state file while paused. */
    public const POLL_INTERVAL = 200000;

    /** @var string The environment variable that switches the control bar on for a run. */
    public const CONTROL_VARIABLE = 'MOODLE_BEHAT_CONTROL';

    /** @var bool Whether this scenario has already been reported as having no browser. */
    protected static $nobrowsernoticed = false;

    /** @var bool Whether the run state has been initialised for this process. */
    protected static $initialised = false;

    /** @var state|null The run state, shared by every scenario of this process. */
    protected static $state = null;

    /** @var bar|null The control bar in the browser, shared by every scenario of this process. */
    protected static $bar = null;

    /** @var progress|null How far the run has got, shared by every scenario of this process. */
    protected static $progress = null;

    // The Moodle coding style accepts the other Behat hook tags, but not @BeforeSuite, which Behat needs here.
    // phpcs:disable moodle.Commenting.ValidTags.Invalid
    /**
     * Reset the control state for this run.
     *
     * Must happen every run: a 'paused' left over from a previous session would otherwise freeze this
     * one with no visible explanation.
     *
     * @param BeforeSuiteScope $scope
     * @BeforeSuite
     */
    public static function behatcontrol_before_suite(BeforeSuiteScope $scope): void {
        // Moodle's behat.yml defines a suite per theme, and this hook fires for every one of them as it
        // starts. Initialising more than once would print the banner repeatedly and, worse, reset the
        // state to paused at each suite boundary, re-freezing a run the user had already resumed.
        if (self::$initialised) {
            return;
        }
        self::$initialised = true;

        try {
            $enabled = rules::enabled_by_setting((string) getenv(self::CONTROL_VARIABLE));
            // Written whole rather than merged: a leftover 'paused' would otherwise freeze this run.
            $state = self::behatcontrol_state()->write(rules::start_of_run($enabled));
            if (empty($state['enabled'])) {
                return;
            }

            fwrite(STDOUT, "\nBehat execution control is on: the run is paused at its first step and " .
                "waits for you to press play in the browser.\n" .
                "Scenarios without '@javascript' have no browser and are never paused.\n");
        } catch (Throwable $e) {
            // Never prevent a run from starting because of the control bar.
            return;
        }
    }
    // phpcs:enable moodle.Commenting.ValidTags.Invalid

    /**
     * Remember the scenario title and restart the step counter.
     *
     * @param BeforeScenarioScope $scope
     * @BeforeScenario
     */
    public function behatcontrol_before_scenario(BeforeScenarioScope $scope): void {
        $scenario = $scope->getScenario();

        // For a Scenario Outline, getTitle() is the example row ("| teacher1 |"), which is meaningless on
        // its own; the outline's own title is what identifies it.
        if ($scenario instanceof \Behat\Gherkin\Node\ExampleNode) {
            $name = $scenario->getOutlineTitle() . ' [' . trim((string) $scenario->getTitle(), " |\t") . ']';
        } else {
            $name = (string) $scenario->getTitle();
        }

        // Background steps run as part of the scenario, so both count towards the progress bar.
        $background = $scope->getFeature()->getBackground();
        $totalsteps = count($scenario->getSteps()) + ($background ? count($background->getSteps()) : 0);

        self::behatcontrol_progress()->start_scenario($name, $totalsteps);
        self::$nobrowsernoticed = false;
    }

    /**
     * Render the bar and, if paused, block until the user asks for the step to run.
     *
     * @param BeforeStepScope $scope
     * @BeforeStep
     */
    public function behatcontrol_before_step(BeforeStepScope $scope): void {
        self::behatcontrol_progress()->start_step();

        if (!$this->behatcontrol_active()) {
            $this->behatcontrol_notice_no_browser();
            return;
        }

        $aborted = false;
        try {
            $step = $scope->getStep();
            $aborted = $this->behatcontrol_wait([
                'keyword' => trim($step->getKeyword()),
                'steptext' => $step->getText(),
                'location' => $this->behatcontrol_location($scope->getFeature()->getFile(), $step->getLine()),
            ] + self::behatcontrol_progress()->fields());

            // Started after the wait, so that a step's reported duration is how long the step took and
            // not how long somebody left the run paused looking at it.
            self::behatcontrol_progress()->step_running();
        } catch (Throwable $e) {
            // The control bar must never fail a test. Let the step run as if it were not there.
            return;
        }

        // Thrown outside the catch above so that an abort is not swallowed as a control bar error.
        if ($aborted) {
            throw new ExpectationException(
                'Behat run aborted from the browser control bar.',
                $this->getSession()
            );
        }
    }

    /**
     * Show the outcome of the step just executed and, on failure, hold the browser on the failed page.
     *
     * Core's own AfterStep hook is registered first, so the faildump has already been written by the
     * time this runs; the page itself is untouched until the scenario is torn down, which is what makes
     * pausing here useful.
     *
     * @param AfterStepScope $scope
     * @AfterStep
     */
    public function behatcontrol_after_step(AfterStepScope $scope): void {
        if (!$this->behatcontrol_active()) {
            return;
        }

        try {
            $result = $scope->getTestResult();
            $failed = $result->getResultCode() === TestResult::FAILED;

            $message = '';
            if ($result instanceof \Behat\Behat\Tester\Result\ExecutedStepResult && $result->hasException()) {
                $message = shorten_text($result->getException()->getMessage(), 300, true);
            }

            $step = $scope->getStep();
            $progress = self::behatcontrol_progress();
            $duration = $progress->finish_step(trim($step->getKeyword()), $step->getText(), $failed, $message);

            $state = self::behatcontrol_state()->update([
                'result' => $failed ? 'failed' : 'passed',
                'resultmessage' => $message,
                'prevkeyword' => trim($step->getKeyword()),
                'prevtext' => $step->getText(),
                'prevduration' => round($duration, 2),
                'runtime' => round($progress->runtime(), 1),
            ]);

            if (!$failed || empty($state['pauseonfail'])) {
                return;
            }

            // Freeze on the failure. An abort chosen here is left in the state file: the remaining steps
            // of a failed scenario are skipped by Behat, so it takes effect at the next scenario.
            $this->behatcontrol_wait([
                'keyword' => trim($step->getKeyword()),
                'steptext' => $step->getText(),
                'location' => $this->behatcontrol_location($scope->getFeature()->getFile(), $step->getLine()),
            ] + $progress->fields(), rules::PAUSED);
        } catch (Throwable $e) {
            return;
        }
    }

    /**
     * Enable the control bar from within a feature and pause immediately.
     *
     * Unlike core's "I pause", which reads from the terminal, this hands control to the browser, so the
     * run can be resumed, stepped or slowed down from the page itself.
     *
     * @Given /^I take control of the behat run$/
     */
    public function i_take_control_of_the_behat_run(): void {
        if (!$this->running_javascript()) {
            throw new ExpectationException(
                'The behat control bar needs a real browser, so this step requires @javascript.',
                $this->getSession()
            );
        }

        self::behatcontrol_state()->change(fn(array $current) => rules::take_control($current));

        $fields = self::behatcontrol_progress()->fields();
        $aborted = $this->behatcontrol_wait([
            'keyword' => '',
            'steptext' => 'I take control of the behat run',
            'location' => '',
            'scenario' => $fields['scenario'],
            'stepindex' => $fields['stepindex'],
        ]);

        if ($aborted) {
            throw new ExpectationException(
                'Behat run aborted from the browser control bar.',
                $this->getSession()
            );
        }
    }

    /**
     * The run state, created on first use.
     *
     * @return state
     */
    protected static function behatcontrol_state(): state {
        if (self::$state === null) {
            self::$state = state::from_default_store();
        }

        return self::$state;
    }

    /**
     * How far the run has got, created on first use.
     *
     * @return progress
     */
    protected static function behatcontrol_progress(): progress {
        if (self::$progress === null) {
            self::$progress = new progress(\core\di::get(\core\clock::class));
        }

        return self::$progress;
    }

    /**
     * The control bar in the browser, created on first use.
     *
     * @return bar
     */
    protected function behatcontrol_bar(): bar {
        if (self::$bar === null) {
            self::$bar = new mink_bar($this->getMink());
        }

        return self::$bar;
    }

    /**
     * Whether the hooks should do anything for this step.
     *
     * @return bool
     */
    protected function behatcontrol_active(): bool {
        try {
            return $this->running_javascript() && self::behatcontrol_state()->enabled();
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Say once per scenario that there is no browser to draw the bar in.
     *
     * Without this, running something like --tags="@mod_page" looks broken: scenarios with no
     * "@javascript" tag execute against the browserkit driver, which has no browser at all, so no bar
     * can appear and nothing explains why.
     *
     * @return void
     */
    protected function behatcontrol_notice_no_browser(): void {
        if (self::$nobrowsernoticed) {
            return;
        }
        self::$nobrowsernoticed = true;

        try {
            if (!self::behatcontrol_state()->enabled() || $this->running_javascript()) {
                return;
            }

            $scenario = self::behatcontrol_progress()->fields()['scenario'];
            $name = $scenario !== '' ? '"' . $scenario . '"' : 'this scenario';
            fwrite(STDOUT, "\nBehat control: {$name} has no '@javascript' tag, so it runs without a " .
                "browser and the control bar cannot be shown. The bar returns on the next " .
                "'@javascript' scenario.\n");
        } catch (Throwable $e) {
            return;
        }
    }

    /**
     * Render the bar, apply whatever the user clicked, and block while the state says paused.
     *
     * @param array $stepinfo Display fields describing the step in question.
     * @param string|null $forcestate State to switch to before waiting, e.g. pause on failure.
     * @return bool Whether the user asked for the run to be aborted.
     */
    protected function behatcontrol_wait(array $stepinfo, ?string $forcestate = null): bool {
        $state = self::behatcontrol_state()->update($stepinfo + ($forcestate ? ['state' => $forcestate] : []));

        // A breakpoint only ever pauses; it must not restart a run the user has already paused.
        if ($state['state'] === rules::PLAYING && rules::matches_break($state['break'], $stepinfo['steptext'])) {
            $state = self::behatcontrol_state()->update(['state' => rules::PAUSED]);
        }

        while (true) {
            $sentstate = $state['state'];
            $commands = $this->behatcontrol_bar()->sync([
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
                'steps' => self::behatcontrol_progress()->steps(),
            ] + $stepinfo);

            if ($commands) {
                $state = self::behatcontrol_state()->change(
                    fn(array $current) => rules::apply_commands($current, command::from_list($commands))
                );
            }

            if ($state['state'] === rules::ABORTED) {
                return true;
            }

            if ($state['state'] === rules::STEP) {
                // Consume the single step, so the next one pauses again.
                self::behatcontrol_state()->update(['state' => rules::PAUSED]);

                // Tell the bar the step is now executing. Without this it would still be rendered as
                // paused, leaving its buttons as hit-test targets, and Selenium would refuse to click a
                // page element underneath them with "element click intercepted".
                $this->behatcontrol_bar()->sync(['state' => 'running'] + $stepinfo);
                return false;
            }

            if ($state['state'] === rules::PLAYING) {
                // Same reason as the STEP branch above. On the first step after the user presses play
                // the bar is still drawn as paused, because that is the state the sync above carried,
                // so its controls and log are live hit-test targets while that step runs. Only resend
                // when the state actually changed, to keep continuous playback at one round trip.
                if ($sentstate !== rules::PLAYING) {
                    $this->behatcontrol_bar()->sync(['state' => 'running'] + $stepinfo);
                }
                if ((int) $state['speed'] > 0) {
                    usleep((int) $state['speed'] * 1000);
                }
                return false;
            }

            // Paused. The poll doubles as keepalive traffic: the Selenium node kills sessions that are
            // idle for sessionTimeout (300s by default), which an unattended pause would otherwise hit.
            usleep(self::POLL_INTERVAL);

            // Re-read so that changes made by cli/control.php are picked up too.
            $state = self::behatcontrol_state()->read();
        }
    }

    /**
     * Short "file.feature:12" label for the bar.
     *
     * @param string|null $file
     * @param int|null $line
     * @return string
     */
    protected function behatcontrol_location(?string $file, ?int $line): string {
        if (empty($file)) {
            return '';
        }

        return basename($file) . ($line ? ':' . $line : '');
    }
}
