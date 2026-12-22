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

namespace quiz_questiontime\output;

use html_writer;
use moodle_url;
use quiz_questiontime\local\summary;

/**
 * One row per finished attempt with its time on each question, sortable, paged and downloadable.
 *
 * @package    quiz_questiontime
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class attempts_table extends \core_table\flexible_table {
    /** @var int[] Question number by slot, in quiz order. */
    protected array $numbers;

    /**
     * Sets up the columns.
     *
     * @param moodle_url $baseurl The report URL.
     * @param int[] $numbers Question number by slot, in quiz order.
     * @param string $download The download format asked for, or ''.
     * @param string $filename Download file name.
     */
    public function __construct(moodle_url $baseurl, array $numbers, string $download, string $filename) {
        parent::__construct('quiz_questiontime-attempts');
        $this->numbers = $numbers;
        $this->is_downloading($download, $filename, get_string('pluginname', 'quiz_questiontime'));
        $this->is_downloadable(true);
        $this->show_download_buttons_at([TABLE_P_BOTTOM]);

        $seconds = $this->is_downloading() ? 'seconds' : '';
        $columns = ['fullname', 'attempt', 'total'];
        $headers = [get_string('name'), get_string('attemptnumber', 'quiz_questiontime'),
            get_string('total' . $seconds, 'quiz_questiontime')];
        foreach ($numbers as $slot => $number) {
            $columns[] = 'q' . $slot;
            $headers[] = get_string('qheader' . $seconds, 'quiz_questiontime', $number);
        }
        $columns[] = 'unknown';
        $headers[] = get_string('unmatched' . $seconds, 'quiz_questiontime');
        $this->define_columns($columns);
        $this->define_headers($headers);
        $this->define_baseurl($baseurl);
        $this->sortable(true, 'lastname');
        $this->set_attribute('class', 'table generaltable quiz_questiontime-attempts');
        foreach (array_slice($columns, 1) as $column) {
            $this->column_class($column, 'quiz_questiontime-num');
        }
    }

    /**
     * Builds, sorts and prints the rows.
     *
     * @param \stdClass[] $attempts From collector::attempts().
     * @param \stdClass[] $users By id, with name fields.
     * @param int[] $counted The question slots.
     * @param int $perpage
     */
    public function output(array $attempts, array $users, array $counted, int $perpage): void {
        $rows = [];
        foreach ($attempts as $attempt) {
            $user = $users[$attempt->userid] ?? null;
            if (!$user) {
                continue;
            }
            $row = clone $user;
            $row->userid = $user->id;
            $row->attemptid = $attempt->id;
            $row->attempt = (int) $attempt->attempt;
            $timeline = $attempt->timeline;
            $row->total = $timeline->hasdata ? array_sum($timeline->pages) + $timeline->unknown : null;
            $row->unknown = $timeline->hasdata ? $timeline->unknown : null;
            $slots = $timeline->slots($attempt->layout, $counted);
            foreach ($counted as $slot) {
                $row->{'q' . $slot} = isset($slots[$slot]) ? $slots[$slot][0] : null;
            }
            $rows[] = $row;
        }

        if (!$this->is_downloading()) {
            $this->pagesize($perpage, count($rows));
        }
        $this->setup();
        $rows = $this->sort_rows($rows);
        if (!$this->is_downloading()) {
            $rows = array_slice($rows, $this->get_page_start(), $this->get_page_size());
        }
        $this->format_and_add_array_of_rows($rows, false);
        $this->finish_output();
    }

    /**
     * Sorts rows by the columns the teacher picked. Missing times go last.
     *
     * @param \stdClass[] $rows
     * @return \stdClass[]
     */
    protected function sort_rows(array $rows): array {
        $sort = $this->get_sort_columns();
        usort($rows, function ($a, $b) use ($sort): int {
            foreach ($sort as $column => $direction) {
                $x = $a->$column ?? null;
                $y = $b->$column ?? null;
                if ($x === $y) {
                    continue;
                }
                if ($x === null || $y === null) {
                    return $x === null ? 1 : -1;
                }
                $result = is_string($x) ? \core_text::strtolower($x) <=> \core_text::strtolower($y) : $x <=> $y;
                if ($result) {
                    return $direction == SORT_DESC ? -$result : $result;
                }
            }
            return $a->attemptid <=> $b->attemptid;
        });
        return $rows;
    }

    /**
     * Attempt number, linked to its review.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_attempt($row): string {
        if ($this->is_downloading()) {
            return (string) $row->attempt;
        }
        return html_writer::link(new moodle_url('/mod/quiz/review.php', ['attempt' => $row->attemptid]), $row->attempt);
    }

    /**
     * Total measured time.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_total($row): string {
        return $this->time($row->total);
    }

    /**
     * Time not matched to a page.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_unknown($row): string {
        return $this->time($row->unknown);
    }

    /**
     * Question columns.
     *
     * @param string $column
     * @param \stdClass $row
     * @return string|null
     */
    public function other_cols($column, $row) {
        if (preg_match('/^q\d+$/', $column)) {
            return $this->time($row->$column);
        }
        return null;
    }

    /**
     * A time cell: seconds in downloads, m:ss on screen, a marked gap when there is no time.
     *
     * @param int|null $seconds
     * @return string
     */
    protected function time(?int $seconds): string {
        if ($this->is_downloading()) {
            return $seconds === null ? '' : (string) $seconds;
        }
        if ($seconds === null) {
            return html_writer::span('-', 'text-muted', ['aria-hidden' => 'true']) .
                html_writer::span(get_string('nodata', 'quiz_questiontime'), 'quiz_questiontime-sronly');
        }
        return summary::duration($seconds);
    }
}
