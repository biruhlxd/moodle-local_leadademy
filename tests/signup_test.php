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

#[\PHPUnit\Framework\Attributes\CoversClass(signup_forms::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(consent::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(tokens::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(mail::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(preferences::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(segments::class)]
/**
 * Tests for signup forms, double opt-in, consent, the preference page and segments.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_leadademy\signup_forms
 * @covers     \local_leadademy\consent
 * @covers     \local_leadademy\tokens
 * @covers     \local_leadademy\mail
 * @covers     \local_leadademy\preferences
 * @covers     \local_leadademy\segments
 */
final class signup_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('autosync', 0, 'local_leadademy');
    }

    /**
     * A form with a list.
     *
     * @param bool $doubleoptin
     * @return array [form, list id]
     */
    private function make_form(bool $doubleoptin = true): array {
        $listid = lists::save((object) ['name' => 'Newsletter']);
        fields::save((object) ['objecttype' => 'contact', 'shortname' => 'city', 'name' => 'City', 'datatype' => 'text']);
        $id = signup_forms::save((object) [
            'name' => 'Webinar signup',
            'ask_firstname' => 1, 'require_firstname' => 1,
            'ask_company' => 1,
            'ask_city' => 1,
            'listids' => [$listid],
            'tags' => 'Webinar; 2026',
            'doubleoptin' => (int) $doubleoptin,
            'consenttext' => 'I agree to emails.',
            'enabled' => 1,
        ]);
        return [signup_forms::get($id), $listid];
    }

    public function test_double_opt_in(): void {
        [$form, $listid] = $this->make_form();
        $sink = $this->redirectEmails();
        [$contact, $sent] = signup_forms::submit($form, ['email' => 'Sam@Example.com', 'firstname' => 'Sam',
            'company' => 'Acme', 'city' => 'Oslo', 'consent' => 1, 'lastname' => 'ignored'], '10.0.0.1');
        $this->assertTrue($sent);
        $this->assertSame('sam@example.com', $contact->email);
        $this->assertSame('', $contact->lastname);
        $this->assertSame('subscriber', $contact->status);
        $this->assertSame('form:' . $form->id, $contact->source);
        $this->assertSame('Acme', companies::get($contact->companyid)->name);
        $this->assertSame(['city' => 'Oslo'], fields::values('contact', $contact->id));
        $this->assertSame(['2026', 'Webinar'], array_values(tags::for_contact($contact->id)));
        $this->assertSame(lists::PENDING, lists::for_contact($contact->id)[$listid]->status);
        // Consent counts only once the person confirms.
        $this->assertFalse(consent::granted($contact->id));

        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame('sam@example.com', $messages[0]->to);
        $link = tokens::url(tokens::CONFIRM, $contact->id)->out(false);
        $this->assertStringContainsString($link, quoted_printable_decode($messages[0]->body));

        $this->assertTrue(signup_forms::confirm($contact->id));
        $this->assertSame(lists::SUBSCRIBED, lists::for_contact($contact->id)[$listid]->status);
        $this->assertTrue(consent::granted($contact->id));
        $this->assertSame('I agree to emails.', consent::current($contact->id)->wording);
        $this->assertFalse(signup_forms::confirm($contact->id));
    }

    public function test_single_opt_in_and_known_contacts(): void {
        [$form, $listid] = $this->make_form(false);
        $existing = contacts::create(['email' => 'kim@example.com', 'firstname' => 'Kim', 'status' => 'customer']);
        lists::subscribe($existing->id, $listid);
        lists::unsubscribe($existing->id, $listid);
        $sink = $this->redirectEmails();

        // A new address on a single opt-in form joins at once.
        [$new, $sent] = signup_forms::submit($form, ['email' => 'lee@example.com', 'consent' => 1], '10.0.0.2');
        $this->assertFalse($sent);
        $this->assertSame(lists::SUBSCRIBED, lists::for_contact($new->id)[$listid]->status);
        $this->assertTrue(consent::granted($new->id));

        [$contact, $sent] = signup_forms::submit($form, ['email' => 'kim@example.com', 'firstname' => 'Hacker',
            'city' => 'Rome', 'consent' => 1], '10.0.0.2');
        // A known address may be typed by anyone: the person is asked to confirm.
        $this->assertTrue($sent);
        $this->assertCount(1, $sink->get_messages());
        // A stranger cannot change details already there, but missing ones are filled in.
        $this->assertSame('Kim', $contact->firstname);
        $this->assertSame('customer', $contact->status);
        $this->assertSame(['city' => 'Rome'], fields::values('contact', $contact->id));
        // They rejoin and agree only when they confirm.
        $this->assertSame(lists::PENDING, lists::for_contact($contact->id)[$listid]->status);
        $this->assertFalse(consent::granted($contact->id));
        $this->assertTrue(signup_forms::confirm($contact->id));
        $this->assertSame(lists::SUBSCRIBED, lists::for_contact($contact->id)[$listid]->status);
        $this->assertTrue(consent::granted($contact->id));
        $this->assertContains('formsubmitted', array_column(activity::for_contact($contact->id), 'type'));
    }

    public function test_rate_limit(): void {
        global $DB;
        [$form] = $this->make_form(false);
        $this->assertFalse(signup_forms::rate_limited('10.0.0.3'));
        for ($i = 0; $i < signup_forms::RATE_LIMIT; $i++) {
            $DB->insert_record('local_leadademy_form_submission', (object) ['formid' => $form->id, 'contactid' => 1,
                'ip' => '10.0.0.3', 'timecreated' => time()]);
        }
        $this->assertTrue(signup_forms::rate_limited('10.0.0.3'));
        $this->assertFalse(signup_forms::rate_limited('10.0.0.4'));
    }

    public function test_tokens(): void {
        $token = tokens::sign(tokens::PREFS, 5);
        $this->assertTrue(tokens::check(tokens::PREFS, 5, $token));
        $this->assertFalse(tokens::check(tokens::PREFS, 6, $token));
        $this->assertFalse(tokens::check(tokens::CONFIRM, 5, $token));
        $this->assertFalse(tokens::check(tokens::PREFS, 5, ''));
    }

    public function test_preferences(): void {
        $contact = contacts::create(['email' => 'pat@example.com']);
        $news = lists::save((object) ['name' => 'News']);
        $offers = lists::save((object) ['name' => 'Offers']);
        lists::save((object) ['name' => 'Internal']);
        lists::subscribe($contact->id, $news);
        lists::subscribe($contact->id, $offers);
        consent::record($contact->id, consent::GRANTED, 'manual');

        $this->assertSame([$news, $offers], array_keys(preferences::lists($contact->id)));
        preferences::save($contact->id, [$news]);
        $lists = preferences::lists($contact->id);
        $this->assertTrue($lists[$news]->subscribed);
        $this->assertFalse($lists[$offers]->subscribed);
        $this->assertTrue(consent::granted($contact->id));

        preferences::unsubscribe_all($contact->id);
        $this->assertSame([false, false], array_column(preferences::lists($contact->id), 'subscribed'));
        $this->assertFalse(consent::granted($contact->id));
        $this->assertCount(2, consent::history($contact->id));
    }

    public function test_segments(): void {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $user = $gen->create_user(['email' => 'learner@example.com']);
        $gen->enrol_user($user->id, $course->id);
        $learner = contacts::create(['email' => 'learner@example.com', 'userid' => $user->id, 'status' => 'learner']);
        $lead = contacts::create(['email' => 'lead@example.com', 'status' => 'lead']);
        tags::set_for_contact($lead->id, ['VIP']);
        consent::record($lead->id, consent::GRANTED, 'manual');
        $cityid = fields::save((object) ['objecttype' => 'contact', 'shortname' => 'city', 'name' => 'City',
            'datatype' => 'text']);
        fields::save_values('contact', $lead->id, ['city' => 'Paris']);

        $check = function (array $conditions, string $match, array $expected) {
            $id = segments::save((object) ['name' => 'S', 'matchtype' => $match, 'conditions' => $conditions]);
            [$records] = contacts::search(['segmentid' => $id], 0, 0);
            $this->assertEqualsCanonicalizing($expected, array_map('intval', array_keys($records)), json_encode($conditions));
        };
        $check([['type' => 'enrolled', 'id' => $course->id]], 'all', [$learner->id]);
        $check([['type' => 'enrolled', 'id' => $course->id, 'not' => 1]], 'all', [$lead->id]);
        $check([['type' => 'account'], ['type' => 'tag', 'id' => tags::id_for('VIP')]], 'any', [$learner->id, $lead->id]);
        $check([['type' => 'account'], ['type' => 'tag', 'id' => tags::id_for('VIP')]], 'all', []);
        $check([['type' => 'consent']], 'all', [$lead->id]);
        $check([['type' => 'field', 'id' => $cityid, 'value' => 'paris']], 'all', [$lead->id]);
        $check([['type' => 'status', 'id' => 'learner']], 'all', [$learner->id]);
        $check([['type' => 'added', 'value' => '1']], 'all', [$learner->id, $lead->id]);
        $check([['type' => 'removed-plugin']], 'all', []);

        consent::record($lead->id, consent::WITHDRAWN, 'prefs');
        $check([['type' => 'consent']], 'all', []);
    }
}
