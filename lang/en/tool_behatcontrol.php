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
 * Strings for tool_behatcontrol.
 *
 * @package    tool_behatcontrol
 * @copyright  2026 David OC <davidherzlos@gmail.com>
 * @author     David OC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['bar_badge_aborted'] = 'ABORTED';
$string['bar_badge_paused'] = 'PAUSED';
$string['bar_badge_playing'] = 'PLAYING';
$string['bar_badge_running'] = 'RUNNING';
$string['bar_badge_step'] = 'STEPPING';
$string['bar_break_clear'] = 'Clear';
$string['bar_break_clear_title'] = 'Remove the breakpoint';
$string['bar_break_label'] = 'Pause at a step containing:';
$string['bar_break_placeholder'] = 'e.g. I press "Save changes"';
$string['bar_break_set'] = 'Set';
$string['bar_break_set_title'] = 'Apply the breakpoint';
$string['bar_chip_next'] = 'NEXT';
$string['bar_chip_running'] = 'RUNNING';
$string['bar_headline_aborted'] = 'Stopping the run…';
$string['bar_headline_paused'] = 'Paused — waiting for you';
$string['bar_headline_playing'] = 'Running the test…';
$string['bar_headline_step'] = 'Running one step…';
$string['bar_hide'] = 'Hide';
$string['bar_hide_title'] = 'Shrink to a small badge';
$string['bar_log_empty'] = 'The test has not run any steps yet.';
$string['bar_more'] = 'More';
$string['bar_more_title'] = 'Breakpoints and failure behaviour';
$string['bar_next'] = 'Run NEXT step';
$string['bar_next_title'] = 'Run only the step marked NEXT below, then pause again';
$string['bar_off'] = 'off';
$string['bar_on'] = 'on';
$string['bar_pause'] = 'Pause';
$string['bar_pause_title'] = 'Pause before the next step';
$string['bar_pauseonfail'] = 'Pause if a step fails: {$a}';
$string['bar_pauseonfail_title'] = 'Stop as soon as something breaks';
$string['bar_play'] = 'Play';
$string['bar_play_title'] = 'Continue running the test';
$string['bar_seconds'] = '{$a}s';
$string['bar_show'] = 'Show test controls';
$string['bar_speed'] = 'Slow-mo: {$a}';
$string['bar_speed_title'] = 'Slow the test down so you can follow it';
$string['bar_step'] = 'Step {$a}';
$string['bar_stepof'] = 'Step {$a->index} of {$a->total}';
$string['bar_stop'] = 'Stop run';
$string['bar_stop_confirm'] = 'Click again to stop';
$string['bar_stop_title'] = 'Stop the whole test run';
$string['bar_test'] = 'Test {$a}';
$string['bar_testlabel'] = 'Test:';
$string['cli_closedsession'] = 'Closed session {$a->id} (HTTP {$a->code}).';
$string['cli_done'] = 'Behat control: {$a}.';
$string['cli_gridunreachable'] = 'Could not reach the Selenium grid at {$a}.';
$string['cli_ms'] = '{$a}ms';
$string['cli_no'] = 'no';
$string['cli_nofile'] = '(does not exist yet)';
$string['cli_none'] = '(none)';
$string['cli_nosessions'] = 'No browser sessions open on {$a}; nothing to clean up.';
$string['cli_set'] = 'Behat control: {$a->action} set to \'{$a->value}\'.';
$string['cli_status_breakpoint'] = 'Breakpoint:';
$string['cli_status_enabled'] = 'Enabled:';
$string['cli_status_file'] = 'State file:';
$string['cli_status_pauseonfail'] = 'Pause fail:';
$string['cli_status_result'] = 'Last result:';
$string['cli_status_scenario'] = 'Scenario:';
$string['cli_status_speed'] = 'Slow-mo:';
$string['cli_status_state'] = 'State:';
$string['cli_status_step'] = 'Step:';
$string['cli_status_updated'] = 'Updated:';
$string['cli_unknownaction'] = 'Unknown action \'{$a}\'.';
$string['cli_updatedago'] = '{$a->time} ({$a->seconds}s ago)';
$string['cli_yes'] = 'yes';
$string['notice_banner'] = 'Behat execution control is on: the run is paused at its first step and waits for you to press play in the browser.';
$string['notice_banner_nojs'] = 'Scenarios without \'@javascript\' have no browser and are never paused.';
$string['notice_nojs'] = 'Behat control: {$a} has no \'@javascript\' tag, so it runs without a browser and the control bar cannot be shown. The bar returns on the next \'@javascript\' scenario.';
$string['notice_noloader'] = 'Behat control: {$a} has no Moodle JavaScript, so the control bar cannot be shown on it. Pausing still works: use the plugin\'s cli/control.php (play, next, abort) until the run reaches a Moodle page again.';
$string['notice_thisscenario'] = 'this scenario';
$string['pluginname'] = 'Behat execution control';
$string['privacy:metadata'] = 'The Behat execution control plugin does not store any personal data.';
