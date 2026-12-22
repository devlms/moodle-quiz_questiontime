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

use quiz_questiontime\local\timeline;

#[\PHPUnit\Framework\Attributes\CoversClass(\quiz_questiontime\local\timeline::class)]
/**
 * Tests for turning one attempt's quiz events into time on each page.
 *
 * Core logs attempt_viewed with the page shown BEFORE the one being opened (MDL-90028), so these tests
 * give each view the page core would log today, and check that time still lands on the right page.
 *
 * @package    quiz_questiontime
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quiz_questiontime\local\timeline
 */
final class timeline_test extends \basic_testcase {
    /**
     * Shorthand for one event.
     *
     * @param string $name viewed, updated, autosaved, summary or submitted.
     * @param int $time Unix time.
     * @param int|null $page The page the log row carries.
     * @return array
     */
    private static function ev(string $name, int $time, ?int $page = null): array {
        return ['name' => $name, 'time' => $time, 'page' => $page];
    }

    /**
     * Each Next press closes the view with the page being left, so time goes to that page.
     */
    public function test_time_goes_to_the_page_named_by_the_update_that_closes_the_view(): void {
        $events = [
            self::ev('viewed', 100, 0),
            self::ev('updated', 160, 0),
            self::ev('viewed', 160, 0), // Core logs the previous page here.
            self::ev('updated', 200, 1),
            self::ev('viewed', 200, 1),
            self::ev('updated', 290, 2),
            self::ev('summary', 291),
            self::ev('submitted', 300),
        ];
        $result = timeline::from_events($events, 2, 0, 3600);

        $this->assertSame([0 => 60, 1 => 40, 2 => 90], $result->pages);
        $this->assertSame(0, $result->unknown);
        $this->assertSame(0, $result->capped);
        $this->assertTrue($result->hasdata);
    }

    /**
     * An autosave inside a view names the page without ending the view.
     */
    public function test_autosave_names_the_page_and_does_not_end_the_view(): void {
        $events = [
            self::ev('viewed', 0, 1),
            self::ev('autosaved', 30, 2),
            self::ev('viewed', 90, 2),
            self::ev('updated', 100, 3),
        ];
        $result = timeline::from_events($events, 3, 0, 3600);

        $this->assertSame([2 => 90, 3 => 10], $result->pages);
        $this->assertSame(0, $result->unknown);
    }

    /**
     * Without an update or autosave, a view followed by a view is only known when both log the same page,
     * because that page is right whether or not core logs the previous page.
     */
    public function test_view_closed_by_a_view_is_unknown_unless_both_log_the_same_page(): void {
        $events = [
            self::ev('viewed', 0, 0),
            self::ev('viewed', 50, 3), // Unknown: page 0 (fixed core) or 3 (core today).
            self::ev('viewed', 70, 3), // Known: page 3 either way.
            self::ev('viewed', 100, 3),
            self::ev('updated', 130, 4),
        ];
        $result = timeline::from_events($events, 5, 0, 3600);

        $this->assertSame([3 => 50, 4 => 30], $result->pages);
        $this->assertSame(50, $result->unknown);
    }

    /**
     * The attempt's current page is the page of its last view, so it names that view when nothing else does.
     */
    public function test_last_view_without_update_uses_the_attempt_current_page(): void {
        $events = [
            self::ev('viewed', 0, 0),
            self::ev('summary', 40),
            self::ev('submitted', 45),
        ];
        $result = timeline::from_events($events, 2, 0, 3600);

        $this->assertSame([2 => 40], $result->pages);
        $this->assertSame(0, $result->unknown);
    }

    /**
     * The current page says nothing about earlier views.
     */
    public function test_earlier_view_without_update_is_unknown(): void {
        $events = [
            self::ev('viewed', 0, 0),
            self::ev('summary', 40),
            self::ev('viewed', 60, 0),
            self::ev('updated', 80, 1),
            self::ev('summary', 80),
        ];
        $result = timeline::from_events($events, 1, 0, 3600);

        $this->assertSame([1 => 20], $result->pages);
        $this->assertSame(40, $result->unknown);
    }

