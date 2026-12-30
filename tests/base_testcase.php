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

namespace mod_hotspot;

use mod_hotspot\local\activity;

/**
 * Shared set-up of the tests.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base_testcase extends \advanced_testcase {
    /** @var \stdClass */
    protected \stdClass $course;

    /** @var \mod_hotspot_generator */
    protected \mod_hotspot_generator $generator;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_hotspot');
    }

    /**
     * Creates an activity.
     *
     * @param array $settings
     * @return activity
     */
    protected function activity(array $settings = []): activity {
        $record = $this->generator->create_instance($settings + ['course' => $this->course->id]);
        return activity::from_cmid((int) $record->cmid);
    }

    /**
     * Loads an activity again.
     *
     * @param activity $activity
     * @return activity
     */
    protected function reload(activity $activity): activity {
        return activity::from_cmid((int) $activity->cm->id);
    }

    /**
     * Creates a pin.
     *
     * @param activity $activity
     * @param string $title
     * @param array $data
     * @return \stdClass
     */
    protected function pin(activity $activity, string $title, array $data = []): \stdClass {
        return $this->generator->create_pin(['hotspotid' => $activity->id, 'title' => $title] + $data);
    }

    /**
     * Creates a person in the course.
     *
     * @param string $role
     * @return \stdClass
     */
    protected function person(string $role = 'student'): \stdClass {
        return $this->getDataGenerator()->create_and_enrol($this->course, $role);
    }

    /**
     * Calls a web service the way the browser does.
     *
     * @param string $name Name without the prefix
     * @param array $args
     * @return array
     */
    protected function call(string $name, array $args): array {
        $class = 'mod_hotspot\\external\\' . $name;
        return \core_external\external_api::clean_returnvalue($class::execute_returns(), $class::execute(...$args));
    }

    /**
     * Runs a function that has to fail with a certain error.
     *
     * @param string $code
     * @param callable $action
     */
    protected function assert_refused(string $code, callable $action): void {
        try {
            $action();
        } catch (\moodle_exception $e) {
            $this->assertSame($code, $e->errorcode);
            return;
        }
        $this->fail("Expected the error $code");
    }

    /**
     * Switches an activity to separate groups.
     *
     * @param activity $activity
     * @return activity
     */
    protected function separate(activity $activity): activity {
        global $DB;
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $activity->cm->id]);
        rebuild_course_cache((int) $this->course->id, true);
        return $this->reload($activity);
    }

    /**
     * Creates a group with members.
     *
     * @param \stdClass ...$people
     * @return int
     */
    protected function group(\stdClass ...$people): int {
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        foreach ($people as $person) {
            groups_add_member($group->id, $person->id);
        }
        return (int) $group->id;
    }
}
