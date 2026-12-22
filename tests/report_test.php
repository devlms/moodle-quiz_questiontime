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

#[\PHPUnit\Framework\Attributes\CoversNothing]
/**
 * Tests for the wiring the quiz relies on to find and show the report: strings, capability, report list.
 *
 * @package    quiz_questiontime
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class report_test extends \advanced_testcase {
    /**
     * The quiz builds its menu and settings page from strings named after the report.
     */
    public function test_strings_the_quiz_looks_up_exist(): void {
        $strings = get_string_manager();
        // In mod/quiz/lib.php quiz_extend_settings_navigation(): get_string($report, 'quiz_' . $report).
        $this->assertTrue($strings->string_exists('questiontime', 'quiz_questiontime'));
        // In mod/quiz/settings.php: get_string($report . 'report', 'quiz_' . $report).
        $this->assertTrue($strings->string_exists('questiontimereport', 'quiz_questiontime'));
    }

    /**
     * Teachers see the report in the quiz's list; students do not.
     */
    public function test_teachers_get_the_report_students_do_not(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/report/reportlib.php');
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $context = \context_module::instance($quiz->cmid);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $this->assertTrue(has_capability('quiz/questiontime:view', $context, $teacher));
        $this->assertFalse(has_capability('quiz/questiontime:view', $context, $student));

        $this->setUser($teacher);
        $this->assertContains('questiontime', quiz_report_list($context));
    }
}
