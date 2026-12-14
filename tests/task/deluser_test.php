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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_deluser_aftertime\task;

/**
 * Tests for the scheduled task deluser.
 *
 * @package    local_deluser_aftertime
 * @category   test
 * @copyright  2026 Ivan Kolp-Gula <ivan.gula.wien@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_deluser_aftertime\task\deluser
 */
final class deluser_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Activates the global rule.
     *
     * @param int $count
     * @param string $unit
     * @param string $filter
     * @return void
     */
    private function set_global_rule(int $count, string $unit, string $filter = 'email'): void {
        set_config('deluser_aftertime_on_off', 1);
        set_config('deluser_aftertime_entry_on_off', 0);
        set_config('deluser_aftertime_filter', $filter);
        set_config('deluser_aftertime_count', $count);
        set_config('deluser_aftertime_time', $unit);
    }

    /**
     * Runs the task and returns its output.
     *
     * @return string
     */
    private function run_task(): string {
        ob_start();
        (new deluser())->execute();
        return ob_get_clean();
    }

    /**
     * Checks whether a user is marked as deleted.
     *
     * @param int $userid
     * @return bool
     */
    private function is_deleted(int $userid): bool {
        global $DB;
        return (bool) $DB->get_field('user', 'deleted', ['id' => $userid]);
    }

    /**
     * Global rule deletes expired users.
     *
     * @return void
     */
    public function test_global_rule_deletes_only_expired_users(): void {
        $clock = $this->mock_clock_with_frozen();
        $this->set_global_rule(30, 'DAY');
        $generator = $this->getDataGenerator();

        $old = $generator->create_user([
            'auth' => 'email',
            'timecreated' => $clock->now()->modify('-31 days')->getTimestamp(),
        ]);
        $new = $generator->create_user([
            'auth' => 'email',
            'timecreated' => $clock->now()->modify('-29 days')->getTimestamp(),
        ]);

        $this->run_task();

        $this->assertTrue($this->is_deleted($old->id));
        $this->assertFalse($this->is_deleted($new->id));
    }
}
