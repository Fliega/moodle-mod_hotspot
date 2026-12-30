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
 * Everything the viewer and the studio show to one person.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class state {
    /** @var bool */
    private readonly bool $manages;

    /**
     * Collects the data for one person.
     *
     * @param activity $activity
     * @param int $userid
     * @param bool $studio Whether the studio asks, which shows all texts
     */
    public function __construct(
        /** @var activity */
        private readonly activity $activity,
        /** @var int */
        private readonly int $userid,
        /** @var bool */
        private readonly bool $studio = false
    ) {
        $this->manages = $activity->can('managepins');
    }

    /**
     * The whole state.
     *
     * @return array
     */
    public function export(): array {
        $record = $this->activity->record;
        $sides = $record->diffenabled ? ['primary', 'secondary'] : ['primary'];
        $media = array_map(fn(string $side): ?array => media::export($this->activity, $side), $sides);
        $learner = $this->activity->is_learner();
        return [
            'mode' => $record->defaultmode,
            'selftest' => $this->activity->has_selftest(),
            'learner' => $learner,
            'notesallowed' => $learner && $record->allowstudentpins,
            'media' => array_values(array_filter($media)),
            'layers' => $this->layers(),
            'pins' => $this->activity->shows_pins() ? $this->pins() : [],
            'notes' => $learner ? $this->notes() : [],
            'seminar' => $this->seminar($learner),
        ];
    }

    /**
     * Layers.
     *
     * @return array[]
     */
    private function layers(): array {
        return array_values(array_map(fn(\stdClass $layer): array => [
            'id' => (int) $layer->id,
            'name' => text::plain($layer->name, $this->activity->context),
            'color' => layers::color($layer->color),
            'visible' => (bool) $layer->visibledefault,
        ], layers::all($this->activity->id)));
    }

    /**
     * Pins of the teacher. The text of a pin with an open question is left out.
     *
     * @return array[]
     */
    private function pins(): array {
        $progress = new progress($this->activity, $this->userid);
        $viewed = $progress->pins(progress::VIEWED);
        $passed = $progress->pins(progress::PASSED);
        $result = [];
        foreach ((new pins($this->activity))->all() as $id => $pin) {
            $check = text::decode($pin->microcheck);
            $locked = $check && !$this->studio && !isset($passed[$id]);
            $result[] = self::place($pin) + [
                'layerid' => (int) $pin->layerid,
                'linkedpinid' => (int) $pin->linkedpinid,
                'title' => text::plain($pin->title, $this->activity->context),
                'badge' => (string) $pin->badge,
                'hint' => text::plain((string) $pin->hint, $this->activity->context),
                'viewport' => (string) $pin->viewport,
                'tourorder' => (int) $pin->tourorder,
                'viewed' => isset($viewed[$id]),
                'locked' => $locked,
                'hascheck' => (bool) $check,
                'content' => $locked ? '' : pins::content($pin, $this->activity),
                'check' => $locked ? microcheck::export($check, $this->activity->context) : null,
                'branches' => $locked ? [] : $this->branches($pin),
            ];
        }
        return $result;
    }

    /**
     * Choices of a pin.
     *
     * @param \stdClass $pin
     * @return array[]
     */
    public function branches(\stdClass $pin): array {
        return array_map(fn(array $rule): array => [
            'label' => text::plain((string) $rule['label'], $this->activity->context),
            'target' => (int) $rule['target'],
        ], text::decode($pin->branchrules));
    }

    /**
     * Place of a pin.
     *
     * @param \stdClass $pin
     * @return array
     */
    private static function place(\stdClass $pin): array {
        return [
            'id' => (int) $pin->id,
            'side' => $pin->side,
            'shape' => $pin->shape,
            'geometry' => $pin->geometry,
            'pagenum' => (int) $pin->pagenum,
            'timestart' => (float) $pin->timestart,
            'timeend' => (float) $pin->timeend,
        ];
    }

    /**
     * Private pins.
     *
     * @return array[]
     */
    private function notes(): array {
        $notes = (new notes($this->activity, $this->userid))->all();
        return array_values(array_map(fn(\stdClass $note): array => self::place($note) + [
            'title' => $note->title,
            'note' => (string) $note->content,
            'confidence' => (string) $note->confidence,
        ], $notes));
    }

    /**
     * State of the seminar.
     *
     * @param bool $learner
     * @return array|null Null if this is no seminar
     */
    private function seminar(bool $learner): ?array {
        if (!$this->activity->is_seminar()) {
            return null;
        }
        $seminar = new seminar($this->activity);
        $revealed = $this->activity->is_revealed();
        $own = $learner ? $seminar->own($this->userid) : null;
        $points = $revealed || $this->manages ? $seminar->points($this->userid) : [];
        return [
            'prompt' => text::rich((string) $this->activity->record->seminarprompt, $this->activity->context),
            'revealed' => $revealed,
            'count' => count($points),
            'points' => $revealed ? $points : [],
            'own' => $own ? self::place($own) : null,
        ];
    }
}
