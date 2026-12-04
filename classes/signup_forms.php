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

use stdClass;

/**
 * Signup forms: their settings and what happens when someone fills one in.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class signup_forms {
    /** @var string[] Built-in fields a form can ask for besides the email address. */
    public const FIELDS = ['firstname', 'lastname', 'phone', 'company'];
    /** @var int Most submissions from one IP address per hour. */
    public const RATE_LIMIT = 20;

    /** @var signup\extension[]|null Extensions other plugins added, for this request. */
    private static ?array $extensions = null;

    /**
     * Extensions other plugins added to signup forms.
     *
     * @return signup\extension[] By name.
     */
    public static function extensions(): array {
        if (self::$extensions === null || PHPUNIT_TEST) {
            $hook = new hook\form_extensions();
            \core\di::get(\core\hook\manager::class)->dispatch($hook);
            self::$extensions = $hook->get_extensions();
        }
        return self::$extensions;
    }

    /**
     * Options of the extensions from submitted settings: fields "{name}_{setting}" become [name][setting].
     *
     * @param stdClass $data
     * @param string $current The options stored so far (JSON).
     * @return string|null JSON, or null when there are none.
     */
    private static function options_from(stdClass $data, string $current): ?string {
        $options = (array) json_decode($current, true);
        foreach (self::extensions() as $name => $extension) {
            if (isset($data->options[$name])) {
                $options[$name] = (array) $data->options[$name];
                continue;
            }
            foreach ((array) $data as $field => $value) {
                if (str_starts_with($field, $name . '_')) {
                    $options[$name][substr($field, strlen($name) + 1)] = $value;
                }
            }
        }
        return $options ? json_encode($options) : null;
    }

    /**
     * A form by id.
     *
     * @param int $id
     * @param int $strictness
     * @return stdClass|null
     */
    public static function get(int $id, int $strictness = MUST_EXIST): ?stdClass {
        global $DB;
        return $DB->get_record('local_leadademy_form', ['id' => $id], '*', $strictness) ?: null;
    }

    /**
     * All forms with their submission counts, by name.
     *
     * @return stdClass[]
     */
    public static function all(): array {
        global $DB;
        return $DB->get_records_sql(
            "SELECT f.id, f.name, f.enabled, f.doubleoptin, COUNT(s.id) AS submissions
               FROM {local_leadademy_form} f
          LEFT JOIN {local_leadademy_form_submission} s ON s.formid = f.id
           GROUP BY f.id, f.name, f.enabled, f.doubleoptin
           ORDER BY f.name"
        );
    }

    /**
     * Fields a form asks for.
     *
     * @param stdClass $form
     * @return array Required flag (bool) keyed by field name: a built-in field or a contact custom field short name.
     */
    public static function fields(stdClass $form): array {
        return array_map('boolval', (array) json_decode((string) $form->fields, true));
    }

    /**
     * Lists a form subscribes people to.
     *
     * @param stdClass $form
     * @return int[]
     */
    public static function listids(stdClass $form): array {
        return array_map('intval', (array) json_decode((string) $form->listids, true));
    }

    /**
     * Create or change a form.
     *
     * @param stdClass $data From the edit form: id, name, intro, ask_<field>, require_<field>, listids, tags,
     *     doubleoptin, consenttext, thankyou, redirecturl, enabled, and settings of extensions.
     * @return int The form id.
     */
    public static function save(stdClass $data): int {
        global $DB;
        $fields = [];
        foreach (self::available_fields() as $name => $unused) {
            if (!empty($data->{'ask_' . $name})) {
                $fields[$name] = (int) !empty($data->{'require_' . $name});
            }
        }
        $record = (object) [
            'name' => trim($data->name),
            'intro' => $data->intro ?? '',
            'fields' => json_encode($fields),
            'listids' => json_encode(array_values(array_map('intval', $data->listids ?? []))),
            'tags' => trim($data->tags ?? ''),
            'doubleoptin' => (int) !empty($data->doubleoptin),
            'consenttext' => trim($data->consenttext ?? ''),
            'thankyou' => $data->thankyou ?? '',
            'redirecturl' => trim($data->redirecturl ?? ''),
            'enabled' => (int) !empty($data->enabled),
            'timemodified' => time(),
        ];
        if (!empty($data->id)) {
            $record->id = $data->id;
            $current = (string) $DB->get_field('local_leadademy_form', 'options', ['id' => $data->id]);
            $record->options = self::options_from($data, $current);
            $DB->update_record('local_leadademy_form', $record);
            return (int) $data->id;
        }
        $record->options = self::options_from($data, '');
        $record->timecreated = $record->timemodified;
        return $DB->insert_record('local_leadademy_form', $record);
    }

    /**
     * Delete a form and its submissions; the contacts stay.
     *
     * @param int $id
     */
    public static function delete(int $id): void {
        global $DB;
        $DB->delete_records('local_leadademy_form_submission', ['formid' => $id]);
        $DB->delete_records('local_leadademy_form', ['id' => $id]);
    }

    /**
     * Fields a form can ask for, with their labels.
     *
     * @return string[] Labels keyed by field name.
     */
    public static function available_fields(): array {
        $fields = [];
        foreach (self::FIELDS as $name) {
            $fields[$name] = $name === 'company' ? get_string('company', 'local_leadademy') : get_string($name);
        }
        foreach (fields::definitions(fields::CONTACT) as $field) {
            $fields[$field->shortname] = format_string($field->name);
        }
        return $fields;
    }

    /**
     * Whether an IP address sent too many submissions in the last hour.
     *
     * @param string $ip
     * @return bool
     */
    public static function rate_limited(string $ip): bool {
        global $DB;
        return $DB->count_records_select(
            'local_leadademy_form_submission',
            'ip = :ip AND timecreated > :since',
            ['ip' => $ip, 'since' => time() - HOURSECS]
        ) >= self::RATE_LIMIT;
    }

    /**
     * Handle a filled-in form.
     *
     * A new email creates a contact; a known one fills in only what the contact is missing, so a stranger cannot change
     * someone's details by typing their address. For a known address, and on double opt-in forms, consent and lists wait
     * until the person confirms by email.
     *
     * @param stdClass $form
     * @param array $values email, the form's fields, consent (bool).
     * @param string $ip
     * @return array [contact, bool whether a confirmation email was sent]
     */
    public static function submit(stdClass $form, array $values, string $ip): array {
        global $DB;
        foreach (self::extensions() as $extension) {
            $values = $extension->values($form, $values);
        }
        $asked = self::fields($form);
        $definitions = [];
        foreach (fields::definitions(fields::CONTACT) as $field) {
            $definitions[$field->shortname] = $field;
        }

        $data = [];
        foreach (['firstname', 'lastname', 'phone'] as $name) {
            if (isset($asked[$name]) && trim($values[$name] ?? '') !== '') {
                $data[$name] = \core_text::substr(trim($values[$name]), 0, $name === 'phone' ? 30 : 100);
            }
        }
        $customvalues = [];
        foreach ($asked as $name => $unused) {
            if (isset($definitions[$name]) && isset($values[$name])) {
                $value = fields::clean_value($definitions[$name], (string) $values[$name]);
                if ($value !== null && $value !== '') {
                    $customvalues[$name] = $value;
                }
            }
        }

        $contact = contacts::get_by_email($values['email']);
        // Anyone can type a known address: consent and lists of an existing contact wait for them to confirm by email.
        $confirm = $form->doubleoptin || $contact;
        if ($contact) {
            $missing = array_filter($data, fn($value, $name) => (string) $contact->$name === '', ARRAY_FILTER_USE_BOTH);
            if (isset($asked['company']) && !$contact->companyid && trim($values['company'] ?? '') !== '') {
                $missing['companyid'] = companies::id_for($values['company']);
            }
            $contact = contacts::update($contact->id, $missing);
            $customvalues = array_diff_key($customvalues, array_filter(fields::values(fields::CONTACT, $contact->id), 'strlen'));
        } else {
            if (isset($asked['company']) && trim($values['company'] ?? '') !== '') {
                $data['companyid'] = companies::id_for($values['company']);
            }
            $contact = contacts::create($data + [
                'email' => $values['email'],
                'status' => 'subscriber',
                'source' => 'form:' . $form->id,
            ]);
        }
        fields::save_values(fields::CONTACT, $contact->id, $customvalues);

        $DB->insert_record('local_leadademy_form_submission', (object) [
            'formid' => $form->id,
            'contactid' => $contact->id,
            'data' => json_encode(array_intersect_key($values, $asked + ['email' => 1, 'consent' => 1])),
            'ip' => \core_text::substr($ip, 0, 45),
            'timecreated' => time(),
        ]);
        activity::add($contact->id, 'formsubmitted', ['form' => format_string($form->name), 'formid' => (int) $form->id], 0);

        $consentpending = false;
        if ($form->consenttext !== '' && !empty($values['consent'])) {
            if (!$confirm) {
                consent::record($contact->id, consent::GRANTED, 'form:' . $form->id, $form->consenttext);
            } else {
                $consentpending = !consent::granted($contact->id);
            }
        }
        foreach (array_filter(explode(';', $form->tags), fn($t) => trim($t) !== '') as $tag) {
            tags::add($contact->id, tags::id_for($tag));
        }

        $pending = false;
        foreach (self::listids($form) as $listid) {
            if (!$DB->record_exists('local_leadademy_list', ['id' => $listid])) {
                continue;
            }
            if ($confirm) {
                $pending = lists::add_pending($contact->id, $listid) || $pending;
            } else {
                lists::subscribe($contact->id, $listid, true);
            }
        }
        $sent = ($pending || $consentpending) && mail::send_confirmation($contact);
        return [$contact, $sent];
    }

    /**
     * The person clicked the confirmation link: subscribe them to the lists they wait for and record their consent.
     *
     * Consent comes from their latest form submission when they ticked its consent box, else from confirming lists.
     *
     * @param int $contactid
     * @return bool Whether anything was confirmed.
     */
    public static function confirm(int $contactid): bool {
        global $DB;
        $confirmed = lists::confirm_pending($contactid) > 0;
        if (consent::granted($contactid)) {
            return $confirmed;
        }
        $submissions = $DB->get_records('local_leadademy_form_submission', ['contactid' => $contactid], 'id DESC', '*', 0, 1);
        $submission = reset($submissions);
        $form = $submission ? self::get((int) $submission->formid, IGNORE_MISSING) : null;
        $ticked = $submission && !empty(json_decode((string) $submission->data, true)['consent']);
        if ($form && $ticked && $form->consenttext !== '') {
            consent::record($contactid, consent::GRANTED, 'form:' . $form->id, $form->consenttext);
            return true;
        }
        if ($confirmed) {
            consent::record($contactid, consent::GRANTED, 'doubleoptin');
        }
        return $confirmed;
    }
}
