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

/**
 * Tests for contacts, companies, tags, lists and custom fields.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_leadademy\contacts
 * @covers     \local_leadademy\companies
 * @covers     \local_leadademy\tags
 * @covers     \local_leadademy\lists
 * @covers     \local_leadademy\fields
 * @covers     \local_leadademy\activity
 */
#[\PHPUnit\Framework\Attributes\CoversClass(contacts::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(companies::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(tags::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(lists::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(fields::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(activity::class)]
final class contacts_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('autosync', 0, 'local_leadademy');
    }

    public function test_create_normalises_email_and_rejects_duplicates(): void {
        $contact = contacts::create(['email' => '  Ana@Example.COM ', 'firstname' => 'Ana', 'status' => 'nonsense']);
        $this->assertSame('ana@example.com', $contact->email);
        $this->assertSame('lead', $contact->status);
        $this->assertSame('Ana', contacts::name($contact));
        $this->assertEquals($contact->id, contacts::get_by_email('ANA@example.com')->id);
        $this->assertSame(['created'], array_column(activity::for_contact($contact->id), 'type'));

        $this->expectException(\moodle_exception::class);
        contacts::create(['email' => 'ana@example.com']);
    }

    public function test_update_logs_changed_fields_only(): void {
        $contact = contacts::create(['email' => 'ben@example.com', 'firstname' => 'Ben']);
        contacts::update($contact->id, ['firstname' => 'Ben', 'lastname' => 'Okafor', 'status' => 'customer']);
        $entries = activity::for_contact($contact->id);
        $latest = reset($entries);
        $this->assertSame('updated', $latest->type);
        $this->assertSame('Changed: lastname, status', activity::describe($latest));

        contacts::update($contact->id, ['lastname' => 'Okafor']);
        $this->assertCount(2, activity::for_contact($contact->id));
    }

    public function test_search_filters(): void {
        $companyid = companies::id_for('Acme Training');
        $this->assertSame($companyid, companies::id_for('acme training'));
        $a = contacts::create(['email' => 'a@example.com', 'firstname' => 'Alice', 'lastname' => 'Jones',
            'companyid' => $companyid]);
        $b = contacts::create(['email' => 'b@example.com', 'firstname' => 'Bob', 'status' => 'customer']);
        tags::set_for_contact($b->id, ['VIP', 'Webinar']);
        $listid = lists::save((object) ['name' => 'Newsletter']);
        lists::subscribe($a->id, $listid);

        $this->assertEquals([$a->id], array_keys(contacts::search(['q' => 'alice jo'])[0]));
        $this->assertEquals([$b->id], array_keys(contacts::search(['status' => 'customer'])[0]));
        $this->assertEquals([$b->id], array_keys(contacts::search(['tagid' => tags::id_for('VIP')])[0]));
        $this->assertEquals([$a->id], array_keys(contacts::search(['listid' => $listid])[0]));
        [$records, $total] = contacts::search(['companyid' => $companyid]);
        $this->assertSame(1, $total);
        $this->assertSame('Acme Training', reset($records)->companyname);

        lists::unsubscribe($a->id, $listid);
        $this->assertSame([], contacts::search(['listid' => $listid])[0]);
    }

    public function test_tags_set_for_contact(): void {
        $contact = contacts::create(['email' => 'c@example.com']);
        tags::set_for_contact($contact->id, ['One', 'Two']);
        tags::set_for_contact($contact->id, ['Two', 'Three', '']);
        $this->assertSame(['Three', 'Two'], array_values(tags::for_contact($contact->id)));
        $types = array_count_values(array_column(activity::for_contact($contact->id), 'type'));
        $this->assertSame(3, $types['tagadded']);
        $this->assertSame(1, $types['tagremoved']);
    }

    public function test_unsubscribed_contacts_are_not_added_back(): void {
        $contact = contacts::create(['email' => 'd@example.com']);
        $listid = lists::save((object) ['name' => 'Offers']);
        $this->assertTrue(lists::subscribe($contact->id, $listid));
        lists::unsubscribe($contact->id, $listid);
        $this->assertFalse(lists::subscribe($contact->id, $listid));
        $this->assertSame(lists::UNSUBSCRIBED, lists::for_contact($contact->id)[$listid]->status);
        $this->assertTrue(lists::subscribe($contact->id, $listid, true));

        $all = lists::all();
        $this->assertEquals(1, $all[$listid]->subscribed);
    }

    public function test_custom_fields(): void {
        $date = fields::save((object) ['objecttype' => 'contact', 'shortname' => 'birthday', 'name' => 'Birthday',
            'datatype' => 'date']);
        $select = fields::save((object) ['objecttype' => 'contact', 'shortname' => 'level', 'name' => 'Level',
            'datatype' => 'select', 'options' => "Beginner\nAdvanced\n"]);
        $definitions = fields::definitions('contact');
        $this->assertSame('Advanced', fields::clean_value($definitions[$select], 'advanced'));
        $this->assertNull(fields::clean_value($definitions[$select], 'Expert'));
        $this->assertNull(fields::clean_value($definitions[$date], 'not a date'));
        $this->assertSame('1', fields::clean_value((object) ['datatype' => 'checkbox'], 'Yes'));

        $contact = contacts::create(['email' => 'e@example.com']);
        fields::save_values('contact', $contact->id, ['birthday' => '1767225600', 'level' => 'Advanced']);
        $this->assertSame(['birthday' => '1767225600', 'level' => 'Advanced'], fields::values('contact', $contact->id));
        fields::save_values('contact', $contact->id, ['level' => '']);
        $this->assertSame(['birthday' => '1767225600'], fields::values('contact', $contact->id));

        fields::delete($date);
        $this->assertSame([], fields::values('contact', $contact->id));
    }

    public function test_delete_removes_everything(): void {
        global $DB;
        $contact = contacts::create(['email' => 'f@example.com']);
        fields::save((object) ['objecttype' => 'contact', 'shortname' => 'city', 'name' => 'City', 'datatype' => 'text']);
        fields::save_values('contact', $contact->id, ['city' => 'Lyon']);
        tags::set_for_contact($contact->id, ['X']);
        lists::subscribe($contact->id, lists::save((object) ['name' => 'L']));
        contacts::delete($contact->id);
        foreach (['contact', 'contact_tag', 'list_member', 'activity', 'fieldvalue'] as $table) {
            $this->assertSame(0, $DB->count_records('local_leadademy_' . $table), $table);
        }
    }

    public function test_deleting_a_company_keeps_its_contacts(): void {
        $companyid = companies::save((object) ['name' => 'Globex', 'domain' => 'Globex.COM']);
        $this->assertSame('globex.com', companies::get($companyid)->domain);
        $contact = contacts::create(['email' => 'g@example.com', 'companyid' => $companyid]);
        companies::delete($companyid);
        $this->assertEquals(0, contacts::get($contact->id)->companyid);
    }
}
