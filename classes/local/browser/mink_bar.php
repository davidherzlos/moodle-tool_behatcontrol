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

use Behat\Mink\Mink;

/**
 * The control bar, put on the page under test through Mink and read back from it.
 *
 * @package    tool_behatcontrol
 * @copyright  2026 David OC <davidherzlos@gmail.com>
 * @author     David OC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mink_bar implements bar {
    /** @var int Must match VERSION in js/controlbar.js, so a stale bar is replaced after an update. */
    public const JS_VERSION = 6;

    /** @var string|null Contents of js/controlbar.js, read once. */
    protected ?string $js = null;

    /** @var bool Whether the bar has been synced yet in this run. */
    protected bool $syncedonce = false;

    /**
     * Constructor.
     *
     * @param Mink $mink Behat's browser sessions; asked for the current one at every sync.
     */
    public function __construct(
        /** @var Mink Behat's browser sessions; asked for the current one at every sync. */
        protected readonly Mink $mink,
    ) {
    }

    /**
     * Push the state into the bar and return the commands the user queued up.
     *
     * Re-injects the bar when it is missing, which is the normal case after any page navigation.
     *
     * @param array $payload State and step information to display.
     * @return array Command texts such as "play" or "speed:500", oldest first.
     */
    public function sync(array $payload): array {
        $session = $this->mink->getSession();
        if (!$session->isStarted()) {
            return [];
        }

        // Clicks live in the browser's localStorage so they survive a navigation, which also means a
        // click left unconsumed by an earlier run would be replayed into this one. Tell the bar to bin
        // whatever is queued the first time this run talks to it.
        if (!$this->syncedonce) {
            $this->syncedonce = true;
            $payload['reset'] = true;
        }

        $json = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $version = self::JS_VERSION;
        $sync = "return (window.__behatctrl && window.__behatctrl.version === {$version})" .
            " ? window.__behatctrl.sync({$json}) : null;";

        $result = $session->evaluateScript($sync);
        if ($result === null) {
            $session->executeScript($this->js());
            $result = $session->evaluateScript($sync);
        }

        if (!is_array($result) || empty($result['commands']) || !is_array($result['commands'])) {
            return [];
        }

        return $result['commands'];
    }

    /**
     * The control bar source, read from disk once.
     *
     * @return string
     */
    protected function js(): string {
        if ($this->js === null) {
            $this->js = (string) file_get_contents(__DIR__ . '/../../../js/controlbar.js');
        }

        return $this->js;
    }
}
