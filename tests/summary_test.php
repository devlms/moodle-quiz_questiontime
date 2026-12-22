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

namespace quiz_questiontime;

use quiz_questiontime\local\summary;
use quiz_questiontime\local\timeline;

#[\PHPUnit\Framework\Attributes\CoversClass(\quiz_questiontime\local\summary::class)]
/**
 * Tests for the per-question figures.
 *
 * @package    quiz_questiontime
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quiz_questiontime\local\summary
 */
final class summary_test extends \basic_testcase {
    /**
     * An attempt whose pages took the given seconds, one question per page.
     *
     * @param int[] $pages page => seconds.
     * @param int $unknown
     * @param int $capped
     * @param bool $hasdata
     * @return \stdClass
     */
    private static function attempt(array $pages, int $unknown = 0, int $capped = 0, bool $hasdata = true): \stdClass {
        $timeline = new timeline();
        $timeline->pages = $pages;
        $timeline->unknown = $unknown;
        $timeline->capped = $capped;
        $timeline->hasdata = $hasdata;
        return (object) ['layout' => '1,0,2,0,3,4,0', 'timeline' => $timeline];
    }

    public function test_median_and_middle_half_per_question(): void {
        $attempts = [
            self::attempt([0 => 10, 1 => 100]),
            self::attempt([0 => 20, 1 => 100]),
            self::attempt([0 => 30]),
            self::attempt([0 => 40]),
        ];

        $slots = summary::per_slot($attempts, [1, 2, 3, 4]);

        $this->assertSame(4, $slots[1]->measured);
        $this->assertSame(25, $slots[1]->median);
        $this->assertSame(15, $slots[1]->low);
        $this->assertSame(35, $slots[1]->high);
        $this->assertSame(2, $slots[2]->measured);
        $this->assertSame(100, $slots[2]->median);
        $this->assertFalse($slots[1]->shared);
    }

    public function test_odd_count_uses_the_middle_value(): void {
        $slots = summary::per_slot([
            self::attempt([0 => 30]),
            self::attempt([0 => 10]),
            self::attempt([0 => 20]),
        ], [1]);

        $this->assertSame(20, $slots[1]->median);
        $this->assertSame(10, $slots[1]->low);
        $this->assertSame(30, $slots[1]->high);
    }

    public function test_questions_without_time_have_no_figures(): void {
        $slots = summary::per_slot([self::attempt([0 => 30])], [1, 2]);

        $this->assertSame(0, $slots[2]->measured);
        $this->assertNull($slots[2]->median);
    }

    public function test_shared_pages_are_marked(): void {
        $slots = summary::per_slot([self::attempt([2 => 60])], [1, 2, 3, 4]);

        $this->assertTrue($slots[3]->shared);
        $this->assertTrue($slots[4]->shared);
        $this->assertSame(60, $slots[3]->median);
    }

    public function test_counts_what_was_left_out(): void {
        $counts = summary::gaps([
            self::attempt([0 => 30]),
            self::attempt([], 0, 0, false),
            self::attempt([0 => 30], 45, 2),
            self::attempt([0 => 30], 10, 0),
        ]);

        $this->assertSame(['attempts' => 4, 'nodata' => 1, 'withunknown' => 2, 'capped' => 2], $counts);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('duration_provider')]
    /**
     * Times read as minutes and seconds, with hours only when needed.
     *
     * @dataProvider duration_provider
     * @param int $seconds
     * @param string $expected
     */
    public function test_duration_format(int $seconds, string $expected): void {
        $this->assertSame($expected, summary::duration($seconds));
    }

    /**
     * Durations and how they read.
     *
     * @return array[]
     */
    public static function duration_provider(): array {
        return [
            'zero' => [0, '0:00'],
            'seconds' => [9, '0:09'],
            'minutes' => [65, '1:05'],
            'hours' => [3725, '1:02:05'],
        ];
    }
}
