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

use core\log\sql_internal_table_reader;

/**
 * Reads a quiz's finished attempts and their quiz events from a log store Moodle can query.
 *
 * @package    quiz_questiontime
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class collector {
    /** @var string[] The quiz events used, by event name, with the short name timeline expects. */
    public const EVENTS = [
        '\\mod_quiz\\event\\attempt_viewed' => 'viewed',
        '\\mod_quiz\\event\\attempt_updated' => 'updated',
        '\\mod_quiz\\event\\attempt_autosaved' => 'autosaved',
        '\\mod_quiz\\event\\attempt_summary_viewed' => 'summary',
        '\\mod_quiz\\event\\attempt_submitted' => 'submitted',
    ];

    /** @var int How many users to ask the log about in one query. */
    private const CHUNK = 500;

    /**
     * The first enabled log store whose table can be queried, usually the standard log.
     *
     * @return sql_internal_table_reader|null Null when no such store is enabled.
     */
    public static function reader(): ?sql_internal_table_reader {
        $readers = get_log_manager()->get_readers(sql_internal_table_reader::class);
        return $readers ? reset($readers) : null;
    }

    /**
     * Finished attempts (not previews) of a quiz with the time spent on each page.
     *
     * @param \stdClass $quiz The quiz record.
     * @param int $cmid Its course module id.
     * @param int[]|null $userids Only these users' attempts (a group), or null for everyone.
     * @param int $cap The most seconds one page view can count for.
     * @return \stdClass[]|null Attempts by id, each with id, userid, attempt, layout, timestart, timefinish
     *     and timeline; null when no log store can be read.
     */
    public static function attempts(\stdClass $quiz, int $cmid, ?array $userids, int $cap): ?array {
        global $DB;
        $reader = self::reader();
        if (!$reader) {
            return null;
        }
        if ($userids === []) {
            return [];
        }
        $where = 'quiz = :quiz AND preview = 0 AND state = :state';
        $params = ['quiz' => $quiz->id, 'state' => \mod_quiz\quiz_attempt::FINISHED];
        if ($userids === null) {
            $userids = $DB->get_fieldset_select('quiz_attempts', 'DISTINCT userid', $where, $params);
        }
        sort($userids);

        // One batch of users at a time, so only one batch of log rows is in memory.
        $attempts = [];
        foreach (array_chunk($userids, self::CHUNK) as $chunk) {
            [$insql, $inparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'u');
            $batch = $DB->get_records_select(
                'quiz_attempts',
                $where . ' AND userid ' . $insql,
                $params + $inparams,
                'userid, attempt',
                'id, userid, attempt, layout, currentpage, timestart, timefinish'
            );
            $events = self::events($reader, $cmid, $batch);
            foreach ($batch as $attempt) {
                $attempt->timeline = timeline::from_events(
                    $events[$attempt->id] ?? [],
                    (int) $attempt->currentpage,
                    (int) $attempt->timefinish,
                    $cap
                );
            }
            unset($events);
            $attempts += $batch;
        }
        return $attempts;
    }

    /**
     * The quiz events of the given attempts, by their owners only, in log order.
     *
     * @param sql_internal_table_reader $reader
     * @param int $cmid
     * @param \stdClass[] $attempts With id and userid.
     * @return array[] Attempt id => list of ['name', 'time', 'page'].
     */
    public static function events(sql_internal_table_reader $reader, int $cmid, array $attempts): array {
        global $DB;
        $owners = [];
        foreach ($attempts as $attempt) {
            $owners[$attempt->id] = (int) $attempt->userid;
        }
        $result = [];
        $table = $reader->get_internal_log_table_name();
        [$eventsql, $eventparams] = $DB->get_in_or_equal(array_keys(self::EVENTS), SQL_PARAMS_NAMED, 'e');
        foreach (array_chunk(array_unique($owners), self::CHUNK) as $userids) {
            [$usersql, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
            // The userid, contextlevel, contextinstanceid columns lead the user-module index.
            $sql = "SELECT id, eventname, objectid, userid, other, timecreated
                       FROM {" . $table . "}
                      WHERE userid $usersql
                        AND contextlevel = :contextlevel
                        AND contextinstanceid = :cmid
                        AND eventname $eventsql
                   ORDER BY timecreated, id";
            $params = ['contextlevel' => CONTEXT_MODULE, 'cmid' => $cmid] + $userparams + $eventparams;
            $rows = $DB->get_recordset_sql($sql, $params);
            foreach ($rows as $row) {
                $attemptid = (int) $row->objectid;
                if (!isset($owners[$attemptid]) || $owners[$attemptid] !== (int) $row->userid) {
                    continue;
                }
                $other = self::decode_other($row->other);
                $result[$attemptid][] = [
                    'name' => self::EVENTS[$row->eventname],
                    'time' => (int) $row->timecreated,
                    'page' => isset($other['page']) ? (int) $other['page'] : null,
                ];
            }
            $rows->close();
        }
        return $result;
    }

    /**
     * Decodes a log row's other field, stored as JSON or, by older sites, serialised.
     *
     * Same rules as \tool_log\helper\reader::decode_other(), which is a trait method.
     *
     * @param string|null $other
     * @return array
     */
    private static function decode_other(?string $other): array {
        if ($other === null || $other === '') {
            return [];
        }
        if ($other === 'N;' || preg_match('~^.:~', $other)) {
            // Old log rows were stored serialised; core's own log reader decodes them the same way.
            // phpcs:ignore moodle.PHP.ForbiddenFunctions.Found
            $value = unserialize($other, ['allowed_classes' => [\stdClass::class]]);
        } else {
            $value = json_decode($other, true);
        }
        return is_array($value) ? $value : [];
    }
}
