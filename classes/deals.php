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
 * Deals: a possible sale, in a pipeline stage, to a contact or company, about one or more courses.
 *
 * Creating a deal and moving it write the contact's timeline, which also starts automations with deal triggers.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class deals {
    /** @var string Not won or lost yet. */
    public const OPEN = 'open';

    /**
     * A deal by id.
     *
     * @param int $id
     * @param int $strictness
     * @return stdClass|null
     */
    public static function get(int $id, int $strictness = MUST_EXIST): ?stdClass {
        global $DB;
        return $DB->get_record('local_leadademy_deal', ['id' => $id], '*', $strictness) ?: null;
    }

    /**
     * Deals of a pipeline, with contact and company names.
     *
     * @param int $pipelineid
     * @param string $status '' for all, or open, won or lost.
     * @param int $ownerid 0 for everyone's.
     * @return stdClass[]
     */
    public static function for_pipeline(int $pipelineid, string $status = '', int $ownerid = 0): array {
        global $DB;
        $where = 'd.pipelineid = :pipelineid';
        $params = ['pipelineid' => $pipelineid];
        if ($status !== '') {
            $where .= ' AND d.status = :status';
            $params['status'] = $status;
        }
        if ($ownerid) {
            $where .= ' AND d.ownerid = :ownerid';
            $params['ownerid'] = $ownerid;
        }
        [$accesssql, $accessparams] = access::sql('d');
        $where .= ' AND ' . $accesssql;
        $params += $accessparams;
        return $DB->get_records_sql(
            "SELECT d.*, c.email, c.firstname, c.lastname, co.name AS companyname
               FROM {local_leadademy_deal} d
          LEFT JOIN {local_leadademy_contact} c ON c.id = d.contactid
          LEFT JOIN {local_leadademy_company} co ON co.id = d.companyid
              WHERE $where
           ORDER BY CASE WHEN d.expectedclose = 0 THEN 1 ELSE 0 END, d.expectedclose, d.id",
            $params
        );
    }

    /**
     * Deals of a contact, newest first.
     *
     * @param int $contactid
     * @param bool $all Every deal, also those the current user does not see.
     * @return stdClass[]
     */
    public static function for_contact(int $contactid, bool $all = false): array {
        global $DB;
        [$accesssql, $params] = $all ? ['1 = 1', []] : access::sql('d');
        return $DB->get_records_sql(
            "SELECT d.*, s.name AS stagename
               FROM {local_leadademy_deal} d
               JOIN {local_leadademy_stage} s ON s.id = d.stageid
              WHERE d.contactid = :contactid AND $accesssql
           ORDER BY d.id DESC",
            ['contactid' => $contactid] + $params
        );
    }

    /**
     * Courses of a deal.
     *
     * @param int $dealid
     * @return int[]
     */
    public static function courseids(int $dealid): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_select('local_leadademy_deal_course', 'courseid', 'dealid = ?', [$dealid]));
    }

    /**
     * Create or change a deal. A changed stage is a move.
     *
     * @param stdClass $data id, name, stageid, contactid, companyid, ownerid, value, currency, expectedclose, courseids.
     * @return int
     */
    public static function save(stdClass $data): int {
        global $DB, $USER;
        $stage = pipelines::stage((int) $data->stageid);
        $record = (object) [
            'name' => trim($data->name),
            'contactid' => (int) ($data->contactid ?? 0),
            'companyid' => (int) ($data->companyid ?? 0),
            'ownerid' => (int) ($data->ownerid ?? 0),
            'value' => round((float) ($data->value ?? 0), 2),
            'currency' => \core_text::strtoupper(trim((string) ($data->currency ?? ''))),
            'expectedclose' => (int) ($data->expectedclose ?? 0),
            'timemodified' => time(),
            'usermodified' => $USER->id ?? 0,
        ];
        if ($record->contactid && !$record->companyid) {
            $record->companyid = (int) $DB->get_field('local_leadademy_contact', 'companyid', ['id' => $record->contactid]);
        }
        if (!empty($data->id)) {
            $record->id = (int) $data->id;
            $DB->update_record('local_leadademy_deal', $record);
            $id = $record->id;
            self::move($id, (int) $stage->id);
        } else {
            $record->pipelineid = $stage->pipelineid;
            $record->stageid = $stage->id;
            $record->status = $stage->outcome ?: self::OPEN;
            $record->timeclosed = $stage->outcome ? time() : 0;
            $record->timecreated = $record->timemodified;
            $id = $DB->insert_record('local_leadademy_deal', $record);
            if ($record->contactid) {
                activity::add($record->contactid, 'dealcreated', ['deal' => $record->name, 'dealid' => $id,
                    'pipelineid' => (int) $stage->pipelineid, 'stage' => format_string($stage->name),
                    'stageid' => (int) $stage->id]);
            }
        }
        if (isset($data->courseids)) {
            $DB->delete_records('local_leadademy_deal_course', ['dealid' => $id]);
            foreach (array_unique(array_map('intval', (array) $data->courseids)) as $courseid) {
                if ($courseid) {
                    $DB->insert_record('local_leadademy_deal_course', (object) ['dealid' => $id, 'courseid' => $courseid]);
                }
            }
        }
        if (empty($data->id) && $stage->outcome === pipelines::WON) {
            self::on_won(self::get($id));
        }
        return (int) $id;
    }

    /**
     * Move a deal to another stage of its pipeline.
     *
     * @param int $id
     * @param int $stageid
     */
    public static function move(int $id, int $stageid): void {
        global $DB;
        $deal = self::get($id);
        $stage = pipelines::stage($stageid);
        if ((int) $stage->pipelineid !== (int) $deal->pipelineid) {
            throw new \moodle_exception('error_otherpipeline', 'local_leadademy');
        }
        if ((int) $deal->stageid === $stageid) {
            return;
        }
        $status = $stage->outcome ?: self::OPEN;
        $DB->update_record('local_leadademy_deal', (object) ['id' => $id, 'stageid' => $stageid, 'status' => $status,
            'timeclosed' => $stage->outcome ? time() : 0, 'timemodified' => time()]);
        if ($deal->contactid) {
            $data = ['deal' => $deal->name, 'dealid' => $id, 'pipelineid' => (int) $deal->pipelineid,
                'stage' => format_string($stage->name), 'stageid' => $stageid];
            activity::add((int) $deal->contactid, 'dealstage', $data);
            if ($status !== self::OPEN && $status !== $deal->status) {
                activity::add((int) $deal->contactid, 'deal' . $status, $data);
            }
        }
        if ($status === pipelines::WON && $deal->status !== pipelines::WON) {
            self::on_won(self::get($id));
        }
    }

    /**
     * Move a deal to the first won or lost stage of its pipeline.
     *
     * @param int $id
     * @param string $outcome pipelines::WON or LOST.
     */
    public static function close(int $id, string $outcome): void {
        global $DB;
        $deal = self::get($id);
        $stages = $DB->get_records(
            'local_leadademy_stage',
            ['pipelineid' => $deal->pipelineid, 'outcome' => $outcome],
            'sortorder, id',
            'id',
            0,
            1
        );
        if (!$stages) {
            throw new \moodle_exception('error_nooutcomestage', 'local_leadademy');
        }
        self::move($id, (int) reset($stages)->id);
    }

    /**
     * A won deal: enrol the contact in its courses when the pipeline says so.
     *
     * @param stdClass $deal
     */
    private static function on_won(stdClass $deal): void {
        global $DB;
        $pipeline = pipelines::get((int) $deal->pipelineid);
        $contact = $deal->contactid ? contacts::get((int) $deal->contactid, IGNORE_MISSING) : null;
        if (!$pipeline->enrolonwon || !$contact || !$contact->userid) {
            return;
        }
        $plugin = enrol_get_plugin('manual');
        foreach (self::courseids((int) $deal->id) as $courseid) {
            if (is_enrolled(\context_course::instance($courseid), (int) $contact->userid)) {
                // Already in, such as after paying for the course.
                continue;
            }
            $instance = $DB->get_record(
                'enrol',
                ['courseid' => $courseid, 'enrol' => 'manual', 'status' => ENROL_INSTANCE_ENABLED],
                '*',
                IGNORE_MULTIPLE
            );
            if ($instance && $plugin) {
                $plugin->enrol_user($instance, (int) $contact->userid, (int) $instance->roleid);
            }
        }
    }

    /**
     * Delete a deal; its tasks stay, without the deal.
     *
     * @param int $id
     */
    public static function delete(int $id): void {
        global $DB;
        $DB->set_field('local_leadademy_task', 'dealid', 0, ['dealid' => $id]);
        $DB->delete_records('local_leadademy_deal_course', ['dealid' => $id]);
        fields::delete_values(fields::DEAL, $id);
        $DB->delete_records('local_leadademy_deal', ['id' => $id]);
    }

    /**
     * Totals of open deals per stage of a pipeline.
     *
     * @param int $pipelineid
     * @return stdClass[] By stage id: count, value, weighted (value times probability).
     */
    public static function stage_totals(int $pipelineid): array {
        global $DB;
        return $DB->get_records_sql(
            "SELECT s.id, COUNT(d.id) AS count, COALESCE(SUM(d.value), 0) AS value,
                    COALESCE(SUM(d.value), 0) * s.probability / 100 AS weighted
               FROM {local_leadademy_stage} s
          LEFT JOIN {local_leadademy_deal} d ON d.stageid = s.id
              WHERE s.pipelineid = ?
           GROUP BY s.id, s.probability",
            [$pipelineid]
        );
    }

    /**
     * A value with its currency, or the site's default currency.
     *
     * @param stdClass $deal
     * @return string
     */
    public static function format_value(stdClass $deal): string {
        $currency = $deal->currency ?: (string) get_config('local_leadademy', 'currency');
        return trim($currency . ' ' . format_float((float) $deal->value, 2, true, true));
    }
}
