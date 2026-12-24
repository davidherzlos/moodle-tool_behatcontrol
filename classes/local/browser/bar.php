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

namespace tool_behatcontrol\local\browser;

/**
 * The control bar in the browser under test: shows the run and collects the user's clicks.
 *
 * @package    tool_behatcontrol
 * @copyright  2026 David OC <davidherzlos@gmail.com>
 * @author     David OC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface bar {
    /** @var string Shown while a step executes, so the bar keeps out of the way of the page under test. */
    public const RUNNING = 'running';

    /**
     * Show this in the browser and return what the user clicked since the last call.
     *
     * @param array $payload State and step information to display.
     * @return array Command texts such as "play" or "speed:500", oldest first.
     */
    public function sync(array $payload): array;
}
