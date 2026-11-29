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

/**
 * What a contact changes on their preference page.
 *
 * The page shows only lists the contact is or was on, so internal lists stay private.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class preferences {
    /**
     * Lists to show on the page.
     *
     * @param int $contactid
     * @return \stdClass[] Keyed by list id, with name and subscribed (bool).
     */
    public static function lists(int $contactid): array {
        $result = [];
        foreach (lists::for_contact($contactid) as $listid => $list) {
            $result[$listid] = (object) ['name' => $list->name, 'subscribed' => $list->status === lists::SUBSCRIBED];
        }
        return $result;
    }

    /**
     * Keep the contact on exactly the ticked lists.
     *
     * @param int $contactid
     * @param int[] $listids Ticked lists; others the contact is on are left.
     */
    public static function save(int $contactid, array $listids): void {
        $wanted = array_flip($listids);
        foreach (self::lists($contactid) as $listid => $list) {
            if (isset($wanted[$listid]) && !$list->subscribed) {
                lists::subscribe($contactid, $listid, true);
            } else if (!isset($wanted[$listid]) && $list->subscribed) {
                lists::unsubscribe($contactid, $listid);
            }
        }
        $any = (bool) array_filter(array_column(self::lists($contactid), 'subscribed'));
        if ($any && !consent::granted($contactid)) {
            consent::record($contactid, consent::GRANTED, 'prefs');
        } else if (!$any && consent::granted($contactid)) {
            consent::record($contactid, consent::WITHDRAWN, 'prefs');
        }
    }

    /**
     * Take the contact off every list and withdraw their consent.
     *
     * @param int $contactid
     * @param string $source Recorded with the withdrawn consent, such as prefs or campaign:3.
     */
    public static function unsubscribe_all(int $contactid, string $source = 'prefs'): void {
        foreach (self::lists($contactid) as $listid => $list) {
            lists::unsubscribe($contactid, $listid);
        }
        $current = consent::current($contactid);
        if (!$current || $current->status !== consent::WITHDRAWN) {
            consent::record($contactid, consent::WITHDRAWN, $source);
        }
    }
}
