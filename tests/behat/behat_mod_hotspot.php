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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;
use Facebook\WebDriver\Interactions\WebDriverActions;
use Facebook\WebDriver\WebDriverBy;

/**
 * Steps for the file of an activity.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_hotspot extends behat_base {
    /**
     * Names for the parts of the page.
     *
     * @return behat_component_named_selector[]
     */
    public static function get_exact_named_selectors(): array {
        return [new behat_component_named_selector('Part', ["//section[@aria-label = %locator%]"])];
    }

    /**
     * Clicks on a place of the file.
     *
     * @When /^I choose the place "(?P<x>\d+),(?P<y>\d+)" on the hotspot file$/
     * @param int $x Percent from the left
     * @param int $y Percent from the top
     */
    public function i_choose_the_place(int $x, int $y): void {
        $this->point($x, $y)->click()->perform();
        $this->wait_for_pending_js();
    }

    /**
     * Draws an area with the mouse.
     *
     * @When /^I draw from "(?P<x>\d+),(?P<y>\d+)" to "(?P<tox>\d+),(?P<toy>\d+)" on the hotspot file$/
     * @param int $x Percent from the left
     * @param int $y Percent from the top
     * @param int $tox
     * @param int $toy
     */
    public function i_draw(int $x, int $y, int $tox, int $toy): void {
        $this->point($x, $y)->clickAndHold()->perform();
        $this->point($tox, $toy)->release()->perform();
        $this->wait_for_pending_js();
    }

    /**
     * Moves the mouse to a place of the first file.
     *
     * @param int $x
     * @param int $y
     * @return WebDriverActions
     */
    private function point(int $x, int $y): WebDriverActions {
        $driver = $this->getSession()->getDriver()->getWebDriver();
        $stage = $driver->findElement(WebDriverBy::cssSelector('.mhs-app [data-region="stage"]'));
        $size = $this->evaluate_script("(function() {
            var stage = document.querySelector('.mhs-app [data-region=stage]');
            stage.scrollIntoView({block: 'center'});
            return [stage.getBoundingClientRect().width, stage.getBoundingClientRect().height];
        })()");
        // The driver counts from the middle of the element.
        $left = (int) round(($x / 100 - 0.5) * $size[0]);
        $top = (int) round(($y / 100 - 0.5) * $size[1]);
        return $driver->action()->moveToElement($stage, $left, $top);
    }

    /**
     * Checks that the start of a part can be seen without scrolling. Moodle scrolls softly, so this waits a little.
     *
     * @Then /^the "(?P<part>[^"]*)" hotspot part should be in the window$/
     * @param string $part Name of the part, or "Task" for the line above the file
     */
    public function the_part_should_be_in_the_window(string $part): void {
        $css = $part === 'Task' ? '.mhs-banner' : ".mhs-app section[aria-label=\"{$part}\"]";
        $script = "(function() {
            var box = document.querySelector('{$css}').getBoundingClientRect();
            return box.height > 0 && box.top >= 0 && box.top + Math.min(box.height, 100) <= window.innerHeight;
        })()";
        $this->spin(function () use ($script, $part): bool {
            if (!$this->evaluate_script($script)) {
                throw new ExpectationException("The part {$part} is outside of the window", $this->getSession());
            }
            return true;
        });
    }

    /**
     * Checks that a text is nowhere in the page, not even in a hidden part or an attribute.
     *
     * @Then /^the source of the hotspot page should not contain "(?P<text>[^"]*)"$/
     * @param string $text
     */
    public function the_source_should_not_contain(string $text): void {
        if (str_contains($this->evaluate_script('document.documentElement.outerHTML'), $text)) {
            throw new ExpectationException("Found {$text} in the page", $this->getSession());
        }
    }

    /**
     * Ends the session of a user, as after a long break.
     *
     * @When the session of :username ends for the hotspot page
     * @param string $username
     */
    public function the_session_ends(string $username): void {
        global $DB;
        \core\session\manager::destroy_user_sessions($DB->get_field('user', 'id', ['username' => $username], MUST_EXIST));
    }

    /**
     * Lets every request of the page fail, or lets them through again.
     *
     * @When /^the server is (?P<state>away|back) for the hotspot page$/
     * @param string $state
     */
    public function the_server_is(string $state): void {
        if ($state === 'back') {
            $this->execute_script("(function() {
                window.fetch = window.mhsFetch;
                XMLHttpRequest.prototype.send = window.mhsSend;
            })()");
            return;
        }
        $this->execute_script("(function() {
            window.mhsFetch = window.fetch;
            window.mhsSend = XMLHttpRequest.prototype.send;
            window.fetch = function() {
                return Promise.reject(new TypeError('Failed to fetch'));
            };
            XMLHttpRequest.prototype.send = function() {
                var request = this;
                window.setTimeout(function() {
                    request.dispatchEvent(new ProgressEvent('error'));
                }, 10);
            };
        })()");
    }

    /**
     * Checks that a lost connection or login is told at the top of the window, wherever somebody has scrolled to.
     *
     * @Then the message about the lost connection should be at the top of the window
     */
    public function the_message_is_at_the_top(): void {
        $top = $this->evaluate_script("document.querySelector('.mhs-lost').getBoundingClientRect().top");
        if ($top < 0 || $top > 150) {
            throw new ExpectationException("The message is $top pixels below the top of the window.", $this->getSession());
        }
    }

    /**
     * Opens a page of an activity by its address: | questions | idnumber or name of the activity |
     *
     * @param string $type Page
     * @param string $identifier Activity
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        if (strtolower($type) !== 'questions') {
            throw new Exception("Unknown page: $type");
        }
        $cm = $this->get_course_module_for_identifier($identifier);
        return new moodle_url('/mod/hotspot/questions.php', ['id' => $cm->id]);
    }
}
