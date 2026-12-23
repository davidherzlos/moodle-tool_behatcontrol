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

use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(file_state_store::class)]
/**
 * Tests for the JSON file that the Behat run and the CLI share.
 *
 * Attributes are for PHPUnit 11 and the matching annotations are for PHPUnit 9.6, used by Moodle 4.5.
 *
 * @package    tool_behatcontrol
 * @category   test
 * @copyright  2026 David OC <davidherzlos@gmail.com>
 * @author     David OC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_behatcontrol\local\storage\file_state_store
 */
final class file_state_store_test extends \advanced_testcase {
    /** @var string Path of the file under test, in a folder of its own. */
    private string $path;

    /** @var file_state_store The store under test. */
    private file_state_store $store;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->path = make_request_directory() . '/state.json';
        $this->store = new file_state_store($this->path);
    }

    /**
     * The file is in the Behat dataroot parent, and parallel runs do not share it.
     */
    public function test_default_path(): void {
        global $CFG;
        $this->resetAfterTest();

        $CFG->behat_dataroot_parent = '/some/parent';
        unset($CFG->behatrunprocess);
        $this->assertSame('/some/parent/behatcontrol.json', file_state_store::default_path());

        $CFG->behatrunprocess = 2;
        $this->assertSame('/some/parent/behatcontrol2.json', file_state_store::default_path());
    }

    /**
     * Without a Behat dataroot parent, the other data folders are used.
     */
    public function test_default_path_fallbacks(): void {
        global $CFG;
        $this->resetAfterTest();
        unset($CFG->behat_dataroot_parent, $CFG->behatrunprocess);

        $CFG->behat_dataroot = '/some/folder/behatrun';
        $this->assertSame('/some/folder/behatcontrol.json', file_state_store::default_path());

        unset($CFG->behat_dataroot);
        $this->assertSame($CFG->dataroot . '/behatcontrol.json', file_state_store::default_path());
    }

    /**
     * A missing file loads as nothing saved.
     */
    public function test_load_missing_file(): void {
        $this->assertSame([], $this->store->load());
    }

    /**
     * A file that does not hold a JSON object loads as nothing saved.
     */
    public function test_load_unusable_file(): void {
        foreach (['not json', '5', '"text"', ''] as $content) {
            file_put_contents($this->path, $content);
            $this->assertSame([], $this->store->load(), $content);
        }
    }

    /**
     * What is saved loads back the same.
     */
    public function test_save_and_load(): void {
        $values = ['state' => 'paused', 'speed' => 500, 'pauseonfail' => true, 'break' => 'I press "Save"'];
        $this->store->save($values);

        $this->assertSame($values, $this->store->load());
    }

    /**
     * Saving replaces the whole file.
     */
    public function test_save_replaces(): void {
        $this->store->save(['speed' => 500, 'break' => 'x']);
        $this->store->save(['speed' => 1]);

        $this->assertSame(['speed' => 1], $this->store->load());
    }

    /**
     * Saving leaves no temporary file behind, and the file can be written by other users.
     */
    public function test_save_leaves_one_shared_file(): void {
        $this->store->save(['speed' => 1]);

        $this->assertSame([$this->path], glob(dirname($this->path) . '/*'));
        $this->assertSame(0666, fileperms($this->path) & 0777);
    }
}
