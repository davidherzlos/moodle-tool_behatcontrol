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

use tool_behatcontrol\local\control\rules;
use tool_behatcontrol\local\storage\file_state_store;
use tool_behatcontrol\local\storage\state_store;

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
    /** @var array Every field the state file can hold, with its default. */
    public const DEFAULTS = [
        // Behaviour.
        'enabled' => false,
        'state' => rules::PLAYING,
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
     * @return string
     */
    public static function filepath(): string {
        return file_state_store::default_path();
    }

    /**
     * Constructor.
     *
     * @param state_store $store Where the state is saved.
     */
    public function __construct(
        /** @var state_store Where the state is saved. */
        protected readonly state_store $store,
    ) {
    }

    /**
     * The state of this Behat run, saved in the usual JSON file.
     *
     * @return self
     */
    public static function from_default_store(): self {
        return new self(new file_state_store(self::filepath()));
    }

    /**
     * Read the current state, falling back to defaults for anything missing.
     *
     * @return array
     */
    public function read(): array {
        return array_merge(self::DEFAULTS, $this->store->load());
    }

    /**
     * Replace the saved state wholesale.
     *
     * @param array $values
     * @return array The values as written.
     */
    public function write(array $values): array {
        $values = array_merge(self::DEFAULTS, array_intersect_key($values, self::DEFAULTS));
        $values['updated'] = time();
        $this->store->save($values);

        return $values;
    }

    /**
     * Load the state, let a rule turn it into the new one, and save the result.
     *
     * The single place where the state is read, changed and written back.
     *
     * @param callable $rule Takes the current state array and returns the new one.
     * @return array The state as saved.
     */
    public function change(callable $rule): array {
        return $this->write($rule($this->read()));
    }

    /**
     * Merge a partial set of changes into the state file.
     *
     * @param array $changes
     * @return array The full state after the change.
     */
    public function update(array $changes): array {
        return $this->change(fn(array $current) => array_merge($current, $changes));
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
    public function init_for_run(): array {
        $requested = strtolower(trim((string) getenv('MOODLE_BEHAT_CONTROL')));
        $enabled = !in_array($requested, ['', '0', 'off', 'false', 'no'], true);

        return $this->write([
            'enabled' => $enabled,
            'state' => $enabled ? rules::PAUSED : rules::PLAYING,
        ]);
    }

    /**
     * Whether the control bar should do anything at all in this run.
     *
     * @return bool
     */
    public function enabled(): bool {
        return !empty($this->read()['enabled']);
    }

    /**
     * Turn the bar on mid-run and pause immediately, for the "I take control of the behat run" step.
     *
     * @return array
     */
    public function enable_and_pause(): array {
        return $this->update(['enabled' => true, 'state' => rules::PAUSED]);
    }

    /**
     * Apply commands queued up by the buttons in the browser.
     *
     * @param array $commands Command strings, optionally with a ":value" suffix.
     * @return array The full state after the commands.
     */
    public function apply_commands(array $commands): array {
        $current = $this->read();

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
                    $current['state'] = rules::PLAYING;
                    break;
                case 'pause':
                    $current['state'] = rules::PAUSED;
                    break;
                case 'next':
                    $current['state'] = rules::STEP;
                    break;
                case 'abort':
                    $current['state'] = rules::ABORTED;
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

        return $this->write($current);
    }
}
