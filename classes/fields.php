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
 * Custom fields of contacts and companies: definitions, values, form elements and display.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class fields {
    /** @var string Fields of contacts. */
    public const CONTACT = 'contact';
    /** @var string Fields of companies. */
    public const COMPANY = 'company';
    /** @var string Fields of deals. */
    public const DEAL = 'deal';
    /** @var string[] Field types. */
    public const DATATYPES = ['text', 'number', 'date', 'select', 'checkbox'];

    /**
     * The fields of contacts or companies, in order.
     *
     * @param string $objecttype CONTACT, COMPANY or DEAL.
     * @return stdClass[] Keyed by id.
     */
    public static function definitions(string $objecttype): array {
        global $DB;
        return $DB->get_records('local_leadademy_field', ['objecttype' => $objecttype], 'sortorder, id');
    }

    /**
     * Create or change a field.
     *
     * @param stdClass $data id (0 for new), objecttype, shortname, name, datatype, options.
     * @return int The field id.
     */
    public static function save(stdClass $data): int {
        global $DB;
        $record = (object) [
            'objecttype' => in_array($data->objecttype, [self::COMPANY, self::DEAL], true) ? $data->objecttype : self::CONTACT,
            'shortname' => $data->shortname,
            'name' => trim($data->name),
            'datatype' => in_array($data->datatype, self::DATATYPES, true) ? $data->datatype : 'text',
            'options' => trim($data->options ?? ''),
        ];
        if (!empty($data->id)) {
            $record->id = $data->id;
            $DB->update_record('local_leadademy_field', $record);
            return (int) $data->id;
        }
        $record->sortorder = (int) $DB->get_field(
            'local_leadademy_field',
            'COALESCE(MAX(sortorder), 0) + 1',
            ['objecttype' => $record->objecttype]
        );
        return $DB->insert_record('local_leadademy_field', $record);
    }

    /**
     * Delete a field and its values.
     *
     * @param int $id
     */
    public static function delete(int $id): void {
        global $DB;
        $DB->delete_records('local_leadademy_fieldvalue', ['fieldid' => $id]);
        $DB->delete_records('local_leadademy_field', ['id' => $id]);
    }

    /**
     * The choices of a select field.
     *
     * @param stdClass $field
     * @return string[] Choices keyed by themselves.
     */
    public static function choices(stdClass $field): array {
        $choices = array_filter(array_map('trim', preg_split('/\R/', (string) $field->options)), 'strlen');
        return array_combine($choices, $choices) ?: [];
    }

    /**
     * Field values of a contact or company.
     *
     * @param string $objecttype
     * @param int $objectid
     * @return string[] Values keyed by field shortname.
     */
    public static function values(string $objecttype, int $objectid): array {
        global $DB;
        return $DB->get_records_sql_menu(
            "SELECT f.shortname, v.value
               FROM {local_leadademy_field} f
               JOIN {local_leadademy_fieldvalue} v ON v.fieldid = f.id
              WHERE f.objecttype = ? AND v.objectid = ?",
            [$objecttype, $objectid]
        );
    }

    /**
     * Save field values; a field missing from $values is left alone.
     *
     * @param string $objecttype
     * @param int $objectid
     * @param array $values Values keyed by shortname, as clean_value() returns them.
     */
    public static function save_values(string $objecttype, int $objectid, array $values): void {
        global $DB;
        foreach (self::definitions($objecttype) as $field) {
            if (!array_key_exists($field->shortname, $values)) {
                continue;
            }
            $value = (string) $values[$field->shortname];
            $existing = $DB->get_record('local_leadademy_fieldvalue', ['fieldid' => $field->id, 'objectid' => $objectid]);
            if ($value === '') {
                if ($existing) {
                    $DB->delete_records('local_leadademy_fieldvalue', ['id' => $existing->id]);
                }
            } else if ($existing) {
                $DB->set_field('local_leadademy_fieldvalue', 'value', $value, ['id' => $existing->id]);
            } else {
                $DB->insert_record(
                    'local_leadademy_fieldvalue',
                    (object) ['fieldid' => $field->id, 'objectid' => $objectid, 'value' => $value]
                );
            }
        }
    }

    /**
     * Delete all field values of a contact or company.
     *
     * @param string $objecttype
     * @param int $objectid
     */
    public static function delete_values(string $objecttype, int $objectid): void {
        global $DB;
        $DB->delete_records_select(
            'local_leadademy_fieldvalue',
            'objectid = :objectid AND fieldid IN (SELECT id FROM {local_leadademy_field} WHERE objecttype = :objecttype)',
            ['objectid' => $objectid, 'objecttype' => $objecttype]
        );
    }

    /**
     * A value as stored, from text such as a CSV cell; null when it is not valid for the field.
     *
     * @param stdClass $field
     * @param string $text
     * @return string|null
     */
    public static function clean_value(stdClass $field, string $text): ?string {
        $text = trim($text);
        if ($text === '') {
            return '';
        }
        switch ($field->datatype) {
            case 'number':
                return is_numeric($text) ? (string) (float) $text : null;
            case 'date':
                $time = ctype_digit($text) ? (int) $text : strtotime($text);
                return $time ? (string) $time : null;
            case 'checkbox':
                return in_array(\core_text::strtolower($text), ['1', 'yes', 'true', 'y', 'x'], true) ? '1' : '0';
            case 'select':
                foreach (self::choices($field) as $choice) {
                    if (\core_text::strtolower($choice) === \core_text::strtolower($text)) {
                        return $choice;
                    }
                }
                return null;
            default:
                return \core_text::substr($text, 0, 1333);
        }
    }

    /**
     * A stored value for display.
     *
     * @param stdClass $field
     * @param string|null $value
     * @return string
     */
    public static function display(stdClass $field, ?string $value): string {
        if ($value === null || $value === '') {
            return '';
        }
        switch ($field->datatype) {
            case 'date':
                return userdate((int) $value, get_string('strftimedate', 'langconfig'));
            case 'checkbox':
                return $value ? get_string('yes') : get_string('no');
            default:
                return s($value);
        }
    }

    /**
     * Add the fields to a form, as field_<shortname>.
     *
     * @param \MoodleQuickForm $mform
     * @param string $objecttype
     */
    public static function add_to_form(\MoodleQuickForm $mform, string $objecttype): void {
        $definitions = self::definitions($objecttype);
        if (!$definitions) {
            return;
        }
        $mform->addElement('header', 'customfields', get_string('customfields', 'local_leadademy'));
        foreach ($definitions as $field) {
            $name = 'field_' . $field->shortname;
            $label = format_string($field->name);
            switch ($field->datatype) {
                case 'date':
                    $mform->addElement('date_selector', $name, $label, ['optional' => true]);
                    break;
                case 'checkbox':
                    $mform->addElement('advcheckbox', $name, $label);
                    break;
                case 'select':
                    $mform->addElement('select', $name, $label, ['' => get_string('choosedots')] + self::choices($field));
                    break;
                case 'number':
                    $mform->addElement('text', $name, $label);
                    $mform->setType($name, PARAM_FLOAT);
                    break;
                default:
                    $mform->addElement('text', $name, $label, ['size' => 50]);
                    $mform->setType($name, PARAM_TEXT);
            }
        }
    }

    /**
     * Form defaults from stored values.
     *
     * @param string $objecttype
     * @param int $objectid
     * @return array Keyed by field_<shortname>.
     */
    public static function form_defaults(string $objecttype, int $objectid): array {
        $defaults = [];
        foreach (self::values($objecttype, $objectid) as $shortname => $value) {
            $defaults['field_' . $shortname] = $value;
        }
        return $defaults;
    }

    /**
     * Values to save from submitted form data.
     *
     * @param string $objecttype
     * @param stdClass $data
     * @return array Keyed by shortname.
     */
    public static function from_form(string $objecttype, stdClass $data): array {
        $values = [];
        foreach (self::definitions($objecttype) as $field) {
            $name = 'field_' . $field->shortname;
            if (property_exists($data, $name)) {
                $value = $data->$name;
                $empty = $value === null || ($value === 0 && $field->datatype === 'date');
                $values[$field->shortname] = $empty ? '' : (string) $value;
            }
        }
        return $values;
    }
}
