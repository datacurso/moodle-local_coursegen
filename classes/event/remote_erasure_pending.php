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
 * Event fired when an erasure asked of the Datacurso course service did not happen or could not be proven.
 *
 * The task stays queued until a later attempt succeeds. The event is the audit record: the person
 * is the related user, and the other data holds only the reason, the status and the counts
 * (requested, erased, remaining after verifying), never content of the person.
 *
 * @package    local_coursegen
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class remote_erasure_pending extends \core\event\base {
    /**
     * Init method.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->context = \context_system::instance();
    }

    /**
     * Returns localised general event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_remote_erasure_pending', 'local_coursegen');
    }

    /**
     * Returns non-localised description of what happened.
     *
     * @return string
     */
    public function get_description() {
        $reason = $this->other['reason'] ?? '';
        $user = $this->relateduserid ?? 0;
        return "The erasure at the Datacurso course service of the data of the user with id '$user' is pending "
            . "(reason '$reason'). The data may still be kept by the service.";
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
