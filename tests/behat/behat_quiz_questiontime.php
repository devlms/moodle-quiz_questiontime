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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../../lib/behat/behat_base.php');

/**
 * Behat steps for quiz_questiontime.
 *
 * @package    quiz_questiontime
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_quiz_questiontime extends behat_base {
    /**
     * Lets features say: I am on the "Quiz 1" "quiz_questiontime > Report" page.
     *
     * @param string $type Page type: Report.
     * @param string $identifier The quiz name.
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        if (strtolower($type) !== 'report') {
            throw new Exception('Unknown page type "' . $type . '" for quiz_questiontime');
        }
        $cm = $this->get_cm_by_quiz_name($identifier);
        return new moodle_url('/mod/quiz/report.php', ['id' => $cm->id, 'mode' => 'questiontime']);
    }

    /**
     * The course module of a quiz, by name.
     *
     * @param string $name
     * @return stdClass
     */
    protected function get_cm_by_quiz_name(string $name): stdClass {
        global $DB;
        $quiz = $DB->get_record('quiz', ['name' => $name], 'id, course', MUST_EXIST);
        return get_coursemodule_from_instance('quiz', $quiz->id, $quiz->course, false, MUST_EXIST);
    }
}
