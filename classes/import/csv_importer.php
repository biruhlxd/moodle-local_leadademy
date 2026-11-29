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

namespace local_leadademy\import;

use local_leadademy\companies;
use local_leadademy\consent;
use local_leadademy\contacts;
use local_leadademy\fields;
use local_leadademy\lists;
use local_leadademy\tags;

/**
 * Imports contacts from CSV.
 *
 * Columns are matched by header: email (required), firstname, lastname, phone, status, company, tags (separated by
 * semicolons) and the short names of contact custom fields. Other columns are ignored.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class csv_importer {
    /** @var string Leave existing contacts as they are. */
    public const SKIP = 'skip';
    /** @var string Fill in and change existing contacts with the file's values. */
    public const UPDATE = 'update';
    /** @var string[] Built-in columns. */
    public const COLUMNS = ['email', 'firstname', 'lastname', 'phone', 'status', 'company', 'tags'];

    /** @var array Options: duplicates, listid, tag, status, source. */
    private array $options;
    /** @var \stdClass[] Contact custom fields by short name. */
    private array $fields = [];
    /** @var array Counts and errors of the run. */
    private array $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];

    /**
     * Constructor.
     *
     * @param array $options duplicates (SKIP or UPDATE), listid (0 for none), tag (added to every contact),
     *     status (for new contacts without one), source.
     */
    public function __construct(array $options = []) {
        $this->options = $options + ['duplicates' => self::SKIP, 'listid' => 0, 'tag' => '', 'status' => 'lead', 'consent' => '',
            'source' => 'import'];
        foreach (fields::definitions(fields::CONTACT) as $field) {
            $this->fields[\core_text::strtolower($field->shortname)] = $field;
        }
    }

    /**
     * Import CSV text.
     *
     * @param string $content
     * @param string $encoding
     * @param string $delimiter Name of the delimiter: comma, semicolon, tab, colon, cfg.
     * @return array created, updated, skipped, errors (line => message).
     */
    public function import(string $content, string $encoding = 'UTF-8', string $delimiter = 'comma'): array {
        global $CFG;
        require_once($CFG->libdir . '/csvlib.class.php');
        $iid = \csv_import_reader::get_new_iid('local_leadademy');
        $reader = new \csv_import_reader($iid, 'local_leadademy');
        $reader->load_csv_content($content, $encoding, $delimiter);
        if ($error = $reader->get_error()) {
            $reader->cleanup(true);
            throw new \moodle_exception('importerror', 'local_leadademy', '', $error);
        }
        $columns = array_map(fn($c) => \core_text::strtolower(trim((string) $c)), $reader->get_columns() ?: []);
        if (!in_array('email', $columns, true)) {
            $reader->cleanup(true);
            throw new \moodle_exception('importnoemail', 'local_leadademy');
        }
        $reader->init();
        $line = 1;
        while ($row = $reader->next()) {
            $line++;
            $values = [];
            foreach ($columns as $i => $column) {
                $values[$column] = trim((string) ($row[$i] ?? ''));
            }
            try {
                $this->import_row($values);
            } catch (\moodle_exception $e) {
                $this->result['errors'][$line] = $e->getMessage();
            }
        }
        $reader->close();
        $reader->cleanup(true);
        return $this->result;
    }

    /**
     * Import one row.
     *
     * @param array $values Cell values keyed by lower-case header.
     */
    private function import_row(array $values): void {
        $email = contacts::normalise_email($values['email'] ?? '');
        if ($email === '' || !validate_email($email)) {
            throw new \moodle_exception('importbademail', 'local_leadademy', '', s($values['email'] ?? ''));
        }
        $data = [];
        foreach (['firstname', 'lastname', 'phone'] as $column) {
            if (($values[$column] ?? '') !== '') {
                $data[$column] = \core_text::substr($values[$column], 0, $column === 'phone' ? 30 : 100);
            }
        }
        if (($values['status'] ?? '') !== '') {
            $status = \core_text::strtolower($values['status']);
            if (!in_array($status, contacts::STATUSES, true)) {
                throw new \moodle_exception('importbadstatus', 'local_leadademy', '', s($values['status']));
            }
            $data['status'] = $status;
        }
        $fieldvalues = [];
        foreach ($this->fields as $key => $field) {
            if (!array_key_exists($key, $values)) {
                continue;
            }
            $value = fields::clean_value($field, $values[$key]);
            if ($value === null) {
                throw new \moodle_exception(
                    'importbadvalue',
                    'local_leadademy',
                    '',
                    (object) ['field' => s($field->shortname), 'value' => s($values[$key])]
                );
            }
            if ($value !== '') {
                $fieldvalues[$field->shortname] = $value;
            }
        }
        if (($values['company'] ?? '') !== '') {
            $data['companyid'] = companies::id_for($values['company']);
        }

        $contact = contacts::get_by_email($email);
        if ($contact && $this->options['duplicates'] !== self::UPDATE) {
            $this->result['skipped']++;
            return;
        }
        if ($contact) {
            contacts::update($contact->id, $data);
            $this->result['updated']++;
        } else {
            $contact = contacts::create($data + ['email' => $email, 'status' => contacts::clean_status($this->options['status']),
                'source' => $this->options['source']], 'imported');
            if ($this->options['consent'] !== '') {
                consent::record($contact->id, consent::GRANTED, 'import', $this->options['consent']);
            }
            $this->result['created']++;
        }
        fields::save_values(fields::CONTACT, $contact->id, $fieldvalues);
        $tagnames = array_filter(array_map('trim', explode(';', $values['tags'] ?? '')), 'strlen');
        if ($this->options['tag'] !== '') {
            $tagnames[] = $this->options['tag'];
        }
        foreach ($tagnames as $name) {
            tags::add($contact->id, tags::id_for($name));
        }
        if ($this->options['listid']) {
            // Someone who unsubscribed stays unsubscribed.
            lists::subscribe($contact->id, (int) $this->options['listid']);
        }
    }
}
