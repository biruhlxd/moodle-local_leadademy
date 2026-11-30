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
        'index' => ['tab_contacts', 'view'],
        'companies' => ['tab_companies', 'view'],
        'segments' => ['tab_segments', 'view'],
        'lists' => ['tab_lists', 'view'],
        'forms' => ['tab_forms', 'managecontacts'],
        'campaigns' => ['tab_campaigns', 'managecampaigns'],
        'automations' => ['tab_automations', 'manageautomations'],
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
