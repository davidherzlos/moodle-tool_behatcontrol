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

use tool_behatcontrol\local\browser\bar;

/**
 * A control bar with no browser: records what it is shown and answers with clicks prepared by the test.
 *
 * @package    tool_behatcontrol
 * @category   test
 * @copyright  2026 David OC <davidherzlos@gmail.com>
 * @author     David OC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fake_bar implements bar {
    /** @var array Every payload shown, in order. */
    public array $payloads = [];

    /** @var array The clicks to answer with, one list of command texts per sync, in order. */
    public array $clicks = [];

    /**
     * Record the payload and answer with the next prepared clicks.
     *
     * A "running" payload only tells the bar a step is executing, so it is answered with no clicks and
     * does not use up a prepared answer.
     *
     * @param array $payload
     * @return array Command texts.
     * @throws \RuntimeException When more answers are asked for than were prepared, so a test that would
     *     otherwise wait forever fails instead.
     */
    public function sync(array $payload): array {
        $this->payloads[] = $payload;
        if (($payload['state'] ?? '') === bar::RUNNING) {
            return [];
        }
        if (!$this->clicks) {
            throw new \RuntimeException('The bar was synced more often than the test prepared clicks for.');
        }

        return array_shift($this->clicks);
    }
}
