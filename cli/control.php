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
 * Drive the Behat execution control bar from the terminal.
 *
 * Writes the same state file the browser bar and the Behat hooks use, so it can pause, resume, step or
 * stop a run that is already in progress -- useful when VNC is unavailable.
 *
 * @package    tool_behatcontrol
 * @copyright  2026 David OC <davidherzlos@gmail.com>
 * @author     David OC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use tool_behatcontrol\local\control\command;
use tool_behatcontrol\local\control\rules;
use tool_behatcontrol\state;

// Help text stays in plain English, as in Moodle's own CLI scripts.
$usage = <<<EOT
Control Behat step execution.

Usage:
    php admin/tool/behatcontrol/cli/control.php <action>

Actions:
    status              Show the current state and the step the run is sitting on.
    play                Resume execution.
    pause               Pause before the next step.
    next                Run exactly one step, then pause again.
    abort               Stop the run at the next step boundary.
    speed=<ms>          Delay before every step while playing (0 to turn off).
    break=<pattern>     Pause on steps matching this text or regex ("break=" clears it).
    pauseonfail=<0|1>   Pause as soon as a step fails.
    free-browser        Close browser sessions left behind on the Selenium grid, e.g. after Ctrl+C.
                        Run it only when no behat run is in progress -- it would close that run's
                        browser too.

The control bar is switched on only by MOODLE_BEHAT_CONTROL=1 on the behat command itself; these actions
drive a run that is already going. The state file is shared with it, so they take effect within a
fraction of a second while a run is paused, or at the next step boundary while it is playing.

EOT;

[$options, $unrecognised] = cli_get_params(['help' => false], ['h' => 'help']);

if ($options['help']) {
    cli_write($usage);
    exit(0);
}

$action = trim((string) reset($unrecognised));
if ($action === '') {
    cli_write($usage);
    exit(1);
}

$value = '';
if (($position = strpos($action, '=')) !== false) {
    $value = substr($action, $position + 1);
    $action = substr($action, 0, $position);
}

$state = state::from_default_store();

switch ($action) {
    case 'status':
        $current = $state->read();
        $yesno = fn($value) => get_string(!empty($value) ? 'cli_yes' : 'cli_no', 'tool_behatcontrol');
        $ornone = fn(string $value) => $value !== '' ? $value : get_string('cli_none', 'tool_behatcontrol');

        // Every value starts in the same column, whatever the length of the labels in this language.
        $labels = [];
        $names = ['file', 'enabled', 'state', 'speed', 'pauseonfail', 'breakpoint', 'scenario', 'step', 'result', 'updated'];
        foreach ($names as $name) {
            $labels[$name] = get_string('cli_status_' . $name, 'tool_behatcontrol');
        }
        $width = max(array_map(fn(string $label) => core_text::strlen($label), $labels)) + 1;
        $line = function (string $name, string $text) use ($labels, $width): void {
            $label = $name === '' ? '' : $labels[$name];
            cli_writeln($label . str_repeat(' ', $width - core_text::strlen($label)) . $text);
        };

        $line('file', state::filepath() .
            (is_readable(state::filepath()) ? '' : ' ' . get_string('cli_nofile', 'tool_behatcontrol')));
        $line('enabled', $yesno($current['enabled']));
        $line('state', $current['state']);
        $line('speed', get_string('cli_ms', 'tool_behatcontrol', (int) $current['speed']));
        $line('pauseonfail', $yesno($current['pauseonfail']));
        $line('breakpoint', $ornone($current['break']));
        $line('scenario', $ornone($current['scenario']));
        $line('step', '#' . (int) $current['stepindex'] . ' ' .
            trim($current['keyword'] . ' ' . $current['steptext']) .
            ($current['location'] !== '' ? '   ' . $current['location'] : ''));
        $line('result', $ornone($current['result']));
        if ($current['resultmessage'] !== '') {
            $line('', $current['resultmessage']);
        }
        if (!empty($current['updated'])) {
            $line('updated', get_string('cli_updatedago', 'tool_behatcontrol', (object) [
                'time' => userdate($current['updated'], '%H:%M:%S'),
                'seconds' => max(0, time() - (int) $current['updated']),
            ]));
        }
        break;

    case 'play':
    case 'pause':
    case 'next':
    case 'abort':
        $state->change(fn(array $current) => rules::apply_command($current, new command($action)));
        cli_writeln(get_string('cli_done', 'tool_behatcontrol', $action));
        break;

    case 'speed':
    case 'break':
    case 'pauseonfail':
        $state->change(fn(array $current) => rules::apply_command($current, new command($action, $value)));
        cli_writeln(get_string('cli_set', 'tool_behatcontrol', (object) ['action' => $action, 'value' => $value]));
        break;

    case 'free-browser':
        // Ctrl+C kills PHP outright (this stack has no pcntl extension, so nothing can run on the way
        // out) and the WebDriver session survives. A Selenium node with maxSessions=1 then has no free
        // slot, and the next run silently opens no browser at all until the node's sessionTimeout
        // reaps the orphan, which is 300s by default.
        $wdhost = $CFG->behat_profiles['default']['wd_host'] ?? 'http://localhost:4444/wd/hub';
        $grid = preg_replace('#/wd/hub/?$#', '', $wdhost);

        $context = stream_context_create(['http' => ['timeout' => 10, 'ignore_errors' => true]]);
        $status = json_decode((string) @file_get_contents("{$grid}/status", false, $context), true);
        if (!is_array($status)) {
            cli_error(get_string('cli_gridunreachable', 'tool_behatcontrol', $grid));
        }

        $sessions = [];
        foreach ($status['value']['nodes'] ?? [] as $node) {
            foreach ($node['slots'] ?? [] as $slot) {
                if (!empty($slot['session']['sessionId'])) {
                    $sessions[] = $slot['session']['sessionId'];
                }
            }
        }

        if (!$sessions) {
            cli_writeln(get_string('cli_nosessions', 'tool_behatcontrol', $grid));
            break;
        }

        foreach ($sessions as $sessionid) {
            $handle = curl_init("{$grid}/session/{$sessionid}");
            curl_setopt_array($handle, [
                CURLOPT_CUSTOMREQUEST => 'DELETE',
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 15,
            ]);
            curl_exec($handle);
            $code = curl_getinfo($handle, CURLINFO_HTTP_CODE);
            curl_close($handle);
            cli_writeln(get_string('cli_closedsession', 'tool_behatcontrol', (object) ['id' => $sessionid, 'code' => $code]));
        }
        break;

    default:
        cli_write($usage);
        cli_error(get_string('cli_unknownaction', 'tool_behatcontrol', $action));
}
