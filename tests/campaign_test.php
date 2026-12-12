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

use local_leadademy\campaign\extension;
use local_leadademy\campaign\mailer;
use local_leadademy\campaign\renderer;
use local_leadademy\import\csv_importer;

/**
 * Tests for campaigns: audience, sending, rendering, tracking and results; and staff left out of user sync.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_leadademy\campaigns
 * @covers     \local_leadademy\campaign\mailer
 * @covers     \local_leadademy\campaign\renderer
 * @covers     \local_leadademy\templates
 * @covers     \local_leadademy\sync
 */
#[\PHPUnit\Framework\Attributes\CoversClass(campaigns::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(mailer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(renderer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(templates::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(sync::class)]
final class campaign_test extends \advanced_testcase {
    /** @var int */
    private int $listid;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('autosync', 0, 'local_leadademy');
        set_config('fromemail', 'news@example.com', 'local_leadademy');
        set_config('fromname', 'Example Academy', 'local_leadademy');
        set_config('postaladdress', "1 Main Street\nSpringfield", 'local_leadademy');
        set_config('requireconsent', 1, 'local_leadademy');
        set_config('tracking', 1, 'local_leadademy');
        $this->listid = lists::save((object) ['name' => 'News']);
    }

    /**
     * A subscribed contact.
     *
     * @param string $email
     * @param bool $consent
     * @param array $fields
     * @return \stdClass
     */
    private function subscriber(string $email, bool $consent = true, array $fields = []): \stdClass {
        $contact = contacts::create(['email' => $email] + $fields);
        lists::subscribe($contact->id, $this->listid);
        if ($consent) {
            consent::record($contact->id, consent::GRANTED, 'manual');
        }
        return $contact;
    }

    /**
     * A draft campaign to the list.
     *
     * @return \stdClass
     */
    private function campaign(): \stdClass {
        return campaigns::get(campaigns::save((object) [
            'name' => 'November news',
            'subject' => 'Hello {firstname}',
            'body' => '<p>Hi {firstname} from {company}. <a href="https://example.org/course?id=5&amp;x=1">See the course</a></p>',
            'listids' => [$this->listid],
        ]));
    }

    public function test_audience(): void {
        $ok = $this->subscriber('ok@example.com');
        $this->subscriber('noconsent@example.com', false);
        $archived = $this->subscriber('archived@example.com');
        contacts::update($archived->id, ['status' => 'archived']);
        $withdrawn = $this->subscriber('withdrawn@example.com');
        consent::record($withdrawn->id, consent::WITHDRAWN, 'prefs');
        $left = $this->subscriber('left@example.com');
        lists::unsubscribe($left->id, $this->listid);

        $campaign = $this->campaign();
        $this->assertSame(1, campaigns::audience_count($campaign));

        // Without the consent rule, people with no consent get it too, but never those who withdrew.
        set_config('requireconsent', 0, 'local_leadademy');
        $this->assertSame(2, campaigns::audience_count($campaign));

        // A segment narrows the list.
        $segmentid = segments::save((object) ['name' => 'VIP', 'matchtype' => 'all',
            'conditions' => [['type' => 'tag', 'id' => tags::id_for('VIP')]]]);
        tags::add($ok->id, tags::id_for('VIP'));
        $campaign->segmentid = $segmentid;
        $this->assertSame(1, campaigns::audience_count($campaign));

        // No lists and no segment: nobody.
        $campaign->segmentid = 0;
        $campaign->listids = '[]';
        $this->assertSame(0, campaigns::audience_count($campaign));
    }

    public function test_render(): void {
        $companyid = companies::save((object) ['name' => 'Acme & Co']);
        $contact = $this->subscriber('ana@example.com', true, ['firstname' => 'Ana <b>', 'companyid' => $companyid]);
        $contact->companyname = 'Acme & Co';
        [$subject, $html, $text, $unsubscribe] = renderer::render($this->campaign(), $contact, 42);
        $this->assertSame('Hello Ana <b>', $subject);
        $this->assertStringContainsString('Hi Ana &lt;b&gt; from Acme &amp; Co.', $html);
        $this->assertStringContainsString('/local/leadademy/click.php?s=42', $html);
        $this->assertStringNotContainsString('href="https://example.org', $html);
        $this->assertStringContainsString('/local/leadademy/open.php?s=42', $html);
        $this->assertStringContainsString('1 Main Street<br />', $html);
        $this->assertStringContainsString('https://example.org/course?id=5&x=1', $text);
        $this->assertStringContainsString('Springfield', $text);
        $this->assertStringContainsString('/local/leadademy/unsubscribe.php?c=' . $contact->id, $unsubscribe);

        // A test email has no tracking.
        [, $html] = renderer::render($this->campaign(), $contact, 0);
        $this->assertStringNotContainsString('click.php', $html);
        $this->assertStringNotContainsString('open.php', $html);
    }

    public function test_send_and_track(): void {
        global $DB;
        $ana = $this->subscriber('ana@example.com', true, ['firstname' => 'Ana']);
        $ben = $this->subscriber('ben@example.com', true, ['firstname' => 'Ben']);
        $campaign = $this->campaign();
        $sink = $this->redirectEmails();

        campaigns::schedule($campaign->id, time());
        $this->assertSame(campaigns::SENDING, campaigns::get($campaign->id)->status);
        $this->assertSame(2, $DB->count_records('local_leadademy_campaign_send', ['campaignid' => $campaign->id]));

        // Ben unsubscribes before his email goes out.
        preferences::unsubscribe_all($ben->id, 'campaign:' . $campaign->id);
        $this->assertSame(0, campaigns::send_batch($campaign->id));
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame('ana@example.com', $messages[0]->to);
        $this->assertSame('Hello Ana', $messages[0]->subject);
        $this->assertStringContainsString('List-Unsubscribe-Post: List-Unsubscribe=One-Click', $messages[0]->header);

        $campaign = campaigns::get($campaign->id);
        $this->assertSame(campaigns::SENT, $campaign->status);
        $stats = campaigns::stats($campaign);
        $this->assertSame(1, $stats->sent);
        $this->assertSame(1, $stats->skipped);
        $this->assertSame(1, $stats->unsubscribed);

        $send = $DB->get_record('local_leadademy_campaign_send', ['campaignid' => $campaign->id, 'contactid' => $ana->id]);
        campaigns::record_click($send->id, 'https://example.org/course');
        campaigns::record_open($send->id);
        $stats = campaigns::stats($campaign);
        $this->assertSame(1, $stats->opened);
        $this->assertSame(1, $stats->clicked);
        $this->assertSame(['https://example.org/course' => '1'], $stats->links);
        $types = array_column(activity::for_contact($ana->id), 'type');
        $this->assertContains('campaignsent', $types);
        $this->assertContains('campaignclicked', $types);
        $this->assertContains('campaignopened', $types);

        // Signed tracking links only.
        $this->assertTrue(hash_equals(
            renderer::sign($send->id, 'https://example.org/course'),
            renderer::sign($send->id, 'https://example.org/course')
        ));
        $this->assertNotSame(
            renderer::sign($send->id, 'https://example.org/course'),
            renderer::sign($send->id, 'https://evil.example/')
        );

        // A started campaign cannot be changed; a duplicate can.
        $this->expectException(\moodle_exception::class);
        campaigns::save((object) ['id' => $campaign->id, 'name' => 'x', 'subject' => 'x', 'body' => 'x']);
    }

    public function test_scheduling_limits_and_cancel(): void {
        global $DB;
        for ($i = 0; $i < 3; $i++) {
            $this->subscriber("p$i@example.com");
        }
        $campaign = $this->campaign();
        campaigns::schedule($campaign->id, time() + HOURSECS);
        $this->assertSame(0, campaigns::start_due());
        $DB->set_field('local_leadademy_campaign', 'timescheduled', time() - 1, ['id' => $campaign->id]);
        $this->assertSame(1, campaigns::start_due());

        set_config('perhour', 2, 'local_leadademy');
        $sink = $this->redirectEmails();
        $this->assertSame(1, campaigns::send_batch($campaign->id));
        $this->assertCount(2, $sink->get_messages());
        // The hourly limit is reached: nothing more this hour.
        $this->assertSame(1, campaigns::send_batch($campaign->id));
        $this->assertCount(2, $sink->get_messages());

        campaigns::cancel($campaign->id);
        $stats = campaigns::stats(campaigns::get($campaign->id));
        $this->assertSame(1, $stats->skipped);
        $this->assertSame(0, campaigns::send_batch($campaign->id));
    }

    public function test_sending_needs_settings(): void {
        set_config('postaladdress', '', 'local_leadademy');
        $this->assertSame('setuppostaladdress', mailer::missing_setting());
        $this->expectException(\moodle_exception::class);
        campaigns::schedule($this->campaign()->id, time());
    }

    public function test_test_email_and_templates(): void {
        $this->setAdminUser();
        $templateid = templates::save((object) ['name' => 'Plain', 'subject' => 'S', 'body' => '<p>B</p>']);
        $this->assertSame('Plain', templates::get($templateid)->name);
        $sink = $this->redirectEmails();
        $this->assertSame('', campaigns::send_test($this->campaign(), 'me@example.com'));
        $messages = $sink->get_messages();
        $this->assertSame('[Test] Hello ' . get_admin()->firstname, $messages[0]->subject);
        $copy = campaigns::get(campaigns::duplicate($this->campaign()->id));
        $this->assertSame(campaigns::DRAFT, $copy->status);
        $this->assertSame('Copy of November news', $copy->name);
    }

    public function test_staff_left_out_of_sync_and_import_consent(): void {
        global $DB;
        $manager = $this->getDataGenerator()->create_user();
        role_assign($DB->get_field('role', 'id', ['shortname' => 'manager']), $manager->id, \context_system::instance());
        set_config('autosync', 1, 'local_leadademy');
        $this->assertTrue(sync::is_staff($manager->id));
        $this->assertNull(sync::contact_for_user($manager->id, true));
        $this->assertNull(sync::contact_for_user(get_admin()->id, true));
        set_config('syncstaff', 1, 'local_leadademy');
        $this->assertNotNull(sync::contact_for_user($manager->id, true));

        (new csv_importer(['consent' => 'Agreed at the fair']))->import("email\nfair@example.com\n");
        $contact = contacts::get_by_email('fair@example.com');
        $this->assertTrue(consent::granted($contact->id));
        $this->assertSame('import', consent::current($contact->id)->source);
    }

    public function test_extension(): void {
        global $DB;
        $this->redirectHook(hook\campaign_extensions::class, function (hook\campaign_extensions $hook): void {
            $hook->add_extension(new class extends extension {
                /**
                 * Part of the test double.
                 */
                public function get_name(): string {
                    return 'split';
                }
                /**
                 * Part of the test double: hold every second send back as variant b.
                 *
                 * @param \stdClass $campaign
                 */
                public function queued(\stdClass $campaign): void {
                    global $DB;
                    $ids = $DB->get_fieldset_select('local_leadademy_campaign_send', 'id', 'campaignid = ?', [$campaign->id]);
                    sort($ids);
                    foreach (array_slice($ids, 1, null) as $id) {
                        $DB->update_record('local_leadademy_campaign_send', (object) ['id' => $id,
                            'status' => campaigns::HELD, 'variant' => 'b']);
                    }
                }
                /**
                 * Part of the test double.
                 *
                 * @param \stdClass $campaign
                 * @param string $variant
                 */
                public function prepare(\stdClass $campaign, string $variant): \stdClass {
                    if ($variant === 'b') {
                        $campaign->subject = $this->options($campaign)['subject'];
                    }
                    return $campaign;
                }
            });
        });
        $this->subscriber('ana@example.com', true, ['firstname' => 'Ana']);
        $this->subscriber('ben@example.com', true, ['firstname' => 'Ben']);
        $id = campaigns::save((object) ['name' => 'Split', 'subject' => 'Subject A', 'body' => '<p>Hi</p>',
            'listids' => [$this->listid], 'split_subject' => 'Subject B']);
        $this->assertSame(['split' => ['subject' => 'Subject B']], json_decode(campaigns::get($id)->options, true));
        $this->assertSame('Subject B', json_decode(campaigns::get(campaigns::duplicate($id))->options)->split->subject);
        $sink = $this->redirectEmails();

        campaigns::schedule($id, time());
        $this->assertSame(0, campaigns::send_batch($id));
        $this->assertSame(['Subject A'], array_column($sink->get_messages(), 'subject'));
        // Held sends keep the campaign going until the extension sends them.
        $this->assertSame(campaigns::SENDING, campaigns::get($id)->status);
        $this->assertSame(1, campaigns::stats(campaigns::get($id))->held);

        $DB->set_field('local_leadademy_campaign_send', 'status', 'queued', ['campaignid' => $id, 'status' => campaigns::HELD]);
        $this->assertSame(0, campaigns::send_batch($id));
        $this->assertSame(['Subject A', 'Subject B'], array_column($sink->get_messages(), 'subject'));
        $this->assertSame(campaigns::SENT, campaigns::get($id)->status);
    }
}
