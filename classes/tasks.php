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
 * Follow-up tasks for staff, about a contact or a deal, and the daily digest of tasks due.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class tasks {
    /** @var string[] Task types; each has a string tasktype_<type>. */
    public const TYPES = ['todo', 'call', 'email', 'meeting'];

    /**
     * A task by id.
     *
     * @param int $id
     * @param int $strictness
     * @return stdClass|null
     */
    public static function get(int $id, int $strictness = MUST_EXIST): ?stdClass {
        global $DB;
        return $DB->get_record('local_leadademy_task', ['id' => $id], '*', $strictness) ?: null;
    }

    /**
     * Task types for a menu.
     *
     * @return string[]
     */
    public static function type_options(): array {
        $options = [];
        foreach (self::TYPES as $type) {
            $options[$type] = get_string('tasktype_' . $type, 'local_leadademy');
        }
        return $options;
    }

    /**
     * Tasks matching filters, open ones by due date first, with contact and deal names.
     *
     * @param array $filters assigneeid, contactid, dealid, show (open, overdue, done or all).
     * @param int $limit
     * @return stdClass[]
     */
    public static function search(array $filters, int $limit = 200): array {
        global $DB, $USER;
        // Tasks about contacts the user does not see are left out, unless they are the user's own.
        [$accesssql, $params] = access::sql('c');
        $where = ["(c.id IS NULL OR t.assigneeid = :accessme OR $accesssql)"];
        $params['accessme'] = $USER->id;
        foreach (['assigneeid', 'contactid', 'dealid'] as $field) {
            if (!empty($filters[$field])) {
                $where[] = "t.$field = :$field";
                $params[$field] = (int) $filters[$field];
            }
        }
        switch ($filters['show'] ?? 'open') {
            case 'open':
                $where[] = 't.timedone = 0';
                break;
            case 'overdue':
                $where[] = 't.timedone = 0 AND t.duedate > 0 AND t.duedate < :now';
                $params['now'] = time();
                break;
            case 'done':
                $where[] = 't.timedone > 0';
                break;
        }
        return $DB->get_records_sql(
            "SELECT t.*, c.email, c.firstname, c.lastname, d.name AS dealname
               FROM {local_leadademy_task} t
          LEFT JOIN {local_leadademy_contact} c ON c.id = t.contactid
          LEFT JOIN {local_leadademy_deal} d ON d.id = t.dealid
              WHERE " . implode(' AND ', $where) . "
           ORDER BY CASE WHEN t.timedone > 0 THEN 1 ELSE 0 END, CASE WHEN t.duedate = 0 THEN 1 ELSE 0 END, t.duedate,
                    t.timedone DESC, t.id",
            $params,
            0,
            $limit
        );
    }

    /**
     * Create or change a task.
     *
     * @param stdClass $data id, title, type, contactid, dealid, assigneeid, duedate, notes.
     * @return int
     */
    public static function save(stdClass $data): int {
        global $DB, $USER;
        $record = (object) [
            'title' => trim($data->title),
            'type' => in_array($data->type ?? '', self::TYPES, true) ? $data->type : 'todo',
            'contactid' => (int) ($data->contactid ?? 0),
            'dealid' => (int) ($data->dealid ?? 0),
            'assigneeid' => (int) ($data->assigneeid ?? 0),
            'duedate' => (int) ($data->duedate ?? 0),
            'notes' => trim((string) ($data->notes ?? '')),
            'timemodified' => time(),
            'usermodified' => $USER->id ?? 0,
        ];
        if ($record->dealid && !$record->contactid) {
            $record->contactid = (int) $DB->get_field('local_leadademy_deal', 'contactid', ['id' => $record->dealid]);
        }
        if (!empty($data->id)) {
            $record->id = (int) $data->id;
            $DB->update_record('local_leadademy_task', $record);
            return $record->id;
        }
        $record->timecreated = $record->timemodified;
        return $DB->insert_record('local_leadademy_task', $record);
    }

    /**
     * Mark a task done, or open again.
     *
     * @param int $id
     * @param bool $done
     */
    public static function set_done(int $id, bool $done = true): void {
        global $DB;
        $task = self::get($id);
        if ((bool) $task->timedone === $done) {
            return;
        }
        $DB->update_record('local_leadademy_task', (object) ['id' => $id, 'timedone' => $done ? time() : 0,
            'timemodified' => time()]);
        if ($done && $task->contactid) {
            activity::add((int) $task->contactid, 'taskdone', ['task' => $task->title,
                'type' => get_string('tasktype_' . $task->type, 'local_leadademy')]);
        }
    }

    /**
     * Delete a task.
     *
     * @param int $id
     */
    public static function delete(int $id): void {
        global $DB;
        $DB->delete_records('local_leadademy_task', ['id' => $id]);
    }

    /**
     * Send each assignee a message listing their open tasks due by the end of today.
     *
     * @return int How many messages were sent.
     */
    public static function send_digests(): int {
        global $DB;
        $endofday = usergetmidnight(time()) + DAYSECS;
        $rows = $DB->get_records_sql(
            "SELECT t.*
               FROM {local_leadademy_task} t
               JOIN {user} u ON u.id = t.assigneeid AND u.deleted = 0 AND u.suspended = 0
              WHERE t.timedone = 0 AND t.duedate > 0 AND t.duedate < ?
           ORDER BY t.assigneeid, t.duedate",
            [$endofday]
        );
        $byuser = [];
        foreach ($rows as $task) {
            $byuser[$task->assigneeid][] = $task;
        }
        // Lines from other plugins, such as meetings, also for users without tasks.
        $hook = new \local_leadademy\hook\digest(usergetmidnight(time()), $endofday);
        \core\di::get(\core\hook\manager::class)->dispatch($hook);
        $extra = $hook->get_lines();
        foreach (array_keys($extra) as $userid) {
            $byuser[$userid] ??= [];
        }
        $sent = 0;
        $url = new \moodle_url('/local/leadademy/tasks.php');
        foreach ($byuser as $userid => $list) {
            $lines = [];
            foreach ($list as $task) {
                $overdue = $task->duedate < usergetmidnight(time()) ? ' (' . get_string('overdue', 'local_leadademy') . ')' : '';
                $lines[] = '- ' . $task->title . ' · ' . userdate($task->duedate, get_string('strftimedatefullshort', 'langconfig'))
                    . $overdue;
            }
            $more = $extra[$userid] ?? [];
            usort($more, fn($a, $b) => $a[0] <=> $b[0]);
            foreach ($more as [, $text]) {
                $lines[] = '- ' . $text;
            }
            $message = new \core\message\message();
            $message->component = 'local_leadademy';
            $message->name = 'taskdigest';
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $userid;
            $message->subject = get_string('digestsubject', 'local_leadademy', count($lines));
            $message->fullmessage = implode("\n", $lines) . "\n\n" . $url->out(false);
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = \html_writer::alist(array_map(fn($l) => s(substr($l, 2)), $lines))
                . \html_writer::link($url, get_string('mytasks', 'local_leadademy'));
            $message->smallmessage = $message->subject;
            $message->notification = 1;
            $message->contexturl = $url->out(false);
            $message->contexturlname = get_string('mytasks', 'local_leadademy');
            if (message_send($message)) {
                $sent++;
            }
        }
        return $sent;
    }
}
