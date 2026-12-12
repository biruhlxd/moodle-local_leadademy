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

/**
 * Tests for automations: triggers, entry rules, waits, conditions, goals, actions, emails and the active limit.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_leadademy\automations
 * @covers     \local_leadademy\automation\engine
 */
#[\PHPUnit\Framework\Attributes\CoversClass(automations::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(engine::class)]
final class automation_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('autosync', 0, 'local_leadademy');
    }

    /**
     * An active automation with steps.
     *
     * @param string $trigger
     * @param array $steps [type, config] pairs.
     * @param array $settings More automation fields.
     * @return \stdClass
     */
    private function automation(string $trigger, array $steps, array $settings = []): \stdClass {
        $id = automations::save((object) (['name' => 'Test ' . $trigger, 'triggertype' => $trigger] + $settings));
        foreach ($steps as [$type, $config]) {
            automations::save_step($id, $type, $config);
        }
        automations::activate($id);
        return automations::get($id);
    }

    /**
     * The runs of an automation.
     *
     * @param int $automationid
     * @return \stdClass[]
     */
    private function runs(int $automationid): array {
        global $DB;
        return array_values($DB->get_records('local_leadademy_automation_run', ['automationid' => $automationid], 'id'));
    }

    public function test_tag_trigger_runs_actions(): void {
        $vip = tags::id_for('vip');
        $done = tags::id_for('welcomed');
        $other = tags::id_for('other');
        $automation = $this->automation('tagadded', [
            ['addtag', ['id' => $done]],
            ['setstatus', ['value' => 'customer']],
        ], ['triggerid' => $vip]);
        $contact = contacts::create(['email' => 'a@example.com']);

        tags::add($contact->id, $other);
        $this->assertCount(0, $this->runs($automation->id));
        tags::add($contact->id, $vip);
        $this->assertCount(1, $this->runs($automation->id));

        engine::run_due(time() + 30);
        $run = $this->runs($automation->id)[0];
        $this->assertSame(engine::RUN_DONE, $run->status);
        $this->assertContains('welcomed', tags::for_contact($contact->id));
        $this->assertSame('customer', contacts::get($contact->id)->status);
    }

    public function test_entry_rules(): void {
        global $DB;
        $automation = $this->automation('manual', [['addtag', ['id' => tags::id_for('x')]]]);
        $contact = contacts::create(['email' => 'b@example.com']);
        $this->assertTrue(engine::enter($automation, $contact->id));
        $this->assertSame('entry_inside', engine::cannot_enter($automation, $contact));
        engine::run_due(time() + 30);
        $this->assertSame('entry_once', engine::cannot_enter($automation, $contact));

        $DB->update_record('local_leadademy_automation', (object) ['id' => $automation->id, 'reentry' => 1,
            'mingap' => DAYSECS]);
        $automation = automations::get($automation->id);
        $this->assertSame('entry_gap', engine::cannot_enter($automation, $contact));
        $DB->set_field('local_leadademy_automation_run', 'timecreated', time() - 2 * DAYSECS, ['automationid' => $automation->id]);
        $this->assertTrue(engine::enter($automation, $contact->id));

        automations::pause($automation->id);
        $this->assertSame('entry_notactive', engine::cannot_enter(automations::get($automation->id), $contact));
    }

    public function test_wait_then_condition(): void {
        global $DB;
        $member = tags::id_for('member');
        $automation = $this->automation('manual', [
            ['wait', ['amount' => 2, 'unit' => DAYSECS]],
            ['condition', ['cond' => 'tag:' . $member, 'not' => 0, 'value' => '']],
            ['addtag', ['id' => tags::id_for('passed')]],
        ]);
        $in = contacts::create(['email' => 'in@example.com']);
        $out = contacts::create(['email' => 'out@example.com']);
        tags::add($in->id, $member);
        engine::enter($automation, $in->id);
        engine::enter($automation, $out->id);

        engine::run_due(time() + 30);
        foreach ($this->runs($automation->id) as $run) {
            $this->assertSame(engine::RUN_ACTIVE, $run->status);
            $this->assertGreaterThan(time() + DAYSECS, (int) $run->nextrun);
        }
        // Two days later.
        $DB->execute(
            "UPDATE {local_leadademy_automation_run} SET waitstart = waitstart - ?, nextrun = ?",
            [3 * DAYSECS, time() - 1]
        );
        engine::run_due(time() + 30);
        [$runin, $runout] = $this->runs($automation->id);
        $this->assertSame(engine::RUN_DONE, $runin->status);
        $this->assertSame(engine::RUN_EXITED, $runout->status);
        $this->assertContains('passed', tags::for_contact($in->id));
        $this->assertNotContains('passed', tags::for_contact($out->id));
    }

    public function test_goal_ends_run(): void {
        $goal = tags::id_for('bought');
        $automation = $this->automation('manual', [
            ['wait', ['until' => 1, 'cond' => 'tag:' . tags::id_for('never'), 'timeout' => 30]],
            ['addtag', ['id' => tags::id_for('reminded')]],
        ], ['goal' => ['cond' => 'tag:' . $goal]]);
        $contact = contacts::create(['email' => 'g@example.com']);
        engine::enter($automation, $contact->id);
        engine::run_due(time() + 30);
        $this->assertSame(engine::RUN_ACTIVE, $this->runs($automation->id)[0]->status);

        tags::add($contact->id, $goal);
        global $DB;
        $DB->set_field('local_leadademy_automation_run', 'nextrun', time() - 1, []);
        engine::run_due(time() + 30);
        $this->assertSame(engine::RUN_GOAL, $this->runs($automation->id)[0]->status);
        $this->assertNotContains('reminded', tags::for_contact($contact->id));
    }

    public function test_enrolment_trigger_account_and_enrol(): void {
        $this->resetAfterTest();
        $first = $this->getDataGenerator()->create_course();
        $second = $this->getDataGenerator()->create_course();
        set_config('autosync', 1, 'local_leadademy');
        $automation = $this->automation('coursecompleted', [['enrol', ['id' => $second->id]]], ['triggerid' => $first->id]);
        $signup = $this->automation('formsubmitted', [['createaccount', []], ['enrol', ['id' => $first->id]]]);

        // A contact without an account gets one, then a place in the first course.
        $contact = contacts::create(['email' => 'new@example.com', 'firstname' => 'Ana', 'lastname' => 'Lee']);
        activity::add($contact->id, 'formsubmitted', ['form' => 'Join', 'formid' => 5]);
        $sink = $this->redirectEmails();
        engine::run_due(time() + 30);
        $contact = contacts::get($contact->id);
        $this->assertNotEmpty($contact->userid);
        $this->assertTrue(is_enrolled(\context_course::instance($first->id), $contact->userid));
        $this->assertSame(engine::RUN_DONE, $this->runs($signup->id)[0]->status);

        // Completing the first course enrols them in the second.
        $completion = new \completion_completion(['userid' => $contact->userid, 'course' => $first->id]);
        $completion->mark_complete();
        $sink->close();
        $this->assertCount(1, $this->runs($automation->id));
        engine::run_due(time() + 30);
        $this->assertTrue(is_enrolled(\context_course::instance($second->id), $contact->userid));
    }

    public function test_failed_action_is_recorded_and_run_goes_on(): void {
        $automation = $this->automation('manual', [
            ['enrol', ['id' => 999999]],
            ['addtag', ['id' => tags::id_for('after')]],
        ]);
        $contact = contacts::create(['email' => 'f@example.com']);
        engine::enter($automation, $contact->id);
        engine::run_due(time() + 30);
        $run = $this->runs($automation->id)[0];
        $this->assertSame(engine::RUN_DONE, $run->status);
        $this->assertSame(get_string('error_nomanualenrol', 'local_leadademy'), $run->lasterror);
        $this->assertContains('after', tags::for_contact($contact->id));
    }

    public function test_email_step_consent_and_daily_limit(): void {
        set_config('fromemail', 'news@example.com', 'local_leadademy');
        set_config('postaladdress', '1 Main Street', 'local_leadademy');
        set_config('requireconsent', 1, 'local_leadademy');
        set_config('emailcap', 1, 'local_leadademy');
        $id = automations::save((object) ['name' => 'Welcome', 'triggertype' => 'manual']);
        foreach (['First', 'Second'] as $subject) {
            $campaignid = campaigns::save_automation_email((object) ['name' => $subject, 'subject' => $subject,
                'body' => '<p>Hello {firstname}</p>']);
            automations::save_step($id, 'email', ['campaignid' => $campaignid]);
        }
        automations::activate($id);
        $automation = automations::get($id);
        $this->assertEmpty(campaigns::all());

        $yes = contacts::create(['email' => 'yes@example.com', 'firstname' => 'Yan']);
        consent::record($yes->id, consent::GRANTED, 'manual');
        $no = contacts::create(['email' => 'no@example.com']);
        engine::enter($automation, $yes->id);
        engine::enter($automation, $no->id);

        $sink = $this->redirectEmails();
        engine::run_due(time() + 30);
        $messages = $sink->get_messages();
        $sink->close();
        // Only the contact who agreed gets the first email; the second waits for the daily limit.
        $this->assertCount(1, $messages);
        $this->assertSame('First', $messages[0]->subject);
        [$runyes, $runno] = $this->runs($id);
        $this->assertSame(engine::RUN_ACTIVE, $runyes->status);
        $this->assertGreaterThan(time() + HOURSECS, (int) $runyes->nextrun);
        $this->assertSame(engine::RUN_DONE, $runno->status);
    }

    public function test_inactive_time_trigger(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user(['lastaccess' => time() - 40 * DAYSECS]);
        $recent = $this->getDataGenerator()->create_user(['lastaccess' => time() - DAYSECS]);
        sync::contact_for_user($user->id, true);
        sync::contact_for_user($recent->id, true);
        $automation = $this->automation('inactive', [['addtag', ['id' => tags::id_for('lapsed')]]], ['triggervalue' => 30]);

        $this->assertSame(1, engine::scan_time_triggers());
        $this->assertSame(0, engine::scan_time_triggers());
        $this->assertCount(1, $this->runs($automation->id));
        $this->assertEquals(
            contacts::get_by_userid($user->id)->id,
            $DB->get_field('local_leadademy_automation_run', 'contactid', ['automationid' => $automation->id])
        );
    }

    public function test_wait_until_date_and_enrol_with_start(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $start = time() + 10 * DAYSECS;
        $automation = $this->automation('manual', [
            ['enrol', ['id' => $course->id, 'timestart' => $start]],
            ['wait', ['until' => 'date', 'date' => $start]],
            ['addtag', ['id' => tags::id_for('started')]],
        ]);
        $early = contacts::create(['email' => $user->email, 'userid' => $user->id]);
        engine::enter($automation, $early->id);
        engine::run_due(time() + 30);

        // Enrolled now, with access from the start date; waiting until then.
        $ue = $DB->get_record_sql("SELECT ue.* FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
                                    WHERE e.courseid = ? AND ue.userid = ?", [$course->id, $user->id]);
        $this->assertEquals($start, $ue->timestart);
        $run = $this->runs($automation->id)[0];
        $this->assertSame(engine::RUN_ACTIVE, $run->status);
        $this->assertEquals($start, $run->nextrun);
        $this->assertNotContains('started', tags::for_contact($early->id));

        // The start date has come.
        $DB->set_field('local_leadademy_automation_run', 'nextrun', time() - 1, ['id' => $run->id]);
        $DB->set_field(
            'local_leadademy_automation_step',
            'config',
            json_encode(['until' => 'date', 'date' => time() - 60]),
            ['automationid' => $automation->id, 'type' => 'wait']
        );
        engine::run_due(time() + 30);
        $this->assertSame(engine::RUN_DONE, $this->runs($automation->id)[0]->status);
        $this->assertContains('started', tags::for_contact($early->id));

        // Someone arriving after the date does not wait.
        $late = contacts::create(['email' => 'late@example.com']);
        $wait = automations::save((object) ['name' => 'Date wait', 'triggertype' => 'manual']);
        automations::save_step($wait, 'wait', ['until' => 'date', 'date' => time() - DAYSECS]);
        automations::save_step($wait, 'addtag', ['id' => tags::id_for('late')]);
        automations::activate($wait);
        engine::enter(automations::get($wait), $late->id);
        engine::run_due(time() + 30);
        $this->assertContains('late', tags::for_contact($late->id));
    }

    public function test_date_time_trigger(): void {
        fields::save((object) ['objecttype' => fields::CONTACT, 'shortname' => 'renewal', 'name' => 'Renewal',
            'datatype' => 'date']);
        fields::save((object) ['objecttype' => fields::CONTACT, 'shortname' => 'city', 'name' => 'City', 'datatype' => 'text']);
        $renewal = array_values(array_filter(fields::definitions(fields::CONTACT), fn($f) => $f->shortname === 'renewal'))[0];
        $due = contacts::create(['email' => 'due@example.com']);
        $later = contacts::create(['email' => 'later@example.com']);
        $old = contacts::create(['email' => 'old@example.com']);
        // Renewal in 7 days for $due, in 20 days for $later, years ago for $old; text in another field.
        fields::save_values(fields::CONTACT, $due->id, ['renewal' => (string) (time() + 7 * DAYSECS - HOURSECS), 'city' => 'Oslo']);
        fields::save_values(fields::CONTACT, $later->id, ['renewal' => (string) (time() + 20 * DAYSECS), 'city' => 'Rome']);
        fields::save_values(fields::CONTACT, $old->id, ['renewal' => (string) (time() - 3 * 365 * DAYSECS)]);
        // Seven days before the renewal date.
        $automation = $this->automation(
            'date',
            [['addtag', ['id' => tags::id_for('renewsoon')]]],
            ['triggerid' => $renewal->id, 'triggervalue' => -7]
        );

        $this->assertSame(1, engine::scan_time_triggers());
        $this->assertEquals($due->id, $this->runs($automation->id)[0]->contactid);
    }

    public function test_active_limit(): void {
        for ($i = 0; $i < automations::MAX_ACTIVE; $i++) {
            $this->automation('manual', []);
        }
        $id = automations::save((object) ['name' => 'One too many', 'triggertype' => 'manual']);
        $this->expectException(\moodle_exception::class);
        automations::activate($id);
    }

    public function test_delete_step_moves_contacts_on(): void {
        $automation = $this->automation('manual', [
            ['wait', ['amount' => 5, 'unit' => DAYSECS]],
            ['addtag', ['id' => tags::id_for('next')]],
        ]);
        $contact = contacts::create(['email' => 'd@example.com']);
        engine::enter($automation, $contact->id);
        engine::run_due(time() + 30);
        $wait = automations::first_step($automation->id);
        automations::delete_step($wait->id);
        engine::run_due(time() + 30);
        $this->assertSame(engine::RUN_DONE, $this->runs($automation->id)[0]->status);
        $this->assertContains('next', tags::for_contact($contact->id));
    }
}
