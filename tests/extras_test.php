<?php
// This file is part of Moodle - https://moodle.org/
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

namespace local_leadademy;

use local_leadademy\automation\engine;
use local_leadademy\external\move_deal;
use local_leadademy\external\move_step;

/**
 * Tests for step reordering, drag and drop services, deal fields, the first-login and grade triggers and profile steps.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_leadademy\automations
 * @covers     \local_leadademy\external\move_deal
 * @covers     \local_leadademy\external\move_step
 * @covers     \local_leadademy\observer
 */
#[\PHPUnit\Framework\Attributes\CoversClass(automations::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(move_deal::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(move_step::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(observer::class)]
final class extras_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('autosync', 1, 'local_leadademy');
    }

    /**
     * Log in as a new user with the manager role on the site.
     */
    private function set_manager(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign($DB->get_field('role', 'id', ['shortname' => 'manager']), $user->id);
        $this->setUser($user);
    }

    public function test_move_step_to_and_service(): void {
        $this->set_manager();
        $id = automations::save((object) ['name' => 'Order', 'triggertype' => 'manual']);
        $a = automations::save_step($id, 'addtag', ['id' => 1]);
        $b = automations::save_step($id, 'addtag', ['id' => 2]);
        $c = automations::save_step($id, 'addtag', ['id' => 3]);
        automations::move_step_to($c, 0);
        $this->assertSame([$c, $a, $b], array_map('intval', array_keys(automations::steps($id))));
        move_step::execute($c, 5);
        $this->assertSame([$a, $b, $c], array_map('intval', array_keys(automations::steps($id))));
        automations::move_step($b, -1);
        $this->assertSame([$b, $a, $c], array_map('intval', array_keys(automations::steps($id))));
    }

    public function test_move_deal_service_checks_capability(): void {
        $stages = array_values(pipelines::stages((int) array_key_first(pipelines::all())));
        $dealid = deals::save((object) ['name' => 'D', 'stageid' => $stages[0]->id]);
        $this->set_manager();
        $this->assertSame(['status' => 'won'], move_deal::execute($dealid, (int) $stages[3]->id));

        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\required_capability_exception::class);
        move_deal::execute($dealid, (int) $stages[0]->id);
    }

    public function test_deal_custom_fields(): void {
        global $DB;
        $fieldid = fields::save((object) ['objecttype' => fields::DEAL, 'shortname' => 'seats', 'name' => 'Seats',
            'datatype' => 'number']);
        $this->assertSame(fields::DEAL, $DB->get_field('local_leadademy_field', 'objecttype', ['id' => $fieldid]));
        $stages = array_values(pipelines::stages((int) array_key_first(pipelines::all())));
        $dealid = deals::save((object) ['name' => 'D', 'stageid' => $stages[0]->id]);
        fields::save_values(fields::DEAL, $dealid, ['seats' => '20']);
        $this->assertEquals(20, fields::values(fields::DEAL, $dealid)['seats']);
        deals::delete($dealid);
        $this->assertFalse($DB->record_exists('local_leadademy_fieldvalue', ['fieldid' => $fieldid]));
    }

    public function test_first_login_trigger(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $id = automations::save((object) ['name' => 'First login', 'triggertype' => 'firstlogin']);
        automations::save_step($id, 'addtag', ['id' => tags::id_for('started')]);
        automations::activate($id);

        // As after Moodle's update of login times on a first login.
        $DB->set_field('user', 'lastlogin', 0, ['id' => $user->id]);
        \core\event\user_loggedin::create(['userid' => $user->id, 'objectid' => $user->id,
            'other' => ['username' => $user->username]])->trigger();
        // A later login does not count.
        $DB->set_field('user', 'lastlogin', time() - DAYSECS, ['id' => $user->id]);
        \core\event\user_loggedin::create(['userid' => $user->id, 'objectid' => $user->id,
            'other' => ['username' => $user->username]])->trigger();

        $contact = contacts::get_by_userid($user->id);
        $this->assertCount(1, array_filter(activity::for_contact($contact->id), fn($e) => $e->type === 'firstlogin'));
        engine::run_due(time() + 30);
        $this->assertContains('started', tags::for_contact($contact->id));
    }

    public function test_grade_trigger_records_course_total(): void {
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id, 'grade' => 50]);
        $item = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => $assign->id,
            'courseid' => $course->id]);
        $item->update_final_grade($user->id, 40, 'test');

        $contact = contacts::get_by_userid($user->id);
        $graded = array_filter(activity::for_contact($contact->id), fn($e) => $e->type === 'graded');
        $this->assertNotEmpty($graded);
        $this->assertStringContainsString('80%', activity::describe(reset($graded)));
    }

    public function test_set_profile_field_step(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user(['city' => 'Old town']);
        $contact = contacts::get_by_userid($user->id);
        $id = automations::save((object) ['name' => 'Profile', 'triggertype' => 'manual']);
        automations::save_step($id, 'setprofile', ['field' => 'city', 'value' => 'New town']);
        automations::save_step($id, 'setprofile', ['field' => 'password', 'value' => 'x']);
        automations::activate($id);
        engine::enter(automations::get($id), (int) $contact->id);
        engine::run_due(time() + 30);
        $this->assertSame('New town', $DB->get_field('user', 'city', ['id' => $user->id]));
        // Only the listed fields can be set.
        $run = $DB->get_record('local_leadademy_automation_run', ['automationid' => $id]);
        $this->assertSame(get_string('error_missing', 'local_leadademy'), $run->lasterror);
    }
}
