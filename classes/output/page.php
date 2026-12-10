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

namespace local_leadademy\output;

/**
 * What the Leadademy pages share: access checks, page setup and the tabs.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class page {
    /** @var array Tabs: script => [string, capability]. */
    private const TABS = [
        'dashboard' => ['tab_dashboard', 'view'],
        'index' => ['tab_contacts', 'view'],
        'companies' => ['tab_companies', 'view'],
        'segments' => ['tab_segments', 'view'],
        'lists' => ['tab_lists', 'view'],
        'forms' => ['tab_forms', 'managecontacts'],
        'campaigns' => ['tab_campaigns', 'managecampaigns'],
        'automations' => ['tab_automations', 'manageautomations'],
        'deals' => ['tab_deals', 'managedeals'],
        'tasks' => ['tab_tasks', 'managedeals'],
        'fields' => ['tab_fields', 'managesettings'],
        'import' => ['tab_import', 'managecontacts'],
    ];

    /**
     * Check access and set up the page.
     *
     * @param string $script Such as "index".
     * @param string $capability Such as "view".
     * @param array $params URL parameters.
     * @param string $title Page title after the plugin name; empty for the tab's name.
     */
    public static function setup(string $script, string $capability, array $params = [], string $title = ''): void {
        global $PAGE;
        require_login(null, false);
        $context = \context_system::instance();
        require_capability('local/leadademy:' . $capability, $context);
        $PAGE->set_context($context);
        $PAGE->set_url(new \moodle_url("/local/leadademy/$script.php", $params));
        $PAGE->set_pagelayout('standard');
        $PAGE->set_primary_active_tab('local_leadademy');
        if ($title === '' && isset(self::TABS[$script])) {
            $title = get_string(self::TABS[$script][0], 'local_leadademy');
        }
        $separator = $title !== '' ? \moodle_page::TITLE_SEPARATOR : '';
        $PAGE->set_title(get_string('pluginname', 'local_leadademy') . $separator . $title);
        $PAGE->set_heading(get_string('pluginname', 'local_leadademy'));
    }

    /**
     * The page header with the tabs.
     *
     * @param string $current Script of the current tab.
     * @return string
     */
    public static function header(string $current): string {
        global $OUTPUT;
        $context = \context_system::instance();
        $tabs = [];
        foreach (self::TABS as $script => [$string, $capability]) {
            if (has_capability('local/leadademy:' . $capability, $context)) {
                $tabs[] = new \tabobject(
                    $script,
                    new \moodle_url("/local/leadademy/$script.php"),
                    get_string($string, 'local_leadademy')
                );
            }
        }
        $hook = new \local_leadademy\hook\tabs();
        \core\di::get(\core\hook\manager::class)->dispatch($hook);
        $tabs = array_merge($tabs, $hook->get_tabs());
        return $OUTPUT->header() . $OUTPUT->tabtree($tabs, $current);
    }

    /**
     * A date, or a dash for none.
     *
     * @param int $time
     * @return string
     */
    public static function date(int $time): string {
        return $time ? userdate($time, get_string('strftimedatetimeshort', 'langconfig')) : '-';
    }

    /**
     * Staff who can look after contacts, for an owner menu.
     *
     * @return string[] Names keyed by user id, with "none" first.
     */
    public static function owner_menu(): array {
        $users = get_users_by_capability(
            \context_system::instance(),
            'local/leadademy:managecontacts',
            'u.id, ' . implode(', ', \core_user\fields::get_name_fields(true))
        );
        $users += get_admins();
        $menu = [];
        foreach ($users as $user) {
            $menu[$user->id] = fullname($user);
        }
        \core_collator::asort($menu);
        return [0 => get_string('none')] + $menu;
    }

    /**
     * A table of tasks with links to mark them done, edit and delete them.
     *
     * @param \stdClass[] $tasks From tasks::search().
     * @param \moodle_url $returnurl Where the links come back to.
     * @param bool $compact A plain list (title, due date and the done link), for narrow columns.
     * @return string
     */
    public static function task_list(array $tasks, \moodle_url $returnurl, bool $compact = false): string {
        global $OUTPUT;
        $str = fn($id) => get_string($id, 'local_leadademy');
        $tasksurl = new \moodle_url('/local/leadademy/tasks.php', ['returnurl' => $returnurl->out_as_local_url(false)]);
        $types = \local_leadademy\tasks::type_options();
        $rows = [];
        foreach ($tasks as $task) {
            $done = (bool) $task->timedone;
            $rows[] = [
                'type' => $types[$task->type] ?? '',
                'title' => $task->title,
                'notes' => $task->notes ? shorten_text($task->notes, 120) : '',
                'done' => $done,
                'due' => $task->duedate ? userdate($task->duedate, get_string('strftimedatetimeshort', 'langconfig')) : '-',
                'overdue' => !$done && $task->duedate && $task->duedate < time(),
                'toggle' => $OUTPUT->action_icon(
                    new \moodle_url($tasksurl, ['action' => $done ? 'undo' : 'done', 'id' => $task->id, 'sesskey' => sesskey()]),
                    new \pix_icon($done ? 'i/checkedcircle' : 'i/uncheckedcircle', $str($done ? 'markopen' : 'markdone'))
                ),
                'editurl' => (new \moodle_url($tasksurl, ['action' => 'edit', 'id' => $task->id]))->out(false),
                'contacturl' => $task->contactid
                    ? (new \moodle_url('/local/leadademy/contact.php', ['id' => $task->contactid]))->out(false) : '',
                'contactname' => $task->contactid ? \local_leadademy\contacts::name($task) : '',
                'dealurl' => $task->dealid
                    ? (new \moodle_url('/local/leadademy/deal.php', ['id' => $task->dealid]))->out(false) : '',
                'dealname' => $task->dealid ? format_string((string) $task->dealname) : '',
                'assignee' => self::user_name((int) $task->assigneeid),
                'actions' => $compact ? '' : self::actions(
                    new \moodle_url($tasksurl, ['action' => 'edit', 'id' => $task->id]),
                    new \moodle_url($tasksurl, ['action' => 'delete', 'id' => $task->id]),
                    $str('deletetaskconfirm')
                ),
            ];
        }
        return $OUTPUT->render_from_template('local_leadademy/tasklist', ['compact' => $compact, 'tasks' => $rows]);
    }

    /**
     * Edit and delete icons for a row.
     *
     * @param \moodle_url|null $editurl
     * @param \moodle_url|null $deleteurl Gets the session key added.
     * @param string $confirm Question to confirm the delete with; empty for none.
     * @return string
     */
    public static function actions(?\moodle_url $editurl, ?\moodle_url $deleteurl, string $confirm = ''): string {
        global $OUTPUT;
        $html = '';
        if ($editurl) {
            $html .= $OUTPUT->action_icon($editurl, new \pix_icon('t/edit', get_string('edit')));
        }
        if ($deleteurl) {
            $html .= $OUTPUT->action_icon(
                new \moodle_url($deleteurl, ['sesskey' => sesskey()]),
                new \pix_icon('t/delete', get_string('delete')),
                $confirm !== '' ? new \confirm_action($confirm) : null
            );
        }
        return $html;
    }

    /**
     * Mark the values of the details template: the last link of a list, and empty values.
     *
     * @param array[] $details Each with label and text (with url), links or html.
     * @return array[]
     */
    public static function details(array $details): array {
        foreach ($details as &$detail) {
            $detail += ['text' => '', 'url' => '', 'links' => [], 'html' => '', 'badges' => []];
            if (!empty($detail['links'])) {
                $detail['links'][count($detail['links']) - 1]['last'] = true;
            }
            $detail['empty'] = $detail['text'] === '' && !$detail['links'] && $detail['html'] === '' && !$detail['badges'];
        }
        return array_values($details);
    }

    /**
     * Menu options for a select in a template.
     *
     * @param array $menu Labels keyed by value.
     * @param mixed $selected The value to select.
     * @return array[] Each with value, label and selected.
     */
    public static function options(array $menu, $selected): array {
        $options = [];
        foreach ($menu as $value => $label) {
            $options[] = ['value' => $value, 'label' => $label, 'selected' => (string) $value === (string) $selected];
        }
        return $options;
    }

    /**
     * The name of a user, or a dash.
     *
     * @param int $userid
     * @return string
     */
    public static function user_name(int $userid): string {
        $user = $userid ? \core_user::get_user($userid) : null;
        return $user && !$user->deleted ? fullname($user) : '-';
    }
}
