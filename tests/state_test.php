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

use PHPUnit\Framework\Attributes\CoversClass;
use tool_behatcontrol\local\control\rules;
use tool_behatcontrol\local\storage\file_state_store;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/memory_state_store.php');

/**
 * Tests for the run state: what is read, written and changed, whatever store holds it.
 *
 * Attributes are for PHPUnit 11 and the matching annotations are for PHPUnit 9.6, used by Moodle 4.5.
 *
 * @package    tool_behatcontrol
 * @category   test
 * @copyright  2026 David OC <davidherzlos@gmail.com>
 * @author     David OC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_behatcontrol\state
 */
#[CoversClass(state::class)]
final class state_test extends \advanced_testcase {
    /** @var memory_state_store Where the state under test is kept. */
    private memory_state_store $store;

    /** @var state The state under test. */
    private state $state;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->store = new memory_state_store();
        $this->state = new state($this->store);
    }

    /**
     * Nothing saved yet gives the defaults, with the bar off.
     */
    public function test_read_nothing_saved(): void {
        $this->assertSame(state::DEFAULTS, $this->state->read());
        $this->assertFalse($this->state->enabled());
    }

    /**
     * Missing fields are filled in from the defaults.
     */
    public function test_read_fills_in_defaults(): void {
        $this->store->values = ['enabled' => true, 'state' => rules::PAUSED];

        $this->assertSame(array_merge(state::DEFAULTS, ['enabled' => true, 'state' => rules::PAUSED]), $this->state->read());
        $this->assertTrue($this->state->enabled());
    }

    /**
     * Writing keeps only known fields, fills in the rest, stamps the time and saves exactly what it returns.
     */
    public function test_write(): void {
        $before = time();
        $written = $this->state->write(['state' => rules::PAUSED, 'speed' => 500, 'unknown' => 'x']);

        $this->assertSame(array_keys(state::DEFAULTS), array_keys($written));
        $this->assertSame(rules::PAUSED, $written['state']);
        $this->assertSame(500, $written['speed']);
        $this->assertGreaterThanOrEqual($before, $written['updated']);
        $this->assertLessThanOrEqual(time(), $written['updated']);
        $this->assertSame($written, $this->store->values);
        $this->assertSame($written, $this->state->read());
    }

    /**
     * Writing replaces everything: fields not given go back to their defaults.
     */
    public function test_write_replaces(): void {
        $this->state->write(['speed' => 250, 'break' => 'I press']);

        $written = $this->state->write(['speed' => 1]);

        $this->assertSame(1, $written['speed']);
        $this->assertSame('', $written['break']);
    }

    /**
     * Updating merges the changes into what was saved.
     */
    public function test_update_merges(): void {
        $this->state->write(['speed' => 250, 'break' => 'I press']);

        $updated = $this->state->update(['speed' => 1000]);

        $this->assertSame(1000, $updated['speed']);
        $this->assertSame('I press', $updated['break']);
        $this->assertSame($updated, $this->store->values);
    }

    /**
     * A change gives the rule the full current state and saves what the rule returns.
     */
    public function test_change(): void {
        $this->state->write(['speed' => 250]);
        $seen = null;

        $changed = $this->state->change(function (array $current) use (&$seen): array {
            $seen = $current;
            return array_merge($current, ['speed' => 500]);
        });

        $this->assertSame(array_keys(state::DEFAULTS), array_keys($seen));
        $this->assertSame(250, $seen['speed']);
        $this->assertSame(500, $changed['speed']);
        $this->assertSame($changed, $this->store->values);
    }

    /**
     * The usual state is kept in the JSON file for this Behat run.
     */
    public function test_from_default_store(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->behat_dataroot_parent = make_request_directory();
        unset($CFG->behatrunprocess);

        $this->assertSame(file_state_store::default_path(), state::filepath());

        state::from_default_store()->write(['speed' => 300]);

        $this->assertSame(300, (new file_state_store(state::filepath()))->load()['speed']);
    }
}
