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

namespace mod_hotspot\search;

use mod_hotspot\local\activity;

/**
 * Pins of teachers in the global search. Texts behind a question are not part of it.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pin extends \core_search\base_mod {
    /**
     * Pins that have changed.
     *
     * @param int $modifiedfrom
     * @param \context|null $context
     * @return \moodle_recordset|null
     */
    public function get_document_recordset($modifiedfrom = 0, ?\context $context = null) {
        global $DB;
        [$join, $params] = $this->get_context_restriction_sql($context, 'hotspot', 'h');
        if ($join === null) {
            return null;
        }
        return $DB->get_recordset_sql(
            "SELECT p.*, h.course
               FROM {hotspot_pins} p
               JOIN {hotspot} h ON h.id = p.hotspotid
              $join
              WHERE p.userid = 0 AND p.timemodified >= ?
           ORDER BY p.timemodified, p.id",
            array_merge($params, [$modifiedfrom])
        );
    }

    /**
     * Entry for a pin.
     *
     * @param \stdClass $record
     * @param array $options
     * @return \core_search\document|false
     */
    public function get_document($record, $options = []) {
        try {
            $cm = $this->get_cm('hotspot', $record->hotspotid, $record->course);
            $context = \core\context\module::instance($cm->id);
        } catch (\dml_missing_record_exception $e) {
            return false;
        }
        $document = \core_search\document_factory::instance($record->id, $this->componentname, $this->areaname);
        $content = $record->microcheck ? '' : content_to_text((string) $record->content, $record->contentformat);
        $document->set('title', content_to_text($record->title, FORMAT_PLAIN));
        $document->set('content', $content);
        $document->set('contextid', $context->id);
        $document->set('courseid', $record->course);
        $document->set('owneruserid', \core_search\manager::NO_OWNER_ID);
        $document->set('modified', $record->timemodified);
        if (isset($options['lastindexedtime']) && $options['lastindexedtime'] < $record->timecreated) {
            $document->set_is_new(true);
        }
        return $document;
    }

    /**
     * Whether the current person may see a pin.
     *
     * @param int $id
     * @return int
     */
    public function check_access($id) {
        global $DB;
        $pin = $DB->get_record('hotspot_pins', ['id' => $id, 'userid' => 0]);
        if (!$pin) {
            return \core_search\manager::ACCESS_DELETED;
        }
        try {
            $cm = $this->get_cm('hotspot', $pin->hotspotid, (int) $DB->get_field('hotspot', 'course', ['id' => $pin->hotspotid]));
        } catch (\dml_missing_record_exception $e) {
            return \core_search\manager::ACCESS_DELETED;
        }
        $activity = activity::from_cmid((int) $cm->id);
        $allowed = $cm->uservisible && $activity->can('view') && $activity->shows_pins();
        return $allowed ? \core_search\manager::ACCESS_GRANTED : \core_search\manager::ACCESS_DENIED;
    }

    /**
     * Address of a pin.
     *
     * @param \core_search\document $document
     * @return \moodle_url
     */
    public function get_doc_url(\core_search\document $document) {
        $url = $this->get_context_url($document);
        $url->set_anchor('pin=' . $document->get('itemid'));
        return $url;
    }

    /**
     * Address of the activity.
     *
     * @param \core_search\document $document
     * @return \moodle_url
     */
    public function get_context_url(\core_search\document $document) {
        $context = \core\context::instance_by_id($document->get('contextid'));
        return new \core\url('/mod/hotspot/view.php', ['id' => $context->instanceid]);
    }
}
