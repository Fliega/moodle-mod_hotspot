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

namespace mod_hotspot\local;

use mod_hotspot\event\questions_exported;

/**
 * Makes questions for the question bank from pins. Moodle's own XML import creates them, so they are ordinary questions.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quiz_exporter {
    /** @var int Largest page image in bytes, after decoding */
    public const MAX_IMAGE = 3145728;

    /** @var int Largest width and height of a page image */
    public const MAX_SIZE = 1400;

    /** @var int Most pages in one go */
    public const MAX_PAGES = 30;

    /** @var int Wrong titles beside the right one */
    private const DISTRACTORS = 3;

    /** @var \stdClass[] Pins by id */
    private array $pins;

    /**
     * Works on the chosen pins of one activity.
     *
     * @param activity $activity
     * @param int[] $pinids
     */
    public function __construct(
        /** @var activity */
        private readonly activity $activity,
        array $pinids
    ) {
        $this->pins = array_intersect_key((new pins($activity))->all(), array_flip($pinids));
    }

    /**
     * Places in the question bank where the current person may add questions.
     *
     * @param activity $activity
     * @return string[] Names by key
     */
    public static function targets(activity $activity): array {
        global $DB;
        $course = $activity->cm->get_course();
        $contexts = [];
        foreach (self::has_bank_modules() ? get_fast_modinfo($course)->get_instances_of('qbank') : [] as $cm) {
            $contexts[] = \core\context\module::instance($cm->id);
        }
        if (!self::has_bank_modules()) {
            $contexts[] = \core\context\course::instance($course->id);
        }
        $targets = [];
        foreach ($contexts as $context) {
            if (!has_capability('moodle/question:add', $context)) {
                continue;
            }
            $bank = $context->get_context_name(false, false, false);
            $select = 'contextid = ? AND parent <> 0';
            $categories = $DB->get_records_select_menu('question_categories', $select, [$context->id], 'sortorder, id', 'id, name');
            foreach ($categories as $id => $name) {
                $targets['c' . $id] = $bank . ': ' . text::plain($name, $context);
            }
            if (!$categories) {
                $targets['b' . $context->id] = $bank;
            }
        }
        if (!$targets && self::can_create_bank($course)) {
            $targets['new'] = get_string('export_newbank', 'mod_hotspot');
        }
        return $targets;
    }

    /**
     * Whether questions live in activities of their own, as in Moodle 5.0 and later.
     *
     * @return bool
     */
    private static function has_bank_modules(): bool {
        return \core_component::get_component_directory('mod_qbank') !== null
            && method_exists(\core_question\local\bank\question_bank_helper::class, 'get_default_open_instance_system_type');
    }

    /**
     * Whether the current person may add a question bank to the course.
     *
     * @param \stdClass $course
     * @return bool
     */
    private static function can_create_bank(\stdClass $course): bool {
        $context = \core\context\course::instance($course->id);
        return self::has_bank_modules()
            && has_all_capabilities(['moodle/course:manageactivities', 'mod/qbank:addinstance', 'moodle/question:add'], $context);
    }

    /**
     * Category for a key from the list of targets.
     *
     * @param string $key
     * @return \stdClass
     */
    private function category(string $key): \stdClass {
        global $CFG, $DB;
        require_once($CFG->libdir . '/questionlib.php');
        if (!isset(self::targets($this->activity)[$key])) {
            throw new \moodle_exception('error_target', 'mod_hotspot');
        }
        if ($key[0] === 'c') {
            return $DB->get_record('question_categories', ['id' => (int) substr($key, 1)], '*', MUST_EXIST);
        }
        if ($key === 'new') {
            $course = $this->activity->cm->get_course();
            $bank = \core_question\local\bank\question_bank_helper::get_default_open_instance_system_type($course, true);
            $contextid = \core\context\module::instance($bank->id)->id;
        } else {
            $contextid = (int) substr($key, 1);
        }
        if (self::has_bank_modules()) {
            return question_get_default_category($contextid, true);
        }
        return question_make_default_categories([\core\context::instance_by_id($contextid)]);
    }

    /**
     * Adds questions to the question bank.
     *
     * @param string $target Key from the list of targets
     * @param bool $choices Whether to make a question from each pin
     * @param string[] $images Pages as base64, by "side-page", for questions with drag and drop
     * @return int Number of questions
     */
    public function export(string $target, bool $choices, array $images): int {
        $questions = $choices ? $this->choice_questions() : [];
        foreach (array_slice($images, 0, self::MAX_PAGES, true) as $key => $image) {
            $questions[] = $this->drag_question((string) $key, $image);
        }
        $questions = array_filter($questions);
        if (!$questions) {
            throw new \moodle_exception('error_noquestions', 'mod_hotspot');
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?><quiz>' . implode('', $questions) . '</quiz>';
        $this->import($this->category($target), $xml);
        questions_exported::create([
            'context' => $this->activity->context,
            'other' => ['count' => count($questions)],
        ])->trigger();
        return count($questions);
    }

    /**
     * Hands the questions to the import of Moodle.
     *
     * @param \stdClass $category
     * @param string $xml
     */
    private function import(\stdClass $category, string $xml): void {
        global $CFG;
        require_once($CFG->dirroot . '/question/format.php');
        require_once($CFG->dirroot . '/question/format/xml/format.php');
        $context = \core\context::instance_by_id($category->contextid);
        require_capability('moodle/question:add', $context);
        $filename = make_request_directory() . '/questions.xml';
        file_put_contents($filename, $xml);
        $format = new \qformat_xml();
        $format->setCategory($category);
        $format->setContexts([$context]);
        $format->setCourse($this->activity->cm->get_course());
        $format->setFilename($filename);
        $format->setRealfilename('questions.xml');
        $format->setMatchgrades('error');
        $format->setCatfromfile(false);
        $format->setContextfromfile(false);
        $format->setStoponerror(true);
        $format->set_display_progress(false);
        // The import prints its messages.
        ob_start();
        $done = $format->importpreprocess() && $format->importprocess() && $format->importpostprocess();
        $output = trim(html_to_text(ob_get_clean(), 0));
        if (!$done || $format->importerrors) {
            debugging('Question import: ' . $output, DEBUG_DEVELOPER);
            throw new \moodle_exception('error_import', 'mod_hotspot');
        }
    }

    /**
     * Text in XML.
     *
     * @param string $text
     * @return string
     */
    private static function cdata(string $text): string {
        return '<text><![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $text) . ']]></text>';
    }

    /**
     * One question.
     *
     * @param string $type
     * @param string $name
     * @param string $text HTML
     * @param string $files
     * @param string $body
     * @return string
     */
    private static function question(string $type, string $name, string $text, string $files, string $body): string {
        $feedback = '';
        foreach (['correct', 'partiallycorrect', 'incorrect'] as $kind) {
            $feedback .= "<{$kind}feedback format=\"html\">" . self::cdata(get_string($kind . 'feedbackdefault', 'question'))
                . "</{$kind}feedback>";
        }
        // Moodle removes tags from the names of questions, and "p<0.05" would end at the sign. With a space it is none.
        $name = preg_replace('~<(?=\S)~', '< ', $name);
        return "<question type=\"$type\"><name>" . self::cdata($name) . '</name><questiontext format="html">' . self::cdata($text)
            . $files . '</questiontext><defaultgrade>1</defaultgrade><penalty>0.3333333</penalty>'
            . $feedback . $body . '</question>';
    }

    /**
     * One answer.
     *
     * @param float $fraction Percent
     * @param string $text
     * @param string $format
     * @param string $more
     * @return string
     */
    private static function answer(float $fraction, string $text, string $format = 'html', string $more = ''): string {
        return "<answer fraction=\"$fraction\" format=\"$format\">" . self::cdata($text) . $more
            . '<feedback format="html">' . self::cdata('') . '</feedback></answer>';
    }

    /**
     * A question from each pin: its own question if it has one, else "What is described here?".
     *
     * @return string[]
     */
    private function choice_questions(): array {
        $titles = [];
        foreach ((new pins($this->activity))->all() as $pin) {
            $titles[] = text::plain($pin->title, $this->activity->context);
        }
        $titles = array_values(array_unique($titles));
        $questions = [];
        foreach ($this->pins as $pin) {
            $check = text::decode($pin->microcheck);
            $title = text::plain($pin->title, $this->activity->context);
            $questions[] = $check && $check['type'] !== 'regex'
                ? self::from_check($title, $check)
                : $this->from_text($pin, $title, $titles);
        }
        return $questions;
    }

    /**
     * Question of a pin as a question of the question bank.
     *
     * @param string $title
     * @param array $check
     * @return string
     */
    private static function from_check(string $title, array $check): string {
        $text = nl2br(s($check['question']));
        if ($check['type'] === 'numeric') {
            $body = self::answer(100, (string) $check['answer'], 'plain_text', '<tolerance>' . $check['tol'] . '</tolerance>');
            return self::question('numerical', $title, $text, '', $body);
        }
        if ($check['type'] === 'keyword') {
            // A star is a wildcard in short answers.
            $words = array_map(fn(string $word): string => str_replace('*', '\*', $word), $check['keywords']);
            $body = '<usecase>0</usecase>' . implode('', array_map(
                fn(string $word): string => self::answer(100, $word, 'plain_text'),
                $words
            ));
            return self::question('shortanswer', $title, $text, '', $body);
        }
        $right = count($check['correct']);
        $single = $check['type'] === 'single';
        $wrong = $single ? 0 : -round(100 / max(1, count($check['options']) - $right), 5);
        $body = '<single>' . ($single ? 'true' : 'false') . '</single><shuffleanswers>true</shuffleanswers>'
            . '<answernumbering>abc</answernumbering>';
        foreach ($check['options'] as $index => $option) {
            $fraction = in_array($index, $check['correct'], true) ? round(100 / $right, 5) : $wrong;
            $body .= self::answer($fraction, s($option));
        }
        return self::question('multichoice', $title, $text, '', $body);
    }

    /**
     * Question "What is described here?" with the titles of other pins as wrong answers.
     *
     * @param \stdClass $pin
     * @param string $title
     * @param string[] $titles Titles of all pins
     * @return string Empty without a text or without other titles
     */
    private function from_text(\stdClass $pin, string $title, array $titles): string {
        $position = (int) array_search($title, $titles, true);
        // The next pins are the most similar ones, and the same export always gives the same question.
        $others = array_merge(array_slice($titles, $position + 1), array_slice($titles, 0, $position));
        $others = array_slice($others, 0, self::DISTRACTORS);
        if (!$others || trim(html_to_text((string) $pin->content, 0)) === '') {
            return '';
        }
        $files = '';
        $area = get_file_storage()->get_area_files($this->activity->context->id, 'mod_hotspot', 'content', $pin->id, 'id', false);
        foreach ($area as $file) {
            $files .= '<file name="' . s($file->get_filename()) . '" path="' . s($file->get_filepath()) . '" encoding="base64">'
                . base64_encode($file->get_content()) . '</file>';
        }
        $body = '<single>true</single><shuffleanswers>true</shuffleanswers><answernumbering>abc</answernumbering>'
            . self::answer(100, s($title));
        foreach ($others as $other) {
            $body .= self::answer(0, s($other));
        }
        $content = (string) $pin->content;
        if ((int) $pin->contentformat !== (int) FORMAT_HTML) {
            // Written in the plain text area. As HTML, "p<0.05" would be cut and the lines would run together.
            $content = format_text($content, (int) $pin->contentformat, ['context' => $this->activity->context, 'filter' => false]);
        }
        $text = '<p>' . get_string('export_what', 'mod_hotspot') . '</p>' . $content;
        return self::question('multichoice', $title, $text, $files, $body);
    }

    /**
     * Question with drag and drop for one page.
     *
     * @param string $key Side and page, for example "primary-3"
     * @param string $image Picture of the page as base64
     * @return string Empty if the page has less than two pins
     */
    private function drag_question(string $key, string $image): string {
        [$side, $page] = array_pad(explode('-', $key, 2), 2, '1');
        $pins = array_values(array_filter(
            $this->pins,
            fn(\stdClass $pin): bool => $pin->side === $side && (int) $pin->pagenum === (int) $page && $pin->shape !== 'line_range'
        ));
        if (count($pins) < 2) {
            return '';
        }
        [$content, $width, $height] = self::picture($image);
        $body = '<shuffleanswers/><file name="page.jpg" path="/" encoding="base64">' . base64_encode($content) . '</file>';
        $drops = '';
        foreach ($pins as $index => $pin) {
            $number = $index + 1;
            $title = s(text::plain($pin->title, $this->activity->context));
            [$x, $y] = geometry_engine::centre($pin->shape, text::decode($pin->geometry));
            // Moodle wants the upper left corner of the drop zone, which is about 80 by 24 pixels.
            $left = max(0, min($width - 80, (int) round($x * $width) - 40));
            $top = max(0, min($height - 24, (int) round($y * $height) - 12));
            $body .= "<drag><no>$number</no>" . self::cdata($title) . '<draggroup>1</draggroup></drag>';
            $drops .= "<drop><text></text><no>$number</no><choice>$number</choice><xleft>$left</xleft><ytop>$top</ytop></drop>";
        }
        $name = text::plain($this->activity->record->name, $this->activity->context);
        if ($this->activity->record->mediatype === 'pdf') {
            $name .= ' - ' . get_string('pagenumber', 'mod_hotspot', (int) $page);
        }
        return self::question('ddimageortext', $name, get_string('export_drag', 'mod_hotspot'), '', $body . $drops);
    }

    /**
     * Reads a picture that the browser has drawn, and writes it again, so that only pixels are kept.
     *
     * @param string $image
     * @return array Content, width and height
     */
    private static function picture(string $image): array {
        $content = strlen($image) <= self::MAX_IMAGE * 4 / 3 ? base64_decode($image, true) : false;
        $info = $content ? @getimagesizefromstring($content) : false;
        if (!$info || max($info[0], $info[1]) > self::MAX_SIZE || min($info[0], $info[1]) < 1) {
            throw new \moodle_exception('error_image', 'mod_hotspot');
        }
        $picture = @imagecreatefromstring($content);
        if (!$picture) {
            throw new \moodle_exception('error_image', 'mod_hotspot');
        }
        ob_start();
        imagejpeg($picture, null, 88);
        return [ob_get_clean(), $info[0], $info[1]];
    }
}
