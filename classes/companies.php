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
 * Companies that contacts work for.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class companies {
    /**
     * A company by id.
     *
     * @param int $id
     * @return stdClass
     */
    public static function get(int $id): stdClass {
        global $DB;
        return $DB->get_record('local_leadademy_company', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * All companies with their contact counts, by name.
     *
     * @param string $q Part of the name or domain.
     * @return stdClass[] Keyed by id.
     */
    public static function all(string $q = ''): array {
        global $DB;
        [$accesssql, $params] = access::sql('co');
        $where = "WHERE $accesssql";
        if (trim($q) !== '') {
            $where .= ' AND (' . $DB->sql_like('co.name', ':q1', false) . ' OR ' . $DB->sql_like('co.domain', ':q2', false) . ')';
            $params += ['q1' => '%' . $DB->sql_like_escape(trim($q)) . '%', 'q2' => '%' . $DB->sql_like_escape(trim($q)) . '%'];
        }
        return $DB->get_records_sql(
            "SELECT co.id, co.name, co.domain, co.ownerid, COUNT(c.id) AS contacts
               FROM {local_leadademy_company} co
          LEFT JOIN {local_leadademy_contact} c ON c.companyid = co.id
             $where
           GROUP BY co.id, co.name, co.domain, co.ownerid
           ORDER BY co.name",
            $params
        );
    }

    /**
     * Company names for a menu.
     *
     * @return string[] Names keyed by id.
     */
    public static function menu(): array {
        global $DB;
        return $DB->get_records_menu('local_leadademy_company', null, 'name', 'id, name');
    }

    /**
     * Create or change a company.
     *
     * @param stdClass $data id (0 for new), name, domain, ownerid.
     * @return int The company id.
     */
    public static function save(stdClass $data): int {
        global $DB;
        $record = (object) [
            'name' => trim($data->name),
            'domain' => \core_text::strtolower(trim($data->domain ?? '')),
            'ownerid' => (int) ($data->ownerid ?? 0),
            'timemodified' => time(),
        ];
        if (!empty($data->id)) {
            $record->id = $data->id;
            $DB->update_record('local_leadademy_company', $record);
            return (int) $data->id;
        }
        $record->timecreated = $record->timemodified;
        return $DB->insert_record('local_leadademy_company', $record);
    }

    /**
     * The id of the company with this name, created when there is none.
     *
     * @param string $name
     * @return int 0 for an empty name.
     */
    public static function id_for(string $name): int {
        global $DB;
        $name = trim($name);
        if ($name === '') {
            return 0;
        }
        $ids = $DB->get_fieldset_select(
            'local_leadademy_company',
            'id',
            $DB->sql_equal('name', ':name', false),
            ['name' => $name]
        );
        return $ids ? (int) reset($ids) : self::save((object) ['name' => $name]);
    }

    /**
     * Delete a company; its contacts stay, without a company.
     *
     * @param int $id
     */
    public static function delete(int $id): void {
        global $DB;
        $DB->set_field('local_leadademy_contact', 'companyid', 0, ['companyid' => $id]);
        fields::delete_values(fields::COMPANY, $id);
        $DB->delete_records('local_leadademy_company', ['id' => $id]);
    }
}