    /**
     * A view left open for longer than the limit counts as the limit, and is counted as capped.
     */
    public function test_long_views_are_capped(): void {
        $events = [
            self::ev('viewed', 0, 0),
            self::ev('updated', 5000, 0),
            self::ev('viewed', 5000, 0),
            self::ev('updated', 5100, 1),
        ];
        $result = timeline::from_events($events, 1, 0, 3600);

        $this->assertSame([0 => 3600, 1 => 100], $result->pages);
        $this->assertSame(1, $result->capped);
    }

    /**
     * Nothing counts after the attempt finished: overdue attempts are closed later by cron.
     */
    public function test_time_after_the_attempt_finished_is_not_counted(): void {
        $events = [
            self::ev('viewed', 0, 0),
            self::ev('autosaved', 10, 0),
            self::ev('submitted', 900),
        ];
        $result = timeline::from_events($events, 0, 600, 3600);

        $this->assertSame([0 => 600], $result->pages);
    }

    /**
     * A view still open (attempt in progress) has no end yet, so it is not counted.
     */
    public function test_open_view_is_not_counted(): void {
        $events = [
            self::ev('viewed', 0, 0),
            self::ev('updated', 30, 0),
            self::ev('viewed', 30, 0),
        ];
        $result = timeline::from_events($events, 1, 0, 3600);

        $this->assertSame([0 => 30], $result->pages);
        $this->assertTrue($result->hasdata);
    }

    /**
     * While a later view is still open, the current page belongs to that view, not to the last closed one.
     */
    public function test_current_page_is_not_used_while_a_later_view_is_open(): void {
        $events = [
            self::ev('viewed', 0, 0),
            self::ev('summary', 40),
            self::ev('viewed', 60, 0),
        ];
        $result = timeline::from_events($events, 3, 0, 3600);

        $this->assertSame([], $result->pages);
        $this->assertSame(40, $result->unknown);
    }

    /**
     * No views at all (logs purged or logging off) is no data, not zero seconds.
     */
    public function test_no_views_is_no_data(): void {
        $result = timeline::from_events([self::ev('submitted', 10)], 0, 10, 3600);

        $this->assertFalse($result->hasdata);
        $this->assertSame([], $result->pages);
    }

    /**
     * Pages become questions using the attempt's own layout; a page with several questions is shared.
     */
    public function test_pages_become_slots_with_the_attempt_layout(): void {
        $result = timeline::from_events([
            self::ev('viewed', 0, 0),
            self::ev('updated', 30, 0),
            self::ev('viewed', 30, 0),
            self::ev('updated', 100, 1),
        ], 1, 0, 3600);

        $this->assertSame(
            [1 => [30, false], 2 => [70, true], 3 => [70, true]],
            $result->slots('1,0,2,3,0')
        );
    }

    /**
     * A page the attempt never showed has no time, which is not the same as zero seconds.
     */
    public function test_pages_without_time_have_no_slot_entry(): void {
        $result = timeline::from_events([
            self::ev('viewed', 0, 0),
            self::ev('updated', 30, 0),
        ], 0, 0, 3600);

        $this->assertSame([1 => [30, false]], $result->slots('1,0,2,0'));
    }

    /**
     * Description items are not questions: they get no time and do not make a page shared.
     */
    public function test_only_counted_slots_get_time_and_share_pages(): void {
        $result = timeline::from_events([
            self::ev('viewed', 0, 0),
            self::ev('updated', 30, 0),
            self::ev('viewed', 30, 0),
            self::ev('updated', 100, 1),
        ], 1, 0, 3600);

        // Slot 1 is a description on the same page as slot 2.
        $this->assertSame(
            [2 => [30, false], 3 => [70, true], 4 => [70, true]],
            $result->slots('1,2,0,3,4,0', [2, 3, 4])
        );
    }
}
