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

#[\PHPUnit\Framework\Attributes\CoversClass(pipelines::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(deals::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(tasks::class)]
/**
 * Tests for pipelines, deals, tasks, the task digest and the deal steps of automations.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_leadademy\pipelines
 * @covers     \local_leadademy\deals
 * @covers     \local_leadademy\tasks
 */
final class deal_test extends \advanced_testcase {
    /** @var \stdClass The pipeline made on install. */
    private \stdClass $pipeline;
    /** @var \stdClass[] Its stages by sortorder, from 0. */
    private array $stages;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('autosync', 0, 'local_leadademy');
        $all = pipelines::all();
        $this->pipeline = reset($all);
        $this->stages = array_values(pipelines::stages((int) $this->pipeline->id));
    }

    public function test_default_pipeline_and_limit(): void {
        $this->assertCount(1, pipelines::all());
        $this->assertCount(5, $this->stages);
        $this->assertSame(pipelines::WON, $this->stages[3]->outcome);
        $this->assertSame(pipelines::LOST, $this->stages[4]->outcome);
        $this->assertFalse(pipelines::can_add());
        $this->expectException(\moodle_exception::class);
        pipelines::save((object) ['name' => 'Second', 'stages' => [['name' => 'Only']]]);
    }

    public function test_stages_edit(): void {
        global $DB;
        $contact = contacts::create(['email' => 'p@example.com']);
        deals::save((object) ['name' => 'D', 'stageid' => $this->stages[1]->id, 'contactid' => $contact->id]);
        // Leave out stages 0 and 1, rename stage 2: the stage with a deal stays.
        pipelines::save((object) ['id' => $this->pipeline->id, 'name' => 'Sales', 'stages' => [
            ['id' => $this->stages[2]->id, 'name' => 'Offer', 'probability' => 50],
            ['id' => $this->stages[3]->id, 'name' => 'Won', 'probability' => 100, 'outcome' => pipelines::WON],
            ['name' => 'New stage'],
        ]]);
        $names = $DB->get_fieldset_select('local_leadademy_stage', 'name', 'pipelineid = ?', [$this->pipeline->id]);
        $this->assertEqualsCanonicalizing(['Qualified', 'Offer', 'Won', 'New stage'], $names);
    }

    public function test_deal_lifecycle_timeline_and_enrol_on_won(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $contact = contacts::create(['email' => $user->email, 'userid' => $user->id]);
        $DB->set_field('local_leadademy_pipeline', 'enrolonwon', 1, ['id' => $this->pipeline->id]);

        $id = deals::save((object) ['name' => 'Team licence', 'stageid' => $this->stages[0]->id, 'contactid' => $contact->id,
            'value' => 1200.5, 'currency' => 'eur', 'courseids' => [$course->id]]);
        $deal = deals::get($id);
        $this->assertSame(deals::OPEN, $deal->status);
        $this->assertSame('EUR', $deal->currency);
        $this->assertEquals([$course->id], deals::courseids($id));

        deals::move($id, (int) $this->stages[2]->id);
        $this->assertFalse(is_enrolled(\context_course::instance($course->id), $user->id));
        deals::close($id, pipelines::WON);
        $deal = deals::get($id);
        $this->assertSame(pipelines::WON, $deal->status);
        $this->assertGreaterThan(0, (int) $deal->timeclosed);
        $this->assertTrue(is_enrolled(\context_course::instance($course->id), $user->id));

        $types = array_column(activity::for_contact($contact->id), 'type');
        $this->assertContains('dealcreated', $types);
        $this->assertContains('dealstage', $types);
        $this->assertContains('dealwon', $types);

        // Reopening clears the close time.
        deals::move($id, (int) $this->stages[1]->id);
        $this->assertSame(deals::OPEN, deals::get($id)->status);
        $this->assertSame(0, (int) deals::get($id)->timeclosed);

        // Winning again while enrolled adds no second enrolment.
        $DB->delete_records('user_enrolments', ['userid' => $user->id]);
        $this->getDataGenerator()->enrol_user($user->id, $course->id, null, 'self');
        deals::close($id, pipelines::WON);
        $this->assertSame(1, $DB->count_records('user_enrolments', ['userid' => $user->id]));
    }

    public function test_tasks_and_digest(): void {
        global $DB;
        // The digest goes to staff who can manage deals.
        $staff = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign($DB->get_field('role', 'id', ['shortname' => 'manager']), $staff->id);
        $contact = contacts::create(['email' => 't@example.com']);
        $today = tasks::save((object) ['title' => 'Call back', 'type' => 'call', 'contactid' => $contact->id,
            'assigneeid' => $staff->id, 'duedate' => time() - HOURSECS]);
        tasks::save((object) ['title' => 'Later', 'assigneeid' => $staff->id, 'duedate' => time() + 5 * DAYSECS]);

        $this->assertCount(1, tasks::search(['assigneeid' => $staff->id, 'show' => 'overdue']));
        $this->assertCount(2, tasks::search(['assigneeid' => $staff->id]));

        $sink = $this->redirectMessages();
        $this->assertSame(1, tasks::send_digests());
        $messages = $sink->get_messages();
        $sink->close();
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('Call back', $messages[0]->fullmessage);
        $this->assertStringNotContainsString('Later', $messages[0]->fullmessage);

        tasks::set_done($today);
        $this->assertCount(1, tasks::search(['assigneeid' => $staff->id]));
        $this->assertContains('taskdone', array_column(activity::for_contact($contact->id), 'type'));
    }

    public function test_automation_deal_steps_and_won_trigger(): void {
        $owner = $this->getDataGenerator()->create_user();
        $lead = automations::save((object) ['name' => 'Lead', 'triggertype' => 'formsubmitted']);
        automations::save_step($lead, 'createdeal', ['id' => $this->stages[0]->id, 'name' => 'Course for {firstname}',
            'value' => 300]);
        automations::save_step($lead, 'createtask', ['title' => 'Call {firstname}', 'tasktype' => 'call', 'days' => 2, 'id' => 0]);
        automations::save_step($lead, 'movedeal', ['id' => $this->stages[1]->id]);
        automations::activate($lead);
        $won = automations::save((object) ['name' => 'Won', 'triggertype' => 'dealwon', 'triggerid' => $this->pipeline->id]);
        automations::save_step($won, 'addtag', ['id' => tags::id_for('customer')]);
        automations::activate($won);

        $contact = contacts::create(['email' => 'ana@example.com', 'firstname' => 'Ana', 'ownerid' => $owner->id]);
        activity::add($contact->id, 'formsubmitted', ['form' => 'Enquiry', 'formid' => 1]);
        engine::run_due(time() + 30);

        $deals = array_values(deals::for_contact($contact->id));
        $this->assertCount(1, $deals);
        $this->assertSame('Course for Ana', $deals[0]->name);
        $this->assertEquals($this->stages[1]->id, $deals[0]->stageid);
        $this->assertEquals($owner->id, $deals[0]->ownerid);
        $task = array_values(tasks::search(['contactid' => $contact->id]))[0];
        $this->assertEquals($owner->id, $task->assigneeid);
        $this->assertGreaterThan(time() + DAYSECS, (int) $task->duedate);

        deals::close((int) $deals[0]->id, pipelines::WON);
        engine::run_due(time() + 30);
        $this->assertContains('customer', tags::for_contact($contact->id));
    }

    public function test_contact_delete_removes_deals_and_tasks(): void {
        global $DB;
        $contact = contacts::create(['email' => 'x@example.com']);
        $dealid = deals::save((object) ['name' => 'D', 'stageid' => $this->stages[0]->id, 'contactid' => $contact->id]);
        tasks::save((object) ['title' => 'T', 'contactid' => $contact->id, 'dealid' => $dealid]);
        contacts::delete($contact->id);
        $this->assertFalse($DB->record_exists('local_leadademy_deal', ['id' => $dealid]));
        $this->assertFalse($DB->record_exists('local_leadademy_task', ['contactid' => $contact->id]));
    }
}
