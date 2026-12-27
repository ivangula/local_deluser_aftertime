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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the scheduled task deluser.
 *
 * @package    local_deluser_aftertime
 * @category   test
 * @copyright  2026 Ivan Kolp-Gula <ivan.gula.wien@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(deluser::class)]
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
     * Asserts that a user record was not changed by the task.
     *
     * @param \stdClass $before User record before running the task.
     * @return void
     */
    private function assert_user_untouched(\stdClass $before): void {
        global $DB;
        $after = $DB->get_record('user', ['id' => $before->id], '*', MUST_EXIST);
        foreach (['deleted', 'firstname', 'lastname', 'email', 'password'] as $field) {
            $this->assertSame($before->$field, $after->$field, "Field '{$field}' was changed.");
        }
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

    /**
     * Filter values and which auth types are expected to be deleted.
     *
     * @return array
     */
    public static function filter_provider(): array {
        return [
            'email only'  => ['email', ['email' => true, 'manual' => false]],
            'manual only' => ['manual', ['email' => false, 'manual' => true]],
            'all'         => ['email_manual', ['email' => true, 'manual' => true]],
        ];
    }

    /**
     * Global rule deletes only users matching the filter.
     *
     * @param string $filter
     * @param array $expected
     */
     #[DataProvider('filter_provider')]
    public function test_global_rule_respects_filter(string $filter, array $expected): void {
        $clock = $this->mock_clock_with_frozen();
        $this->set_global_rule(30, 'DAY', $filter);
        $generator = $this->getDataGenerator();

        $email = $generator->create_user([
            'auth' => 'email',
            'timecreated' => $clock->now()->modify('-31 days')->getTimestamp(),
        ]);

        $manual = $generator->create_user([
            'auth' => 'manual',
            'timecreated' => $clock->now()->modify('-31 days')->getTimestamp(),
        ]);

        $this->run_task();

        $this->assertSame($expected['email'], $this->is_deleted($email->id));
        $this->assertSame($expected['manual'], $this->is_deleted($manual->id));
    }

    /**
     * Global rule deletes users only when switched on.
     *
     * @return void
     */
    public function test_global_rule_switch_controls_task(): void {
        $clock = $this->mock_clock_with_frozen();
        $this->set_global_rule(30, 'DAY', 'email_manual');
        set_config('deluser_aftertime_on_off', 0);
        $generator = $this->getDataGenerator();

        $oldemail = $generator->create_user([
            'auth' => 'email',
            'timecreated' => $clock->now()->modify('-31 days')->getTimestamp(),
        ]);

        $oldmanual = $generator->create_user([
            'auth' => 'manual',
            'timecreated' => $clock->now()->modify('-31 days')->getTimestamp(),
        ]);

        $this->run_task();

        $this->assertFalse($this->is_deleted($oldmanual->id));
        $this->assertFalse($this->is_deleted($oldemail->id));

        set_config('deluser_aftertime_on_off', 1);

        $this->run_task();

        $this->assertTrue($this->is_deleted($oldmanual->id));
        $this->assertTrue($this->is_deleted($oldemail->id));
    }

    /**
     * The admin user is never deleted, even if he matches the rule.
     *
     * @return void
     */
    public function test_global_rule_ignores_admin_users(): void {
        global $CFG;
        $clock = $this->mock_clock_with_frozen();
        $this->set_global_rule(30, 'DAY', 'email_manual');
        $generator = $this->getDataGenerator();

        $oldadmins = $CFG->siteadmins;
        $newadmin = $generator->create_user([
            'auth' => 'manual',
            'timecreated' => $clock->now()->modify('-31 days')->getTimestamp(),
        ]);
        $olduser = $generator->create_user([
            'auth' => 'manual',
            'timecreated' => $clock->now()->modify('-31 days')->getTimestamp(),
        ]);

        set_config('siteadmins', $oldadmins . ',' . $newadmin->id);

        $this->run_task();

        $this->assert_user_untouched($newadmin);
        $this->assertTrue($this->is_deleted($olduser->id));

        set_config('siteadmins', $oldadmins);

        $this->run_task();

        $this->assertTrue($this->is_deleted($newadmin->id));
    }

    /**
     * The guest user is never deleted, even if he matches the rule.
     *
     * @return void
     */
    public function test_guest_user_is_never_deleted(): void {
        $this->set_global_rule(30, 'DAY', 'manual');
        $guest = guest_user();

        $other = $this->getDataGenerator()->create_user([
            'auth' => 'manual',
            'timecreated' => $guest->timecreated,
        ]);

        $this->run_task();

        $this->assert_user_untouched($guest);
        $this->assertTrue($this->is_deleted($other->id));
    }

    /**
     * The guest user is detected by $CFG->siteguest, not by a fixed id.
     *
     * @return void
     */
    public function test_guest_user_with_other_id_is_never_deleted(): void {
        $clock = $this->mock_clock_with_frozen();
        $this->set_global_rule(30, 'DAY', 'manual');

        $guest = $this->getDataGenerator()->create_user([
            'auth' => 'manual',
            'timecreated' => $clock->now()->modify('-31 days')->getTimestamp(),
        ]);
        set_config('siteguest', $guest->id);

        $this->run_task();

        $this->assertTrue(isguestuser($guest));
        $this->assert_user_untouched($guest);
    }

    /**
     * Deleted users stay untouched.
     *
     * @return void
     */
    public function test_deleted_users_are_ignored_by_task(): void {
        $clock = $this->mock_clock_with_frozen();
        $this->set_global_rule(30, 'DAY', 'email_manual');
        $generator = $this->getDataGenerator();

        $olddeleteduser = $generator->create_user([
            'auth' => 'manual',
            'timecreated' => $clock->now()->modify('-31 days')->getTimestamp(),
            'deleted' => 1,
        ]);
        $olduser = $generator->create_user([
            'auth' => 'manual',
            'timecreated' => $clock->now()->modify('-31 days')->getTimestamp(),
        ]);

        $this->run_task();

        $this->assertTrue($this->is_deleted($olduser->id));
        $this->assert_user_untouched($olddeleteduser);
    }
}
