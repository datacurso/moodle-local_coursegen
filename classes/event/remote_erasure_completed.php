<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_coursegen\event;

/**
 * Event fired when an erasure asked of the Datacurso course service was confirmed and verified.
 *
 * It is the receipt of the erasure in the standard log: the person is the related user, and the
 * other data holds the status and the counts (requested, erased, remaining after verifying),
 * never content of the person. Mindfree, LCG-PRIV-005.
 *
 * @package    local_coursegen
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class remote_erasure_completed extends \core\event\base {
    /**
     * Init method.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'd';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->context = \context_system::instance();
    }

    /**
     * Returns localised general event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_remote_erasure_completed', 'local_coursegen');
    }

    /**
     * Returns non-localised description of what happened.
     *
     * @return string
     */
    public function get_description() {
        $user = $this->relateduserid ?? 0;
        $erased = (int)($this->other['erased'] ?? 0);
        $remaining = (int)($this->other['remaining'] ?? 0);
        return "The data of the user with id '$user' was erased at the Datacurso course service and verified: "
            . "$erased threads erased, $remaining entries left.";
    }

    /**
     * This event stores no restorable ids.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
