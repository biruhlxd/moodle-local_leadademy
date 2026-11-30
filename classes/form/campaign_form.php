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

use local_leadademy\campaigns;
use local_leadademy\lists;
use local_leadademy\segments;
use local_leadademy\templates;

/**
 * Write a campaign: name, audience, subject and body.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class campaign_form extends \moodleform {
    /**
     * Form definition. Custom data: id (0 for a new campaign).
     */
    protected function definition(): void {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('text', 'name', get_string('campaignname', 'local_leadademy'), ['size' => 50]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', null, 'maxlength', 255, 'client');
        $mform->addHelpButton('name', 'campaignname', 'local_leadademy');

        $mform->addElement('header', 'audiencehdr', get_string('audience', 'local_leadademy'));
        $mform->setExpanded('audiencehdr');
        $mform->addElement(
            'autocomplete',
            'listids',
            get_string('campaignlists', 'local_leadademy'),
            lists::menu(),
            ['multiple' => true]
        );
        $mform->addElement(
            'select',
            'segmentid',
            get_string('campaignsegment', 'local_leadademy'),
            [0 => get_string('none')] + array_map('format_string', segments::menu())
        );
        $mform->addHelpButton('segmentid', 'campaignsegment', 'local_leadademy');

        $mform->addElement('header', 'contenthdr', get_string('content', 'local_leadademy'));
        $mform->setExpanded('contenthdr');
        if (empty($this->_customdata['id']) && ($menu = templates::menu())) {
            $mform->addElement(
                'select',
                'templateid',
                get_string('starttemplate', 'local_leadademy'),
                [0 => get_string('none')] + array_map('format_string', $menu)
            );
            $mform->addHelpButton('templateid', 'starttemplate', 'local_leadademy');
        }
        $mform->addElement('text', 'subject', get_string('subject', 'local_leadademy'), ['size' => 60]);
        $mform->setType('subject', PARAM_TEXT);
        $mform->addRule('subject', null, 'maxlength', 255, 'client');
        $mform->addElement(
            'editor',
            'body_editor',
            get_string('body', 'local_leadademy'),
            ['rows' => 20],
            ['maxfiles' => 0, 'noclean' => true, 'context' => \context_system::instance()]
        );
        $mform->setType('body_editor', PARAM_RAW);
        $mform->addElement('static', 'placeholders', '', get_string('placeholders', 'local_leadademy'));

        $campaign = !empty($this->_customdata['id']) ? campaigns::get((int) $this->_customdata['id']) : null;
        foreach (campaigns::extensions() as $extension) {
            $extension->form_definition($mform, $campaign);
            if ($campaign) {
                foreach ($extension->options($campaign) as $setting => $value) {
                    $mform->setDefault($extension->get_name() . '_' . $setting, $value);
                }
            }
        }

        $this->add_action_buttons();
    }

    /**
     * An audience, and a subject unless a template gives one.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (empty($data['listids']) && empty($data['segmentid'])) {
            $errors['listids'] = get_string('audiencerequired', 'local_leadademy');
        }
        if (trim($data['subject']) === '' && empty($data['templateid'])) {
            $errors['subject'] = get_string('required');
        }
        foreach (campaigns::extensions() as $extension) {
            $errors += $extension->form_validation($data);
        }
        return $errors;
    }
}
