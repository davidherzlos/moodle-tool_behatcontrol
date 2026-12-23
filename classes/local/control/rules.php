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

namespace tool_behatcontrol\local\control;

/**
 * The rules that decide how a Behat run is controlled.
 *
 * Pure functions only: they take data and return data, and never load, save or talk to a browser.
 *
 * @package    tool_behatcontrol
 * @copyright  2026 David OC <davidherzlos@gmail.com>
 * @author     David OC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rules {
    /** @var string Steps run one after the other. */
    public const PLAYING = 'playing';

    /** @var string Execution is frozen before the next step. */
    public const PAUSED = 'paused';

    /** @var string Run exactly one step, then return to PAUSED. */
    public const STEP = 'step';

    /** @var string The user asked for the run to stop. */
    public const ABORTED = 'aborted';

    /**
     * Whether a step should trigger the configured breakpoint.
     *
     * The pattern is matched literally first, then as a regular expression if it looks like one and
     * compiles. An unparseable pattern must not be allowed to break the run.
     *
     * @param string $pattern
     * @param string $steptext
     * @return bool
     */
    public static function matches_break(string $pattern, string $steptext): bool {
        $pattern = trim($pattern);
        if ($pattern === '' || $steptext === '') {
            return false;
        }

        if (stripos($steptext, $pattern) !== false) {
            return true;
        }

        try {
            return @preg_match('~' . str_replace('~', '\~', $pattern) . '~i', $steptext) === 1;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Whether a MOODLE_BEHAT_CONTROL value switches the bar on.
     *
     * Deliberately the whole of the configuration story: with the variable unset the hooks return on
     * their first line and the plugin has no effect at all. There is no persistent setting anywhere, so
     * a control bar can never be left armed for a run -- or a colleague, or CI -- that did not ask for it.
     * Only an "off" word switches it off; any other value switches it on.
     *
     * @param string $value The value of the variable, or '' when it is not set.
     * @return bool
     */
    public static function enabled_by_setting(string $value): bool {
        return !in_array(strtolower(trim($value)), ['', '0', 'off', 'false', 'no'], true);
    }

    /**
     * The fields a new run starts with.
     *
     * Enabling always starts paused at the first step, which is the reason for enabling it. Slow-mo,
     * breakpoints and pause-on-fail are then set from the bar itself before pressing play.
     *
     * @param bool $enabled Whether the bar is on for this run.
     * @return array
     */
    public static function start_of_run(bool $enabled): array {
        return ['enabled' => $enabled, 'state' => $enabled ? self::PAUSED : self::PLAYING];
    }

    /**
     * The state after "I take control of the behat run": the bar is on and the run pauses.
     *
     * @param array $state
     * @return array
     */
    public static function take_control(array $state): array {
        return array_merge($state, ['enabled' => true, 'state' => self::PAUSED]);
    }

    /**
     * The state after one command from the control bar or the CLI.
     *
     * Unknown commands change nothing.
     *
     * @param array $state
     * @param command $command
     * @return array
     */
    public static function apply_command(array $state, command $command): array {
        switch ($command->name) {
            case command::PLAY:
                $state['state'] = self::PLAYING;
                break;
            case command::PAUSE:
                $state['state'] = self::PAUSED;
                break;
            case command::NEXT:
                $state['state'] = self::STEP;
                break;
            case command::ABORT:
                $state['state'] = self::ABORTED;
                break;
            case command::SPEED:
                $state['speed'] = max(0, (int) $command->value);
                break;
            case command::BREAK:
                $state['break'] = trim($command->value);
                break;
            case command::PAUSEONFAIL:
                $state['pauseonfail'] = !empty($command->value) && $command->value !== 'false';
                break;
        }

        return $state;
    }

    /**
     * The state after several commands, applied in the order they were sent.
     *
     * @param array $state
     * @param command[] $commands
     * @return array
     */
    public static function apply_commands(array $state, array $commands): array {
        foreach ($commands as $command) {
            $state = self::apply_command($state, $command);
        }

        return $state;
    }
}
