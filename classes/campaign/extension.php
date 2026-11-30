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

namespace local_leadademy\campaign;

use stdClass;

/**
 * Something another plugin adds to campaigns: form fields, a step after the queue is built, the content of each email
 * and a section on the results page.
 *
 * Settings an extension adds to the form are kept in the campaign's options, under the extension's name: form fields
 * named "{name}_{setting}" are stored as options[name][setting].
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class extension {
    /**
     * A short unique name, used as the prefix of form fields and the key of options.
     *
     * @return string
     */
    abstract public function get_name(): string;

    /**
     * Add fields to the campaign form. Name each field "{name}_{setting}".
     *
     * @param \MoodleQuickForm $mform
     * @param stdClass|null $campaign Null for a new campaign.
     */
    public function form_definition(\MoodleQuickForm $mform, ?stdClass $campaign): void {
    }

    /**
     * Check the fields this extension added.
     *
     * @param array $data
     * @return array Errors by field name.
     */
    public function form_validation(array $data): array {
        return [];
    }

    /**
     * Called once the send queue of a campaign is built. Sends may be set to status "held" here, to be sent later
     * by this extension; a variant may be written on each send.
     *
     * @param stdClass $campaign
     */
    public function queued(stdClass $campaign): void {
    }

    /**
     * Change the campaign as one email of it is rendered, for example its subject for a variant.
     *
     * @param stdClass $campaign A copy that may be changed.
     * @param string $variant The variant of this send, '' when none.
     * @return stdClass
     */
    public function prepare(stdClass $campaign, string $variant): stdClass {
        return $campaign;
    }

    /**
     * HTML for the results page of a campaign that has started.
     *
     * @param stdClass $campaign
     * @return string
     */
    public function results(stdClass $campaign): string {
        return '';
    }

    /**
     * The options this extension stored on a campaign.
     *
     * @param stdClass $campaign
     * @return array
     */
    final public function options(stdClass $campaign): array {
        $options = json_decode((string) ($campaign->options ?? ''), true);
        return (array) ($options[$this->get_name()] ?? []);
    }
}
