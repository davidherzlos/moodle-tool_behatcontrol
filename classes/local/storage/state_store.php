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
 * Where the run state is kept between steps, page loads and processes.
 *
 * Only loads and saves. Filling in defaults and checking fields is the caller's job.
 *
 * @package    tool_behatcontrol
 * @copyright  2026 David OC <davidherzlos@gmail.com>
 * @author     David OC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface state_store {
    /**
     * Load the saved values.
     *
     * @return array The saved values, or an empty array if there are none or they cannot be read.
     */
    public function load(): array;

    /**
     * Save the values, replacing whatever was saved before.
     *
     * @param array $values
     * @return void
     */
    public function save(array $values): void;
}
