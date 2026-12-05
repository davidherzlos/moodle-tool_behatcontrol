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

namespace tool_behatcontrol\local\storage;

/**
 * Keeps the run state in a JSON file, so the Behat run and cli/control.php can share it.
 *
 * @package    tool_behatcontrol
 * @copyright  2026 David OC <davidherzlos@gmail.com>
 * @author     David OC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class file_state_store implements state_store {
    /**
     * Constructor.
     *
     * @param string $path Full path of the JSON file.
     */
    public function __construct(
        /** @var string Full path of the JSON file. */
        protected readonly string $path,
    ) {
    }

    /**
     * Path of the state file for this Behat run.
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
    public static function default_path(): string {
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
     * Load the saved values.
     *
     * @return array The saved values, or an empty array if the file is missing or not valid JSON.
     */
    public function load(): array {
        if (!is_readable($this->path)) {
            return [];
        }

        $decoded = json_decode((string) @file_get_contents($this->path), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Save the values, replacing the whole file.
     *
     * Written to a temporary file and renamed so a concurrent reader never sees a half-written file.
     * The permissive mode is deliberate: the Behat process and a CLI invocation are often different
     * users (www-data and root) and both need to write here.
     *
     * @param array $values
     * @return void
     */
    public function save(array $values): void {
        $temp = $this->path . '.' . getmypid() . '.tmp';
        if (@file_put_contents($temp, json_encode($values, JSON_PRETTY_PRINT)) !== false) {
            @rename($temp, $this->path);
            @chmod($this->path, 0666);
        }
    }
}
