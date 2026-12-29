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
 * The control bar, loaded into the page under test as an AMD module through Mink and read back from it.
 *
 * Loaded the way Moodle's own Behat steps run JavaScript: a require() call in the page, so the browser
 * gets the built module from Moodle like any other.
 *
 * @package    tool_behatcontrol
 * @copyright  2026 David OC <davidherzlos@gmail.com>
 * @author     David OC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mink_bar implements bar {
    /** @var string The AMD module that draws the bar. */
    public const MODULE = 'tool_behatcontrol/controlbar-lazy';

    /** @var int Microseconds between checks while the module loads. */
    public const LOAD_INTERVAL = 50000;

    /** @var int How many checks before giving up for this sync; together about two seconds. */
    public const LOAD_ATTEMPTS = 40;

    /** @var bool Whether the bar has been reached yet in this run. */
    protected bool $syncedonce = false;

    /** @var string|null The last page reported as having no Moodle JavaScript. */
    protected ?string $noticedurl = null;

    /** @var \Closure Waits for the given number of microseconds. */
    protected readonly \Closure $sleep;

    /** @var \Closure Prints a message for the person running the tests. */
    protected readonly \Closure $notice;

    /**
     * Constructor.
     *
     * @param Mink $mink Behat's browser sessions; asked for the current one at every sync.
     * @param \Closure|null $sleep Waits for the given number of microseconds; usleep() by default.
     * @param \Closure|null $notice Prints a message for the terminal; standard output by default.
     */
    public function __construct(
        /** @var Mink Behat's browser sessions; asked for the current one at every sync. */
        protected readonly Mink $mink,
        ?\Closure $sleep = null,
        ?\Closure $notice = null,
    ) {
        $this->sleep = $sleep ?? usleep(...);
        $this->notice = $notice ?? function (string $message): void {
            fwrite(STDOUT, $message);
        };
    }

    /**
     * Push the state into the bar and return the commands the user queued up.
     *
     * Loads the module when the page does not have it yet, which is the normal case after any page
     * navigation.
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
        // whatever is queued the first time this run reaches it.
        if (!$this->syncedonce) {
            $payload['reset'] = true;
        }

        $json = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $module = self::MODULE;
        $sync = "return (function() {" .
            " if (typeof window.require !== 'function' || typeof window.require.defined !== 'function') {" .
            " return {loader: false}; }" .
            " return window.require.defined('{$module}') ? require('{$module}').sync({$json}) : null;" .
            " })();";

        $result = $session->evaluateScript($sync);
        if ($result === null) {
            $session->executeScript("require(['{$module}']);");
            for ($attempt = 0; $attempt < self::LOAD_ATTEMPTS && $result === null; $attempt++) {
                ($this->sleep)(self::LOAD_INTERVAL);
                $result = $session->evaluateScript($sync);
            }
        }

        if (is_array($result) && array_key_exists('loader', $result) && $result['loader'] === false) {
            $this->notice_no_loader((string) $session->getCurrentUrl());
            return [];
        }
        if ($result === null) {
            return [];
        }
        $this->syncedonce = true;

        if (!is_array($result) || empty($result['commands']) || !is_array($result['commands'])) {
            return [];
        }

        return $result['commands'];
    }

    /**
     * Say once per page that it has no Moodle JavaScript, so the bar cannot be shown there.
     *
     * The run still pauses as usual on such a page; only the bar is missing.
     *
     * @param string $url The page.
     */
    protected function notice_no_loader(string $url): void {
        if ($url === $this->noticedurl) {
            return;
        }
        $this->noticedurl = $url;

        ($this->notice)("\nBehat control: {$url} has no Moodle JavaScript, so the control bar cannot be " .
            "shown on it. Pausing still works: use the plugin's cli/control.php (play, next, abort) " .
            "until the run reaches a Moodle page again.\n");
    }
}
