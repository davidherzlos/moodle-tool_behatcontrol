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

namespace tool_behatcontrol;

/**
 * Shared run state for the Behat execution control bar.
 *
 * The authoritative state lives in a JSON file inside the Behat dataroot rather than in the browser,
 * so that it survives page navigations and Mink session restarts, and so that the CLI can drive a run
 * that is already in progress.
 *
 * @package    tool_behatcontrol
 * @copyright  2026 David OC <davidherzlos@gmail.com>
 * @author     David OC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class state {
    /** @var string Steps run one after the other. */
    public const PLAYING = 'playing';

    /** @var string Execution is frozen before the next step. */
    public const PAUSED = 'paused';

    /** @var string Run exactly one step, then return to PAUSED. */
    public const STEP = 'step';

    /** @var string The user asked for the run to stop. */
    public const ABORTED = 'aborted';

    /** @var array Every field the state file can hold, with its default. */
    public const DEFAULTS = [
        // Behaviour.
        'enabled' => false,
        'state' => self::PLAYING,
        'speed' => 0,
        'pauseonfail' => false,
        'break' => '',
        // Progress, written by the hooks for the bar and the CLI to display.
        // 'keyword'/'steptext' are the step about to run; the 'prev*' fields are the one that just ran,
        // so the bar can always answer both "what happened?" and "what is next?".
        'stepindex' => 0,
        'totalsteps' => 0,
        'scenarionumber' => 0,
        'keyword' => '',
        'steptext' => '',
        'location' => '',
        'scenario' => '',
        'prevkeyword' => '',
        'prevtext' => '',
        'prevduration' => 0,
        'result' => '',
        'resultmessage' => '',
        'runtime' => 0,
        'updated' => 0,
    ];

    /**
     * Path of the state file.
     *
     * Deliberately in the *parent* of the Behat dataroot, alongside Behat's own run_environment.json.
     * $CFG->behat_dataroot itself is not usable: testing_util::reset_dataroot() unlinks everything there
     * that is not in behat_util::$datarootskiponreset ('behat' and 'behattestdir.txt'), and it runs
     * before every scenario, so the state would be wiped part way through a run.
     *
     * Both paths are already resolved by behat_update_vars_for_process() (lib/behat/lib.php), which
     * setup.php calls whenever the behat_* settings exist. The value is therefore the same seen from
     * inside a Behat run and from a plain CLI script.
     *
     * @return string
     */
    public static function filepath(): string {
        global $CFG;

        if (!empty($CFG->behat_dataroot_parent)) {
            $directory = $CFG->behat_dataroot_parent;
        } else if (!empty($CFG->behat_dataroot)) {
            $directory = dirname($CFG->behat_dataroot);
        } else {
            $directory = $CFG->dataroot;
        }

        // Parallel runs share that parent directory, so they must not share a state file.
        $suffix = empty($CFG->behatrunprocess) ? '' : (int) $CFG->behatrunprocess;

        return $directory . '/behatcontrol' . $suffix . '.json';
    }

    /**
     * Read the current state, falling back to defaults for anything missing.
     *
     * @return array
     */
    public static function read(): array {
        $file = self::filepath();
        if (!is_readable($file)) {
            return self::DEFAULTS;
        }

        $decoded = json_decode((string) @file_get_contents($file), true);
        if (!is_array($decoded)) {
            return self::DEFAULTS;
        }

        return array_merge(self::DEFAULTS, $decoded);
    }

    /**
     * Replace the state file wholesale.
     *
     * Written to a temporary file and renamed so a concurrent reader never sees a half-written file.
     * The permissive mode is deliberate: the Behat process and a CLI invocation are often different
     * users (www-data and root) and both need to write here.
     *
     * @param array $values
     * @return array The values as written.
     */
    public static function write(array $values): array {
        $values = array_merge(self::DEFAULTS, array_intersect_key($values, self::DEFAULTS));
        $values['updated'] = time();

        $file = self::filepath();
        $temp = $file . '.' . getmypid() . '.tmp';
        if (@file_put_contents($temp, json_encode($values, JSON_PRETTY_PRINT)) !== false) {
            @rename($temp, $file);
            @chmod($file, 0666);
        }

        return $values;
    }

    /**
     * Merge a partial set of changes into the state file.
     *
     * @param array $changes
     * @return array The full state after the change.
     */
    public static function update(array $changes): array {
        return self::write(array_merge(self::read(), $changes));
    }

    /**
     * Create the state file for a new run, from the one and only switch.
     *
     * Called from the BeforeSuite hook. Deliberately the whole of the configuration story: with
     * MOODLE_BEHAT_CONTROL unset the hooks return on their first line and the plugin has no effect at
     * all. There is no persistent setting anywhere, so a control bar can never be left armed for a run
     * -- or a colleague, or CI -- that did not ask for it.
     *
     * Enabling always starts paused at the first step, which is the reason for enabling it. Slow-mo,
     * breakpoints and pause-on-fail are then set from the bar itself before pressing play.
     *
     * Resetting every run also matters: a leftover 'paused' would otherwise freeze the next one.
     *
     * @return array
     */
    public static function init_for_run(): array {
        $requested = strtolower(trim((string) getenv('MOODLE_BEHAT_CONTROL')));
        $enabled = !in_array($requested, ['', '0', 'off', 'false', 'no'], true);

        return self::write([
            'enabled' => $enabled,
            'state' => $enabled ? self::PAUSED : self::PLAYING,
        ]);
    }

    /**
     * Whether the control bar should do anything at all in this run.
     *
     * @return bool
     */
    public static function enabled(): bool {
        return !empty(self::read()['enabled']);
    }

    /**
     * Turn the bar on mid-run and pause immediately, for the "I take control of the behat run" step.
     *
     * @return array
     */
    public static function enable_and_pause(): array {
        return self::update(['enabled' => true, 'state' => self::PAUSED]);
    }

    /**
     * Apply commands queued up by the buttons in the browser.
     *
     * @param array $commands Command strings, optionally with a ":value" suffix.
     * @return array The full state after the commands.
     */
    public static function apply_commands(array $commands): array {
        $current = self::read();

        foreach ($commands as $command) {
            if (!is_string($command)) {
                continue;
            }

            $value = '';
            if (($position = strpos($command, ':')) !== false) {
                $value = substr($command, $position + 1);
                $command = substr($command, 0, $position);
            }

            switch (trim($command)) {
                case 'play':
                    $current['state'] = self::PLAYING;
                    break;
                case 'pause':
                    $current['state'] = self::PAUSED;
                    break;
                case 'next':
                    $current['state'] = self::STEP;
                    break;
                case 'abort':
                    $current['state'] = self::ABORTED;
                    break;
                case 'speed':
                    $current['speed'] = max(0, (int) $value);
                    break;
                case 'break':
                    $current['break'] = trim($value);
                    break;
                case 'pauseonfail':
                    $current['pauseonfail'] = !empty($value) && $value !== 'false';
                    break;
            }
        }

        return self::write($current);
    }

    /**
     * Whether a step should trigger the configured breakpoint.
     *
     * The pattern is matched literally first, then as a regular expression if it looks like one and
     * compiles. An unparseable pattern must not be allowed to break the run.
     *
     * @param string $pattern
     * @param string $steptext
     * @return bool
     */
    public static function matches_break(string $pattern, string $steptext): bool {
        $pattern = trim($pattern);
        if ($pattern === '' || $steptext === '') {
            return false;
        }

        if (stripos($steptext, $pattern) !== false) {
            return true;
        }

        try {
            return @preg_match('~' . str_replace('~', '\~', $pattern) . '~i', $steptext) === 1;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
