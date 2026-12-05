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
 * Time one attempt spent on each page, worked out from its quiz events.
 *
 * Each attempt_viewed starts a view; the next event other than an autosave ends it. The page a view showed
 * is taken from evidence that is right whether or not core logs attempt_viewed with the previous page
 * (MDL-90028): the update or autosave inside or closing the view, or the attempt's current page for its
 * last view. A view with no such evidence is kept as unknown time, never guessed.
 *
 * @package    quiz_questiontime
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class timeline {
    /** @var int[] Seconds per page, keyed by page number (from 0), in page order. */
    public array $pages = [];

    /** @var int Seconds whose page cannot be told. */
    public int $unknown = 0;

    /** @var int Views longer than the limit, counted as the limit. */
    public int $capped = 0;

    /** @var bool Whether the logs had any view of this attempt. */
    public bool $hasdata = false;

    /**
     * Works out the time per page of one attempt.
     *
     * @param array[] $events The attempt's events in log order, each ['name', 'time', 'page'], name being
     *     viewed, updated, autosaved, summary or submitted.
     * @param int $currentpage quiz_attempts.currentpage: the page of the attempt's last view.
     * @param int $timefinish quiz_attempts.timefinish, 0 while in progress. Nothing counts after it.
     * @param int $cap The most seconds one view can count for.
     * @return self
     */
    public static function from_events(array $events, int $currentpage, int $timefinish, int $cap): self {
        $result = new self();
        $views = [];
        $open = null;

        foreach ($events as $event) {
            if ($event['name'] === 'autosaved') {
                if ($open !== null && $open['evidence'] === null) {
                    $open['evidence'] = $event['page'];
                }
                continue;
            }
            if ($open !== null) {
                if ($event['name'] === 'updated') {
                    $open['evidence'] = $event['page'];
                }
                $open['end'] = $event['time'];
                $open['nextlogged'] = $event['name'] === 'viewed' ? $event['page'] : null;
                $views[] = $open;
                $open = null;
            }
            if ($event['name'] === 'viewed') {
                $result->hasdata = true;
                $open = ['start' => $event['time'], 'logged' => $event['page'], 'evidence' => null];
            }
        }
        if ($open !== null && $timefinish > 0) {
            // Finished without a closing event: the finish time ends it.
            $open['end'] = $timefinish;
            $open['nextlogged'] = null;
            $views[] = $open;
        }

        // The current page names the attempt's last view, unless a later view is still open.
        $last = $open !== null && $timefinish === 0 ? -1 : count($views) - 1;
        foreach ($views as $i => $view) {
            $end = $timefinish > 0 ? min($view['end'], $timefinish) : $view['end'];
            $seconds = max(0, $end - $view['start']);
            if ($seconds > $cap) {
                $seconds = $cap;
                $result->capped++;
            }
            $page = $view['evidence'];
            if ($page === null && $view['nextlogged'] !== null && $view['nextlogged'] === $view['logged']) {
                $page = $view['logged'];
            }
            if ($page === null && $i === $last && $view['nextlogged'] === null) {
                $page = $currentpage;
            }
            if ($page === null) {
                $result->unknown += $seconds;
            } else {
                $result->pages[$page] = ($result->pages[$page] ?? 0) + $seconds;
            }
        }
        ksort($result->pages);
        return $result;
    }

    /**
     * Time per question slot, using the attempt's own layout.
     *
     * @param string $layout quiz_attempts.layout, slots with 0 ending each page ("1,0,2,3,0").
     * @param int[]|null $counted The slots that are questions (not descriptions), or null for all.
     * @return array[] slot => [seconds, shared] for the slots on pages with known time, shared being true when
     *     the page held other questions too.
     */
    public function slots(string $layout, ?array $counted = null): array {
        $slots = [];
        $page = 0;
        $onpage = [];
        foreach (explode(',', $layout) as $slot) {
            $slot = (int) $slot;
            if ($slot !== 0 && $counted !== null && !in_array($slot, $counted)) {
                continue;
            }
            if ($slot === 0) {
                if (array_key_exists($page, $this->pages)) {
                    foreach ($onpage as $s) {
                        $slots[$s] = [$this->pages[$page], count($onpage) > 1];
                    }
                }
                $onpage = [];
                $page++;
            } else {
                $onpage[] = $slot;
            }
        }
        return $slots;
    }
}
