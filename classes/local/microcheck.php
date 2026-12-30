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

/**
 * Question that has to be answered before a pin shows its text. The rules are fixed, so equal answers get equal results.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class microcheck {
    /** @var string[] */
    public const TYPES = ['single', 'multi', 'numeric', 'keyword', 'regex'];

    /** @var int */
    public const MAX_ANSWER = 500;

    /**
     * Checks a question and brings it into its stored form.
     *
     * @param array $data With type, question, hint and the fields of the type
     * @return array|null Null without a question
     */
    public static function normalise(array $data): ?array {
        $check = self::read($data);
        return $check && !self::problem($check) ? $check : null;
    }

    /**
     * What is wrong with a question.
     *
     * @param array $data
     * @return string|null Key of the text, null if it can be used
     */
    public static function diagnose(array $data): ?string {
        $check = self::read($data);
        return $check ? self::problem($check) : null;
    }

    /**
     * Reads the fields of a question.
     *
     * @param array $data
     * @return array|null Null without a question
     */
    private static function read(array $data): ?array {
        $type = $data['type'] ?? '';
        if (!in_array($type, self::TYPES, true)) {
            return null;
        }
        return [
            'type' => $type,
            'question' => text::limit(self::string($data['question'] ?? ''), 1000),
            'hint' => text::limit(self::string($data['hint'] ?? ''), 1000),
        ] + match ($type) {
            'single', 'multi' => self::choices($data),
            'numeric' => ['answer' => self::number($data['answer'] ?? null), 'tol' => abs(self::number($data['tol'] ?? 0) ?? 0)],
            'keyword' => ['keywords' => self::keywords($data['keywords'] ?? [])],
            'regex' => ['pattern' => text::limit(self::string($data['pattern'] ?? ''), 500)],
        };
    }

    /**
     * Text of a value that should be one.
     *
     * @param mixed $value
     * @return string
     */
    private static function string(mixed $value): string {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Number of a value that should be one.
     *
     * @param mixed $value
     * @return float|null
     */
    private static function number(mixed $value): ?float {
        return is_numeric($value) && is_finite((float) $value) ? (float) $value : null;
    }

    /**
     * Options and the right ones among them.
     *
     * @param array $data
     * @return array
     */
    private static function choices(array $data): array {
        $options = array_slice(array_values((array) ($data['options'] ?? [])), 0, 10);
        $options = array_map(fn($option): string => text::limit(self::string($option), 500), $options);
        $correct = array_map(fn($index): int => is_numeric($index) ? (int) $index : -1, (array) ($data['correct'] ?? []));
        $correct = array_values(array_unique(array_filter($correct, fn(int $index): bool => isset($options[$index]))));
        sort($correct);
        return ['options' => $options, 'correct' => $correct];
    }

    /**
     * Accepted words.
     *
     * @param mixed $words
     * @return string[]
     */
    private static function keywords(mixed $words): array {
        $words = array_map(fn($word): string => text::limit(self::string($word), 200), array_slice((array) $words, 0, 30));
        return array_values(array_filter($words, fn(string $word): bool => $word !== ''));
    }

    /**
     * What is missing in a question.
     *
     * @param array $check
     * @return string|null Key of the text, null if it is complete
     */
    private static function problem(array $check): ?string {
        if ($check['question'] === '') {
            return 'error_checkquestion';
        }
        switch ($check['type']) {
            case 'single':
            case 'multi':
                $right = count($check['correct']);
                $valid = count($check['options']) > 1 && $right > 0 && ($check['type'] === 'multi' || $right === 1);
                return $valid ? null : 'error_checkoptions_' . $check['type'];
            case 'numeric':
                return $check['answer'] === null ? 'error_checknumber' : null;
            case 'keyword':
                return $check['keywords'] ? null : 'error_checkkeywords';
            default:
                $valid = $check['pattern'] !== '' && self::matches($check['pattern'], '') !== null;
                return $valid ? null : 'error_checkpattern';
        }
    }

    /**
     * Whether an answer is right.
     *
     * @param array $check Stored form
     * @param string $answer Text, number, or indexes with commas
     * @return bool
     */
    public static function evaluate(array $check, string $answer): bool {
        $answer = text::limit($answer, self::MAX_ANSWER);
        if ($answer === '') {
            return false;
        }
        return match ($check['type']) {
            'single', 'multi' => self::indexes($answer) === $check['correct'],
            'numeric' => self::is_close($answer, (float) $check['answer'], (float) $check['tol']),
            'keyword' => in_array(
                self::fold($answer),
                array_map(fn(string $word): string => self::fold($word), $check['keywords']),
                true
            ),
            'regex' => (bool) self::matches($check['pattern'], $answer),
            default => false,
        };
    }

    /**
     * Chosen options.
     *
     * @param string $answer
     * @return int[]
     */
    private static function indexes(string $answer): array {
        $indexes = array_map('intval', array_filter(explode(',', $answer), 'ctype_digit'));
        $indexes = array_values(array_unique($indexes));
        sort($indexes);
        return $indexes;
    }

    /**
     * Compares numbers. The tolerance is absolute, with an allowance for the rounding of computers.
     *
     * @param string $answer
     * @param float $target
     * @param float $tolerance
     * @return bool
     */
    private static function is_close(string $answer, float $target, float $tolerance): bool {
        $number = self::read_number($answer);
        return $number !== null && abs($number - $target) <= $tolerance + 1e-9 * max(1.0, abs($target));
    }

    /**
     * Number that somebody typed. A decimal comma is understood in every language.
     *
     * @param string $text
     * @return float|null
     */
    public static function read_number(string $text): ?float {
        return self::number(unformat_float($text, true)) ?? self::number(str_replace(',', '.', trim($text)));
    }

    /**
     * Text without differences in case and spaces.
     *
     * @param string $text
     * @return string
     */
    private static function fold(string $text): string {
        return \core_text::strtolower(trim(preg_replace('/\s+/u', ' ', $text)));
    }

    /**
     * Tries a pattern on the whole answer. The limit keeps costly patterns from stopping the server.
     *
     * @param string $pattern
     * @param string $answer
     * @return bool|null Null if the pattern is not valid
     */
    private static function matches(string $pattern, string $answer): ?bool {
        $limit = ini_set('pcre.backtrack_limit', '20000');
        $jit = ini_set('pcre.jit', '0');
        try {
            $result = @preg_match('~^(?:' . str_replace('~', '\~', $pattern) . ')$~iu', $answer);
            // Only a pattern that cannot be read is a fault. Reaching the limit counts as no match.
            return $result === false && preg_last_error() === PREG_INTERNAL_ERROR ? null : (bool) $result;
        } finally {
            ini_set('pcre.backtrack_limit', $limit);
            ini_set('pcre.jit', $jit);
        }
    }

    /**
     * What the browser may know about a question: never the right answer.
     *
     * @param array $check
     * @param \core\context $context
     * @return array
     */
    public static function export(array $check, \core\context $context): array {
        $options = [];
        foreach ($check['options'] ?? [] as $index => $option) {
            $options[] = ['index' => $index, 'text' => text::rich($option, $context)];
        }
        return ['type' => $check['type'], 'question' => text::rich($check['question'], $context), 'options' => $options];
    }
}
