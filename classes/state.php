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
     * Whether the control bar should do anything at all in this run.
     *
     * @return bool
     */
    public function enabled(): bool {
        return !empty($this->read()['enabled']);
    }
}
