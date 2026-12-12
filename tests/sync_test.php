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

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\writer;
use local_leadademy\import\csv_importer;
use local_leadademy\task\sync_users;

/**
 * Tests for Moodle user sync, the timeline events, CSV import and privacy.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_leadademy\sync
 * @covers     \local_leadademy\observer
 * @covers     \local_leadademy\task\sync_users
 * @covers     \local_leadademy\import\csv_importer
 * @covers     \local_leadademy\privacy\provider
 */
#[\PHPUnit\Framework\Attributes\CoversClass(sync::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(observer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(sync_users::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(csv_importer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(privacy\provider::class)]
final class sync_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('autosync', 1, 'local_leadademy');
    }

    public function test_new_user_gets_a_contact(): void {
        $user = $this->getDataGenerator()->create_user(['email' => 'Learner@Example.com', 'firstname' => 'Lea']);
        $contact = contacts::get_by_userid($user->id);
        $this->assertSame('learner@example.com', $contact->email);
        $this->assertSame('learner', $contact->status);
        $this->assertSame('moodle', $contact->source);
    }

    public function test_existing_lead_is_linked_not_duplicated(): void {
        set_config('autosync', 0, 'local_leadademy');
        $lead = contacts::create(['email' => 'lead@example.com', 'status' => 'lead']);
        $user = $this->getDataGenerator()->create_user(['email' => 'lead@example.com']);
        $contact = contacts::get_by_userid($user->id);
        $this->assertEquals($lead->id, $contact->id);
        $this->assertSame('lead', $contact->status);
        $this->assertContains('userlinked', array_column(activity::for_contact($lead->id), 'type'));

        // Without sync, a user with a new email gets no contact.
        $other = $this->getDataGenerator()->create_user(['email' => 'other@example.com']);
        $this->assertNull(contacts::get_by_userid($other->id));
    }

    public function test_profile_changes_are_copied(): void {
        global $CFG;
        require_once($CFG->dirroot . '/user/lib.php');
        $user = $this->getDataGenerator()->create_user(['email' => 'old@example.com']);
        $changes = (object) ['id' => $user->id, 'email' => 'new@example.com', 'lastname' => 'Changed'];
        if (method_exists(\core\user::class, 'update_user')) {
            // Moodle 5.3 and later.
            \core\user::update_user($changes, false);
        } else {
            user_update_user($changes, false);
        }
        $contact = contacts::get_by_userid($user->id);
        $this->assertSame('new@example.com', $contact->email);
        $this->assertSame('Changed', $contact->lastname);

        delete_user(\core_user::get_user($user->id));
        $contact = contacts::get($contact->id);
        $this->assertEquals(0, $contact->userid);
    }

    public function test_moodle_events_reach_the_timeline(): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'First aid', 'enablecompletion' => 1]);
        $user = $gen->create_user();
        $gen->enrol_user($user->id, $course->id);
        $contact = contacts::get_by_userid($user->id);
        $entries = activity::for_contact($contact->id);
        $this->assertSame('Enrolled in First aid', activity::describe(reset($entries)));

        $ccompletion = new \completion_completion(['course' => $course->id, 'userid' => $user->id]);
        $ccompletion->mark_complete();
        $this->assertContains('coursecompleted', array_column(activity::for_contact($contact->id), 'type'));
    }

    public function test_task_creates_contacts_for_existing_users(): void {
        set_config('autosync', 0, 'local_leadademy');
        $users = [];
        for ($i = 0; $i < 3; $i++) {
            $users[] = $this->getDataGenerator()->create_user();
        }
        set_config('autosync', 1, 'local_leadademy');
        $this->expectOutputRegex('/All users have contacts/');
        (new sync_users())->execute();
        foreach ($users as $user) {
            $this->assertNotNull(contacts::get_by_userid($user->id));
        }
        // Staff (here the admin) and the guest are left out.
        $this->assertNull(contacts::get_by_userid(get_admin()->id));
        $this->assertNull(contacts::get_by_userid(guest_user()->id));
    }

    public function test_csv_import(): void {
        set_config('autosync', 0, 'local_leadademy');
        fields::save((object) ['objecttype' => 'contact', 'shortname' => 'city', 'name' => 'City', 'datatype' => 'text']);
        $listid = lists::save((object) ['name' => 'Newsletter']);
        $existing = contacts::create(['email' => 'kept@example.com', 'firstname' => 'Kept']);
        lists::subscribe($existing->id, $listid);
        lists::unsubscribe($existing->id, $listid);

        $csv = "Email,FirstName,lastname,status,company,tags,city,ignored\n"
            . "new@example.com,New,Person,customer,Acme,VIP;Webinar,Paris,x\n"
            . "kept@example.com,Changed,,,,,,\n"
            . "not-an-email,,,,,,,\n"
            . "bad@example.com,,,royalty,,,,\n";
        $importer = new csv_importer(['listid' => $listid, 'tag' => 'Imported']);
        $result = $importer->import($csv);
        $this->assertSame(1, $result['created']);
        $this->assertSame(1, $result['skipped']);
        $this->assertSame([4, 5], array_keys($result['errors']));

        $new = contacts::get_by_email('new@example.com');
        $this->assertSame('customer', $new->status);
        $this->assertSame('Acme', companies::get($new->companyid)->name);
        $this->assertSame(['Imported', 'VIP', 'Webinar'], array_values(tags::for_contact($new->id)));
        $this->assertSame(['city' => 'Paris'], fields::values('contact', $new->id));
        $this->assertSame(lists::SUBSCRIBED, lists::for_contact($new->id)[$listid]->status);

        $result = (new csv_importer(['duplicates' => csv_importer::UPDATE, 'listid' => $listid]))
            ->import("email,firstname\nkept@example.com,Changed\n");
        $this->assertSame(1, $result['updated']);
        $this->assertSame('Changed', contacts::get($existing->id)->firstname);
        // Unsubscribed stays unsubscribed.
        $this->assertSame(lists::UNSUBSCRIBED, lists::for_contact($existing->id)[$listid]->status);
    }

    public function test_csv_without_email_column_is_refused(): void {
        $this->expectException(\moodle_exception::class);
        (new csv_importer())->import("name\nAna\n");
    }

    public function test_privacy_export_and_delete(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user(['email' => 'p@example.com']);
        $staff = $this->getDataGenerator()->create_user();
        $contact = contacts::get_by_userid($user->id);
        contacts::update($contact->id, ['ownerid' => $staff->id]);
        tags::set_for_contact($contact->id, ['VIP']);
        $lead = contacts::create(['email' => 'lead@example.com', 'ownerid' => $staff->id]);

        $context = \context_system::instance();
        foreach ([$user, $staff] as $who) {
            $contextids = array_map('intval', privacy\provider::get_contexts_for_userid($who->id)->get_contextids());
            $this->assertContains((int) $context->id, $contextids);
        }

        privacy\provider::export_user_data(new approved_contextlist($user, 'local_leadademy', [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'local_leadademy'), 'p@example.com']);
        $this->assertSame('p@example.com', $data->email);
        $this->assertSame(['VIP'], $data->tags);

        privacy\provider::delete_data_for_user(new approved_contextlist($user, 'local_leadademy', [$context->id]));
        $this->assertNull(contacts::get($contact->id, IGNORE_MISSING));

        privacy\provider::delete_data_for_user(new approved_contextlist($staff, 'local_leadademy', [$context->id]));
        $this->assertEquals(0, contacts::get($lead->id)->ownerid);
        $this->assertSame(0, $DB->count_records('local_leadademy_activity', ['userid' => $staff->id]));
    }
}
