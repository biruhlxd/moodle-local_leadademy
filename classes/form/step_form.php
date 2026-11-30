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

namespace local_leadademy\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

use local_leadademy\automations;
use local_leadademy\contacts;
use local_leadademy\fields;
use local_leadademy\output\page;
use local_leadademy\pipelines;
use local_leadademy\tasks;
use local_leadademy\templates;

/**
 * The settings of one automation step.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class step_form extends \moodleform {
    /** @var array Config keys each built-in step keeps. */
    private const KEYS = [
        'wait' => ['until', 'amount', 'unit', 'cond', 'not', 'value', 'timeout', 'date'],
        'condition' => ['cond', 'not', 'value'],
        'notifyowner' => ['text'],
        'message' => ['subject', 'text'],
        'addtag' => ['id'],
        'removetag' => ['id'],
        'subscribe' => ['id'],
        'unsubscribe' => ['id'],
        'setfield' => ['id', 'value'],
        'setstatus' => ['value'],
        'setowner' => ['id'],
        'setprofile' => ['field', 'value'],
        'createtask' => ['title', 'tasktype', 'days', 'id'],
        'createdeal' => ['id', 'name', 'value'],
        'movedeal' => ['id'],
        'createaccount' => [],
        'enrol' => ['id', 'roleid', 'timestart'],
        'unenrol' => ['id'],
        'cohort' => ['id'],
        'group' => ['id'],
        'startautomation' => ['id'],
    ];

    /**
     * Form definition. Custom data: type, automationid, isnew.
     */
    protected function definition(): void {
        global $DB;
        $mform = $this->_form;
        $type = $this->_customdata['type'];
        $str = fn($id) => get_string($id, 'local_leadademy');
        // The automation id is not called id: steps keep what they act on in an element named id.
        $hidden = ['automationid' => PARAM_INT, 'stepid' => PARAM_INT, 'type' => PARAM_ALPHANUMEXT, 'action' => PARAM_ALPHA,
            'parentid' => PARAM_INT, 'branch' => PARAM_ALPHANUM];
        foreach ($hidden as $name => $param) {
            $mform->addElement('hidden', $name);
            $mform->setType($name, $param);
        }
        $mform->addElement('header', 'stephdr', automations::step_menu()[$type] ?? s($type));

        switch ($type) {
            case 'wait':
                // Stored as until: 0 for a time, 1 for a condition (as before), date for a date and time.
                $mform->addElement('select', 'until', $str('waitmode'), [0 => $str('waitmode_for'),
                    1 => $str('waitmode_condition'), 'date' => $str('waitmode_date')]);
                $mform->addElement('group', 'forrow', $str('waitfor'), [
                    $mform->createElement('text', 'amount', '', ['size' => 4]),
                    $mform->createElement('select', 'unit', '', [MINSECS => get_string('minutes'),
                        HOURSECS => get_string('hours'), DAYSECS => get_string('days')]),
                ], ' ', false);
                $mform->setType('amount', PARAM_INT);
                $mform->setDefault('amount', 1);
                $mform->setDefault('unit', DAYSECS);
                $mform->hideIf('forrow', 'until', 'in', ['1', 'date']);
                $this->add_condition($mform);
                $mform->hideIf('condrow', 'until', 'in', ['0', 'date']);
                $mform->addElement('text', 'timeout', $str('waittimeout'), ['size' => 4]);
                $mform->setType('timeout', PARAM_INT);
                $mform->setDefault('timeout', 7);
                $mform->hideIf('timeout', 'until', 'in', ['0', 'date']);
                $mform->addElement('date_time_selector', 'date', $str('waitdate'));
                $mform->setDefault('date', usergetmidnight(time()) + 8 * DAYSECS + 9 * HOURSECS);
                $mform->hideIf('date', 'until', 'neq', 'date');
                $mform->addElement('static', 'datehelp', '', $str('waitdate_help'));
                $mform->hideIf('datehelp', 'until', 'neq', 'date');
                break;
            case 'condition':
                $this->add_condition($mform);
                $mform->addElement('static', 'condhelp', '', $str('step_condition_help'));
                break;
            case 'email':
                if (!empty($this->_customdata['isnew']) && ($templates = templates::menu())) {
                    $mform->addElement('select', 'templateid', $str('starttemplate'), [0 => get_string('none')] + $templates);
                    $mform->addElement('static', 'templatehelp', '', $str('starttemplate_help'));
                }
                $mform->addElement('text', 'subject', $str('subject'), ['size' => 60]);
                $mform->setType('subject', PARAM_TEXT);
                $mform->addElement('static', 'placeholders', '', $str('placeholders'));
                $mform->addElement('editor', 'body_editor', $str('body'), ['rows' => 15], ['maxfiles' => 0,
                    'noclean' => true]);
                $mform->setType('body_editor', PARAM_RAW);
                $mform->addElement('static', 'emailhelp', '', $str('step_email_help'));
                break;
            case 'notifyowner':
                $mform->addElement('textarea', 'text', $str('notifytext'), ['rows' => 4, 'cols' => 60]);
                $mform->setType('text', PARAM_TEXT);
                break;
            case 'message':
                $mform->addElement('text', 'subject', $str('subject'), ['size' => 60]);
                $mform->setType('subject', PARAM_TEXT);
                $mform->addRule('subject', null, 'required', null, 'client');
                $mform->addElement('textarea', 'text', $str('messagetext'), ['rows' => 6, 'cols' => 60]);
                $mform->setType('text', PARAM_TEXT);
                $mform->addRule('text', null, 'required', null, 'client');
                break;
            case 'addtag':
            case 'removetag':
                $tags = [0 => get_string('choosedots')] + automations::object_menu('tag', false);
                $mform->addElement('select', 'id', $str('tag'), $tags);
                if ($type === 'addtag') {
                    $mform->addElement('text', 'newtag', $str('newtag'), ['size' => 20]);
                    $mform->setType('newtag', PARAM_TEXT);
                }
                break;
            case 'subscribe':
            case 'unsubscribe':
                $mform->addElement('select', 'id', $str('list'), automations::object_menu('list', false));
                $mform->addRule('id', null, 'required', null, 'client');
                break;
            case 'setfield':
                $menu = [];
                foreach (fields::definitions(fields::CONTACT) as $field) {
                    $menu[$field->id] = format_string($field->name);
                }
                $mform->addElement('select', 'id', $str('field'), $menu);
                $mform->addRule('id', null, 'required', null, 'client');
                $mform->addElement('text', 'value', $str('fieldvalue'), ['size' => 30]);
                $mform->setType('value', PARAM_TEXT);
                break;
            case 'setstatus':
                $mform->addElement('select', 'value', get_string('status', 'local_leadademy'), contacts::status_options());
                break;
            case 'setowner':
                $mform->addElement('select', 'id', $str('owner'), page::owner_menu());
                break;
            case 'setprofile':
                $mform->addElement('select', 'field', $str('profilefield'), automations::profile_fields());
                $mform->addElement('text', 'value', $str('fieldvalue'), ['size' => 30]);
                $mform->setType('value', PARAM_TEXT);
                $mform->addElement('static', 'profilehelp', '', $str('step_setprofile_help'));
                break;
            case 'createtask':
                $mform->addElement('text', 'title', $str('tasktitle'), ['size' => 40]);
                $mform->setType('title', PARAM_TEXT);
                $mform->addRule('title', null, 'required', null, 'client');
                $mform->addElement('select', 'tasktype', $str('tasktype'), tasks::type_options());
                $mform->addElement('text', 'days', $str('taskdueindays'), ['size' => 4]);
                $mform->setType('days', PARAM_INT);
                $mform->setDefault('days', 1);
                $mform->addElement('select', 'id', $str('assignee'), [0 => $str('contactowner')]
                    + array_slice(page::owner_menu(), 1, null, true));
                break;
            case 'createdeal':
            case 'movedeal':
                $mform->addElement('select', 'id', $str('stage'), pipelines::stage_flat_menu());
                $mform->addRule('id', null, 'required', null, 'client');
                if ($type === 'createdeal') {
                    $mform->addElement('text', 'name', get_string('name'), ['size' => 40]);
                    $mform->setType('name', PARAM_TEXT);
                    $mform->setDefault('name', '{firstname} {lastname}');
                    $mform->addElement('text', 'value', $str('dealvalue'), ['size' => 10]);
                    $mform->setType('value', PARAM_FLOAT);
                    $mform->setDefault('value', 0);
                }
                $mform->addElement('static', 'dealhelp', '', $str('step_' . $type . '_help'));
                break;
            case 'createaccount':
                $mform->addElement('static', 'createhelp', '', $str('step_createaccount_help'));
                break;
            case 'enrol':
            case 'unenrol':
                $mform->addElement('select', 'id', get_string('course'), automations::object_menu('course', false));
                $mform->addRule('id', null, 'required', null, 'client');
                if ($type === 'enrol') {
                    $roles = role_fix_names(get_roles_for_contextlevels(CONTEXT_COURSE) ?
                        $DB->get_records_list('role', 'id', get_roles_for_contextlevels(CONTEXT_COURSE), 'sortorder') : []);
                    $menu = [0 => $str('defaultrole')];
                    foreach ($roles as $role) {
                        $menu[$role->id] = $role->localname;
                    }
                    $mform->addElement('select', 'roleid', get_string('role'), $menu);
                    $mform->addElement('date_time_selector', 'timestart', $str('enrolstart'), ['optional' => true]);
                    $mform->addElement('static', 'enrolstarthelp', '', $str('enrolstart_help'));
                }
                $mform->addElement('static', 'enrolhelp', '', $str('step_enrol_help'));
                break;
            case 'cohort':
                $mform->addElement('select', 'id', get_string('cohort', 'cohort'), array_map(
                    'format_string',
                    $DB->get_records_menu('cohort', null, 'name', 'id, name')
                ));
                $mform->addRule('id', null, 'required', null, 'client');
                break;
            case 'group':
                $menu = [];
                $groups = $DB->get_records_sql(
                    "SELECT g.id, g.name, c.fullname FROM {groups} g JOIN {course} c ON c.id = g.courseid
                  ORDER BY c.fullname, g.name",
                    [],
                    0,
                    1000
                );
                foreach ($groups as $group) {
                    $menu[$group->id] = format_string($group->fullname) . ': ' . format_string($group->name);
                }
                $mform->addElement('select', 'id', get_string('group'), $menu);
                $mform->addRule('id', null, 'required', null, 'client');
                $mform->addElement('static', 'grouphelp', '', $str('step_group_help'));
                break;
            case 'startautomation':
                $menu = automations::object_menu('automation', false);
                unset($menu[$this->_customdata['automationid']]);
                $mform->addElement('select', 'id', $str('automation'), $menu);
                $mform->addRule('id', null, 'required', null, 'client');
                break;
            default:
                if ($action = automations::extra_action($type)) {
                    $action->add_config($mform);
                }
        }
        $this->add_action_buttons();
    }

    /**
     * Add one condition row.
     *
     * @param \MoodleQuickForm $mform
     */
    private function add_condition(\MoodleQuickForm $mform): void {
        $mform->addElement(
            'group',
            'condrow',
            get_string('condition', 'local_leadademy'),
            automation_form::condition_elements($mform, ''),
            ' ',
            false
        );
        $mform->setType('value', PARAM_TEXT);
    }

    /**
     * Validation.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $type = $this->_customdata['type'];
        $needscondition = $type === 'condition' || ($type === 'wait' && (string) ($data['until'] ?? '') === '1');
        if ($needscondition && empty($data['cond'])) {
            $errors['condrow'] = get_string('required');
        }
        if ($type === 'wait' && empty($data['until']) && (int) $data['amount'] < 1) {
            // Only waiting for a time needs an amount; until is 0 for that.
            $errors['forrow'] = get_string('error_days', 'local_leadademy');
        }
        if ($type === 'email') {
            $template = (int) ($data['templateid'] ?? 0);
            if (!$template && trim($data['subject']) === '') {
                $errors['subject'] = get_string('required');
            }
            if (!$template && trim(strip_tags($data['body_editor']['text'] ?? '')) === '') {
                $errors['body_editor'] = get_string('required');
            }
        }
        if (in_array($type, ['addtag', 'removetag'], true) && empty($data['id']) && trim($data['newtag'] ?? '') === '') {
            $errors['id'] = get_string('required');
        }
        return $errors;
    }

    /**
     * The step's config from submitted data.
     *
     * @param string $type
     * @param \stdClass $data
     * @return array
     */
    public static function config_from(string $type, \stdClass $data): array {
        $keys = self::KEYS[$type] ?? null;
        $all = (array) $data;
        if ($keys === null) {
            // A step from another plugin keeps what its form sent.
            $form = ['automationid', 'stepid', 'type', 'action', 'parentid', 'branch', 'submitbutton'];
            return array_diff_key($all, array_flip($form));
        }
        $config = [];
        foreach ($keys as $key) {
            if (array_key_exists($key, $all)) {
                $config[$key] = is_string($all[$key]) ? trim($all[$key]) : $all[$key];
            }
        }
        return $config;
    }
}
