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
 * One instruction from the control bar or the CLI, such as "play", or "speed" with "500".
 *
 * @package    tool_behatcontrol
 * @copyright  2026 David OC <davidherzlos@gmail.com>
 * @author     David OC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class command {
    /** @var string Run the steps one after the other. */
    public const PLAY = 'play';

    /** @var string Pause before the next step. */
    public const PAUSE = 'pause';

    /** @var string Run one step, then pause again. */
    public const NEXT = 'next';

    /** @var string Stop the run. */
    public const ABORT = 'abort';

    /** @var string Wait this many milliseconds between steps. */
    public const SPEED = 'speed';

    /** @var string Pause at steps matching this text. */
    public const BREAK = 'break';

    /** @var string Pause when a step fails. */
    public const PAUSEONFAIL = 'pauseonfail';

    /**
     * Constructor.
     *
     * @param string $name What to do, usually one of the constants above.
     * @param string $value Its setting, if it has one.
     */
    public function __construct(
        /** @var string What to do. */
        public readonly string $name,
        /** @var string Its setting, if it has one. */
        public readonly string $value = '',
    ) {
    }

    /**
     * A command from the text the control bar sends, such as "speed:500".
     *
     * Split at the first colon, so a breakpoint may itself contain colons. Only the name is trimmed.
     *
     * @param string $text
     * @return self
     */
    public static function from_string(string $text): self {
        $value = '';
        if (($position = strpos($text, ':')) !== false) {
            $value = substr($text, $position + 1);
            $text = substr($text, 0, $position);
        }

        return new self(trim($text), $value);
    }

    /**
     * Commands from a list sent by the control bar, in order, skipping anything that is not text.
     *
     * @param array $items
     * @return command[]
     */
    public static function from_list(array $items): array {
        $commands = [];
        foreach ($items as $item) {
            if (is_string($item)) {
                $commands[] = self::from_string($item);
            }
        }

        return $commands;
    }
}
