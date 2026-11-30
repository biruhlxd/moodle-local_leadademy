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

use local_leadademy\output\page;
use local_leadademy\tasks;

/**
 * A task.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class task_form extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $str = fn($id) => get_string($id, 'local_leadademy');
        foreach (['id', 'contactid', 'dealid'] as $name) {
            $mform->addElement('hidden', $name);
            $mform->setType($name, PARAM_INT);
        }
        $mform->addElement('hidden', 'action', 'edit');
        $mform->setType('action', PARAM_ALPHA);
        $mform->addElement('hidden', 'returnurl');
        $mform->setType('returnurl', PARAM_LOCALURL);

        $mform->addElement('text', 'title', $str('tasktitle'), ['size' => 40]);
        $mform->setType('title', PARAM_TEXT);
        $mform->addRule('title', null, 'required', null, 'client');
        $mform->addRule('title', null, 'maxlength', 255, 'client');
        $mform->addElement('select', 'type', $str('tasktype'), tasks::type_options());
        $mform->addElement('select', 'assigneeid', $str('assignee'), page::owner_menu());
        $mform->addElement('date_time_selector', 'duedate', $str('duedate'), ['optional' => true]);
        $mform->addElement('textarea', 'notes', $str('tasknotes'), ['rows' => 3, 'cols' => 50]);
        $mform->setType('notes', PARAM_TEXT);
        $this->add_action_buttons();
    }
}
