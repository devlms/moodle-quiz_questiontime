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

use quiz_questiontime\local\collector;

#[\PHPUnit\Framework\Attributes\CoversClass(\quiz_questiontime\local\collector::class)]
/**
 * Tests for reading finished attempts and their quiz events from the standard log.
 *
 * @package    quiz_questiontime
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quiz_questiontime\local\collector
 */
final class collector_test extends \advanced_testcase {
    /** @var \stdClass */
    private \stdClass $course;
    /** @var \stdClass */
    private \stdClass $quiz;
    /** @var \stdClass */
    private \stdClass $student;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        set_config('buffersize', 0, 'logstore_standard');
        get_log_manager(true);

        $this->course = $this->getDataGenerator()->create_course();
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->quiz = $this->create_quiz($this->course);
    }

    /**
     * A quiz with three true/false questions, one per page.
     *
     * @param \stdClass $course
     * @return \stdClass
     */
    private function create_quiz(\stdClass $course): \stdClass {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $quiz = $this->getDataGenerator()->create_module(
            'quiz',
            ['course' => $course->id, 'questionsperpage' => 1, 'sumgrades' => 3]
        );
        $questions = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $questions->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        for ($page = 1; $page <= 3; $page++) {
            $question = $questions->create_question('truefalse', null, ['category' => $category->id]);
            quiz_add_quiz_question($question->id, $quiz, $page);
        }
        return $quiz;
    }

    /**
     * Starts an attempt as the given user.
     *
     * @param \stdClass $user
     * @param bool $finish Whether to submit it.
     * @return \stdClass The attempt.
     */
    private function attempt(\stdClass $user, bool $finish = true): \stdClass {
        global $DB;
        $this->setUser($user);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_quiz');
        $attempt = $generator->create_attempt($this->quiz->id, $user->id);
        if ($finish) {
            $generator->submit_responses($attempt->id, [1 => 'True'], false, true);
        }
        $this->setAdminUser();
        return $DB->get_record('quiz_attempts', ['id' => $attempt->id]);
    }

    /**
     * Writes one quiz event row straight into the standard log, with a chosen time.
     *
     * @param \stdClass $attempt
     * @param string $event Event class name without namespace, e.g. attempt_viewed.
     * @param int $time
     * @param array|null $other
     * @param int|null $userid Who did it; the attempt's owner by default.
     * @param bool $serialised Whether to store 'other' the old (serialize) way instead of JSON.
     */
    private function log(
        \stdClass $attempt,
        string $event,
        int $time,
        ?array $other = null,
        ?int $userid = null,
        bool $serialised = false
    ): void {
        global $DB;
        $context = \context_module::instance($this->quiz->cmid);
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\\mod_quiz\\event\\' . $event,
            'component' => 'mod_quiz',
            'action' => 'x',
            'target' => 'attempt',
            'objecttable' => 'quiz_attempts',
            'objectid' => $attempt->id,
            'crud' => 'r',
            'edulevel' => \core\event\base::LEVEL_PARTICIPATING,
            'contextid' => $context->id,
            'contextlevel' => CONTEXT_MODULE,
            'contextinstanceid' => $this->quiz->cmid,
            'userid' => $userid ?? $attempt->userid,
            'courseid' => $this->course->id,
            'relateduserid' => $attempt->userid,
            'anonymous' => 0,
            'other' => $other === null ? null : ($serialised ? serialize($other) : json_encode($other)),
            'timecreated' => $time,
            'origin' => 'web',
        ]);
    }

    /**
     * Seeds a clean run through three pages: 60, 40 and 90 seconds.
     *
     * @param \stdClass $attempt
     * @param bool $serialised
     */
    private function seed_three_pages(\stdClass $attempt, bool $serialised = false): void {
        global $DB;
        $DB->delete_records('logstore_standard_log', ['objectid' => $attempt->id, 'objecttable' => 'quiz_attempts']);
        $t = 1000;
        $this->log($attempt, 'attempt_viewed', $t, ['quizid' => $this->quiz->id, 'page' => 0], null, $serialised);
        $this->log($attempt, 'attempt_updated', $t + 60, ['quizid' => $this->quiz->id, 'page' => 0], null, $serialised);
        $this->log($attempt, 'attempt_viewed', $t + 60, ['quizid' => $this->quiz->id, 'page' => 0], null, $serialised);
        $this->log($attempt, 'attempt_updated', $t + 100, ['quizid' => $this->quiz->id, 'page' => 1], null, $serialised);
        $this->log($attempt, 'attempt_viewed', $t + 100, ['quizid' => $this->quiz->id, 'page' => 1], null, $serialised);
        $this->log($attempt, 'attempt_updated', $t + 190, ['quizid' => $this->quiz->id, 'page' => 2], null, $serialised);
        $this->log($attempt, 'attempt_summary_viewed', $t + 191, ['quizid' => $this->quiz->id], null, $serialised);
        $DB->update_record('quiz_attempts', ['id' => $attempt->id, 'timestart' => $t, 'timefinish' => $t + 200]);
    }

    public function test_real_quiz_events_reach_the_report(): void {
        $attempt = $this->attempt($this->student, false);
        $attemptobj = \mod_quiz\quiz_attempt::create($attempt->id);
        $this->setUser($this->student);
        $attemptobj->fire_attempt_viewed_event();
        $attemptobj->fire_attempt_autosaved_event();
        $attemptobj->fire_attempt_updated_event();
        $attemptobj->fire_attempt_summary_viewed_event();
        $this->setAdminUser();

        $events = collector::events(collector::reader(), $this->quiz->cmid, [$attempt]);

        $this->assertSame(
            ['viewed', 'autosaved', 'updated', 'summary'],
            array_column($events[$attempt->id], 'name')
        );
        $this->assertSame([0, 0, 0, null], array_column($events[$attempt->id], 'page'));
    }

    /**
     * Drives core's own event code in the order attempt.php and processattempt.php run it, Next through
     * three pages, so the result holds whatever page core writes into attempt_viewed (MDL-90028).
     */
    public function test_core_event_order_gives_each_page_its_own_time(): void {
        global $DB;
        $attempt = $this->attempt($this->student, false);
        $DB->delete_records('logstore_standard_log', ['objectid' => $attempt->id, 'objecttable' => 'quiz_attempts']);
        $this->setUser($this->student);
        for ($page = 0; $page < 3; $page++) {
            // The attempt.php order: the event first, then the current page is saved.
            $view = \mod_quiz\quiz_attempt::create($attempt->id);
            $view->fire_attempt_viewed_event();
            $view->set_currentpage($page);
            // The processattempt.php script loads the attempt again when Next is pressed.
            \mod_quiz\quiz_attempt::create($attempt->id)->fire_attempt_updated_event();
        }
        \mod_quiz\quiz_attempt::create($attempt->id)->fire_attempt_summary_viewed_event();
        $this->setAdminUser();

        $rows = $DB->get_records(
            'logstore_standard_log',
            ['objectid' => $attempt->id, 'objecttable' => 'quiz_attempts'],
            'id',
            'id'
        );
        $times = [1000, 1060, 1060, 1100, 1100, 1190, 1191];
        $this->assertCount(count($times), $rows);
        foreach (array_keys($rows) as $i => $id) {
            $DB->set_field('logstore_standard_log', 'timecreated', $times[$i], ['id' => $id]);
        }
        $DB->update_record('quiz_attempts', ['id' => $attempt->id, 'state' => \mod_quiz\quiz_attempt::FINISHED,
            'timestart' => 1000, 'timefinish' => 1200]);

        $results = collector::attempts($this->quiz, $this->quiz->cmid, null, 1800);

        $this->assertSame([0 => 60, 1 => 40, 2 => 90], $results[$attempt->id]->timeline->pages);
        $this->assertSame(0, $results[$attempt->id]->timeline->unknown);
    }

    public function test_finished_attempt_gets_time_per_slot(): void {
        $attempt = $this->attempt($this->student);
        $this->seed_three_pages($attempt);

        $results = collector::attempts($this->quiz, $this->quiz->cmid, null, 1800);

        $this->assertSame(
            [1 => [60, false], 2 => [40, false], 3 => [90, false]],
            $results[$attempt->id]->timeline->slots($results[$attempt->id]->layout)
        );
        $this->assertEquals($this->student->id, $results[$attempt->id]->userid);
    }

    public function test_old_serialised_log_rows_are_read(): void {
        $attempt = $this->attempt($this->student);
        $this->seed_three_pages($attempt, true);

        $results = collector::attempts($this->quiz, $this->quiz->cmid, null, 1800);

        $this->assertSame([0 => 60, 1 => 40, 2 => 90], $results[$attempt->id]->timeline->pages);
    }

    public function test_previews_and_unfinished_attempts_are_left_out(): void {
        global $DB;
        $finished = $this->attempt($this->student);
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $inprogress = $this->attempt($other, false);
        $third = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $preview = $this->attempt($third);
        $DB->set_field('quiz_attempts', 'preview', 1, ['id' => $preview->id]);

        $results = collector::attempts($this->quiz, $this->quiz->cmid, null, 1800);

        $this->assertSame([(int) $finished->id], array_keys($results));
        $this->assertNotContains((int) $inprogress->id, array_keys($results));
    }

    public function test_only_the_attempt_owner_events_count(): void {
        $attempt = $this->attempt($this->student);
        $this->seed_three_pages($attempt);
        // Another student with an attempt of their own, so the query does ask the log about them.
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->attempt($other);
        // Their row carrying this attempt's id (it would close page 0 early) must be ignored.
        $this->log($attempt, 'attempt_updated', 1010, ['page' => 0], (int) $other->id);

        $results = collector::attempts($this->quiz, $this->quiz->cmid, null, 1800);

        $this->assertSame([0 => 60, 1 => 40, 2 => 90], $results[$attempt->id]->timeline->pages);
    }

    public function test_events_from_another_quiz_are_ignored(): void {
        global $DB;
        $attempt = $this->attempt($this->student);
        $this->seed_three_pages($attempt);
        $otherquiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id]);
        $DB->set_field(
            'logstore_standard_log',
            'contextinstanceid',
            $otherquiz->cmid,
            ['objectid' => $attempt->id, 'eventname' => '\\mod_quiz\\event\\attempt_summary_viewed']
        );

        $events = collector::events(collector::reader(), $this->quiz->cmid, [$attempt]);

        $this->assertNotContains('summary', array_column($events[$attempt->id], 'name'));
        $this->assertCount(6, $events[$attempt->id]);
    }

    public function test_user_filter_limits_the_attempts(): void {
        $mine = $this->attempt($this->student);
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->attempt($other);

        $results = collector::attempts($this->quiz, $this->quiz->cmid, [(int) $this->student->id], 1800);

        $this->assertSame([(int) $mine->id], array_keys($results));
        $this->assertSame([], collector::attempts($this->quiz, $this->quiz->cmid, [], 1800));
    }

    public function test_attempt_with_no_log_rows_has_no_data(): void {
        global $DB;
        $attempt = $this->attempt($this->student);
        $DB->delete_records('logstore_standard_log', ['objectid' => $attempt->id, 'objecttable' => 'quiz_attempts']);

        $results = collector::attempts($this->quiz, $this->quiz->cmid, null, 1800);

        $this->assertFalse($results[$attempt->id]->timeline->hasdata);
    }

    public function test_no_reader_when_the_standard_log_is_off(): void {
        set_config('enabled_stores', '', 'tool_log');
        get_log_manager(true);

        $this->assertNull(collector::reader());
        $this->assertNull(collector::attempts($this->quiz, $this->quiz->cmid, null, 1800));
    }
}
