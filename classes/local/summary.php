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

namespace quiz_questiontime\local;

/**
 * Per-question figures across attempts.
 *
 * @package    quiz_questiontime
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class summary {
    /**
     * Median and middle half of the time on each question.
     *
     * @param \stdClass[] $attempts From collector::attempts(), each with layout and timeline.
     * @param int[] $counted The question slots (descriptions left out).
     * @return \stdClass[] slot => measured (attempts with a time), median, low and high (quartiles, null when
     *     nothing was measured), shared (the page also held other questions).
     */
    public static function per_slot(array $attempts, array $counted): array {
        $times = array_fill_keys($counted, []);
        $shared = array_fill_keys($counted, false);
        foreach ($attempts as $attempt) {
            foreach ($attempt->timeline->slots($attempt->layout, $counted) as $slot => [$seconds, $isshared]) {
                $times[$slot][] = $seconds;
                $shared[$slot] = $shared[$slot] || $isshared;
            }
        }
        $result = [];
        foreach ($times as $slot => $values) {
            sort($values);
            $count = count($values);
            $half = intdiv($count, 2);
            $result[$slot] = (object) [
                'measured' => $count,
                'median' => self::median($values),
                // Quartiles as the medians of the lower and upper halves, the middle value left out.
                'low' => $count === 1 ? $values[0] : self::median(array_slice($values, 0, $half)),
                'high' => $count === 1 ? $values[0] : self::median(array_slice($values, $count - $half)),
                'shared' => $shared[$slot],
            ];
        }
        return $result;
    }

    /**
     * How many attempts had gaps in their data.
     *
     * @param \stdClass[] $attempts From collector::attempts().
     * @return int[] attempts, nodata (no logged views), withunknown (some time on an unknown page),
     *     capped (views counted as the limit, across all attempts).
     */
    public static function gaps(array $attempts): array {
        $counts = ['attempts' => count($attempts), 'nodata' => 0, 'withunknown' => 0, 'capped' => 0];
        foreach ($attempts as $attempt) {
            if (!$attempt->timeline->hasdata) {
                $counts['nodata']++;
            }
            if ($attempt->timeline->unknown > 0) {
                $counts['withunknown']++;
            }
            $counts['capped'] += $attempt->timeline->capped;
        }
        return $counts;
    }

    /**
     * Median of sorted values, rounded to whole seconds.
     *
     * @param int[] $sorted
     * @return int|null
     */
    private static function median(array $sorted): ?int {
        $count = count($sorted);
        if ($count === 0) {
            return null;
        }
        $mid = intdiv($count, 2);
        return $count % 2 ? $sorted[$mid] : (int) round(($sorted[$mid - 1] + $sorted[$mid]) / 2);
    }

    /**
     * A duration as m:ss, or h:mm:ss from one hour.
     *
     * @param int $seconds
     * @return string
     */
    public static function duration(int $seconds): string {
        $hours = intdiv($seconds, HOURSECS);
        $minutes = intdiv($seconds % HOURSECS, MINSECS);
        $rest = $seconds % MINSECS;
        if ($hours) {
            return sprintf('%d:%02d:%02d', $hours, $minutes, $rest);
        }
        return sprintf('%d:%02d', $minutes, $rest);
    }
}
