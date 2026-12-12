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

use local_leadademy\automation\action;
use local_leadademy\automation\engine;
use local_leadademy\campaign\mailer;
use local_leadademy\campaign\transport;
use stdClass;

#[\PHPUnit\Framework\Attributes\CoversClass(automations::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(engine::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(segments::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(mailer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(access::class)]
/**
 * Tests for what other plugins can add: branch steps, contact conditions, timeline entries and email transports.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_leadademy\automations
 * @covers     \local_leadademy\automation\engine
 * @covers     \local_leadademy\segments
 * @covers     \local_leadademy\campaign\mailer
 * @covers     \local_leadademy\access
 */
final class hooks_test extends \advanced_testcase {
    /** @var stdClass[] Messages sent through the test transport. */
    public static array $sent = [];

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('autosync', 0, 'local_leadademy');
        self::$sent = [];
        access::reset();
    }

    /**
     * Add a branch step that splits on a tag, and a condition "email contains".
     */
    private function add_hooks(): void {
        $this->redirectHook(hook\automation_types::class, function (hook\automation_types $hook): void {
            $hook->add_action(new class extends action {
                /**
                 * Part of the test double.
                 */
                public function get_type(): string {
                    return 'local_test:split';
                }
                /**
                 * Part of the test double.
                 */
                public function get_name(): string {
                    return 'Split';
                }
                /**
                 * Part of the test double.
                 *
                 * @param stdClass $contact
                 * @param array $config
                 */
                public function execute(stdClass $contact, array $config): void {
                }
                /**
                 * Part of the test double.
                 */
                public function get_branches(): array {
                    return ['yes' => 'Yes', 'no' => 'No'];
                }
                /**
                 * Part of the test double.
                 *
                 * @param stdClass $contact
                 * @param array $config
                 * @return string
                 */
                public function choose_branch(stdClass $contact, array $config): string {
                    return in_array('vip', tags::for_contact((int) $contact->id), true) ? 'yes' : 'no';
                }
            });
        });
        $this->redirectHook(hook\contact_conditions::class, function (hook\contact_conditions $hook): void {
            $hook->add_condition('local_test_email', 'Email contains', 'Test', function (string $value, string $prefix): array {
                global $DB;
                return [$DB->sql_like('c.email', ':' . $prefix . 'e'), [$prefix . 'e' => '%' . $DB->sql_like_escape($value) . '%']];
            });
            $domain = function (string $value, string $prefix, string $id): array {
                global $DB;
                return [$DB->sql_like('c.email', ':' . $prefix . 'd'), [$prefix . 'd' => '%@' . $id]];
            };
            $options = ['example.com' => 'Example', 'school.example' => 'School'];
            $hook->add_condition('local_test_domain', 'Email at {$a}', 'Test', $domain, $options);
        });
    }

    public function test_branches(): void {
        $this->add_hooks();
        $id = automations::save((object) ['name' => 'Split', 'triggertype' => 'manual']);
        $split = automations::save_step($id, 'local_test:split', []);
        $after = automations::save_step($id, 'addtag', ['id' => tags::id_for('after')]);
        $yes = automations::save_step($id, 'addtag', ['id' => tags::id_for('gotyes')], 0, $split, 'yes');
        $no = automations::save_step($id, 'addtag', ['id' => tags::id_for('gotno')], 0, $split, 'no');
        $no2 = automations::save_step($id, 'addtag', ['id' => tags::id_for('gotno2')], 0, $split, 'no');

        $steps = automations::steps($id);
        $this->assertSame([$split, $yes, $no, $no2, $after], array_map('intval', array_keys($steps)));
        $this->assertSame([0, 1, 1, 1, 0], array_map(fn($s) => (int) $s->depth, array_values($steps)));
        $this->assertSame($after, (int) automations::next_step($steps[$no2])->id);
        automations::move_step($no2, -1);
        $this->assertSame([$no2, $no], array_map('intval', array_keys(automations::siblings($id, $split, 'no'))));

        try {
            automations::save_step($id, 'addtag', [], 0, $after, 'yes');
            $this->fail('A step without branches takes no steps');
        } catch (\invalid_parameter_exception $e) {
            $this->assertStringContainsString('branch', $e->getMessage());
        }

        automations::activate($id);
        $automation = automations::get($id);
        $vip = contacts::create(['email' => 'vip@example.com']);
        tags::add($vip->id, tags::id_for('vip'));
        $plain = contacts::create(['email' => 'plain@example.com']);
        [, $lines] = engine::dry_run($automation, $vip);
        $this->assertCount(3, $lines);
        $this->assertSame(get_string('dry_branch', 'local_leadademy', 'Yes'), $lines[0][1]);
        engine::enter($automation, $vip->id);
        engine::enter($automation, $plain->id);
        engine::run_due(time() + 30);
        $this->assertEqualsCanonicalizing(['vip', 'gotyes', 'after'], tags::for_contact($vip->id));
        $this->assertEqualsCanonicalizing(['gotno', 'gotno2', 'after'], tags::for_contact($plain->id));

        // Deleting the branch step deletes the steps in its branches.
        automations::delete_step($split);
        $this->assertSame([$after], array_map('intval', array_keys(automations::steps($id))));
    }

    public function test_extra_condition(): void {
        $this->add_hooks();
        contacts::create(['email' => 'anna@school.example']);
        contacts::create(['email' => 'ben@example.com']);
        $this->assertArrayHasKey('local_test_email:', segments::condition_menu()['Test']);
        $segment = segments::get(segments::save((object) ['name' => 'School', 'matchtype' => 'all',
            'conditions' => [['type' => 'local_test_email', 'id' => '', 'not' => 0, 'value' => 'school']]]));
        $this->assertSame(1, segments::count($segment));
        $this->assertSame('Email contains (x)', automations::describe_condition(['cond' => 'local_test_email:', 'value' => 'x']));

        // A condition with options: one menu entry per option, and the chosen id reaches the SQL.
        $this->assertSame('Email at School', segments::condition_menu()['Test']['local_test_domain:school.example']);
        $this->assertArrayNotHasKey('local_test_domain:', segments::condition_menu()['Test']);
        $segment = segments::get(segments::save((object) ['name' => 'Example', 'matchtype' => 'all',
            'conditions' => [['type' => 'local_test_domain', 'id' => 'example.com', 'not' => 0, 'value' => '']]]));
        $this->assertSame(1, segments::count($segment));
        [$sql] = segments::sql($segment, 'outer');
        $this->assertStringContainsString(':outersg' . $segment->id . 'c0d', $sql);
    }

    public function test_component_timeline_entry(): void {
        // An entry "component:name" uses the string activity_<name> of that component.
        $entry = (object) ['type' => 'local_leadademy:created', 'data' => null];
        $this->assertSame(get_string('activity_created', 'local_leadademy'), activity::describe($entry));
        $entry->type = 'local_leadademy:nosuchstring';
        $this->assertSame('local_leadademy:nosuchstring', activity::describe($entry));
    }

    public function test_extra_transport(): void {
        $this->redirectHook(hook\transports::class, function (hook\transports $hook): void {
            $hook->add_transport(new class extends transport {
                /**
                 * Part of the test double.
                 */
                public function get_type(): string {
                    return 'local_test:api';
                }
                /**
                 * Part of the test double.
                 */
                public function get_name(): string {
                    return 'Test API';
                }
                /**
                 * Part of the test double.
                 */
                public function is_ready(): bool {
                    return (bool) get_config('local_leadademy', 'testready');
                }
                /**
                 * Part of the test double.
                 *
                 * @param stdClass $message
                 * @return string
                 */
                public function send(stdClass $message): string {
                    hooks_test::$sent[] = $message;
                    return '';
                }
            });
        });
        set_config('fromemail', 'news@example.com', 'local_leadademy');
        set_config('postaladdress', '1 Main Street', 'local_leadademy');
        set_config('transport', 'local_test:api', 'local_leadademy');
        $this->assertSame('setuptransport', mailer::missing_setting());
        set_config('testready', 1, 'local_leadademy');
        $this->assertSame('', mailer::missing_setting());

        $sink = $this->redirectEmails();
        $this->assertSame('', mailer::send('to@example.com', 'To', 'Hi', '<p>Hi</p>', 'Hi', 'https://example.com/u'));
        $this->assertCount(0, $sink->get_messages());
        $this->assertCount(1, self::$sent);
        $this->assertSame('to@example.com', self::$sent[0]->toemail);
        $this->assertSame('<https://example.com/u>', self::$sent[0]->headers['List-Unsubscribe']);

        // A transport whose plugin is gone stops sending instead of falling back.
        set_config('transport', 'local_gone:api', 'local_leadademy');
        $this->assertSame('setuptransport', mailer::missing_setting());
    }

    public function test_record_access(): void {
        $me = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $this->setUser($me);
        $mine = contacts::create(['email' => 'mine@example.com', 'ownerid' => $me->id]);
        $theirs = contacts::create(['email' => 'theirs@example.com', 'ownerid' => $other->id]);
        $shared = contacts::create(['email' => 'shared@example.com', 'ownerid' => 0]);
        $pipelines = pipelines::all();
        $stage = array_values(pipelines::stages((int) reset($pipelines)->id))[0];
        foreach ([$mine, $theirs] as $contact) {
            deals::save((object) ['name' => $contact->email, 'stageid' => $stage->id, 'contactid' => $contact->id,
                'ownerid' => $contact->ownerid]);
        }
        companies::save((object) ['name' => 'Ours', 'ownerid' => $me->id]);
        companies::save((object) ['name' => 'Theirs', 'ownerid' => $other->id]);
        tasks::save((object) ['title' => 'Call them', 'contactid' => $theirs->id, 'assigneeid' => $other->id]);
        tasks::save((object) ['title' => 'Mine about them', 'contactid' => $theirs->id, 'assigneeid' => $me->id]);

        // Without a limit everything shows.
        access::reset();
        $this->assertNull(access::owners());
        $this->assertSame(3, contacts::search([])[1]);

        $this->redirectHook(hook\record_access::class, function (hook\record_access $hook) use ($me): void {
            if ($hook->userid == $me->id) {
                $hook->set_owners([$me->id]);
            }
        });
        access::reset();
        $this->assertSame([(int) $me->id], access::owners());
        $this->assertNull(access::owners((int) $other->id));
        [$records, $total] = contacts::search([]);
        $this->assertSame(2, $total);
        $this->assertEqualsCanonicalizing([$mine->id, $shared->id], array_keys($records));
        $this->assertTrue(access::can_see($mine));
        $this->assertTrue(access::can_see($shared));
        $this->assertFalse(access::can_see($theirs));
        $this->assertFalse(access::can_see(null));
        $this->assertCount(1, deals::for_pipeline((int) $stage->pipelineid));
        $this->assertCount(0, deals::for_contact((int) $theirs->id));
        $this->assertCount(1, deals::for_contact((int) $theirs->id, true));
        $this->assertSame(['Ours'], array_column(companies::all(), 'name'));
        $this->assertCount(2, companies::menu());
        $this->assertSame(['Mine about them'], array_column(tasks::search(['show' => 'all']), 'title'));

        $this->expectException(\moodle_exception::class);
        access::require($theirs);
    }
}
