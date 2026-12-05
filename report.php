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

/**
 * Time on questions report.
 *
 * @package    quiz_questiontime
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_quiz\local\reports\report_base;
use quiz_questiontime\local\collector;
use quiz_questiontime\local\summary;
use quiz_questiontime\output\attempts_table;

/**
 * Shows how long finished attempts spent on each question, worked out from the site log.
 *
 * @package    quiz_questiontime
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quiz_questiontime_report extends report_base {
    /** @var int Attempts per page of the attempts table. */
    public const PER_PAGE = 50;

    /** @var int Fewer measured attempts than this show no middle half. */
    public const MIN_FOR_RANGE = 4;

    /**
     * Displays the report.
     *
     * @param stdClass $quiz
     * @param stdClass $cm
     * @param stdClass $course
     * @return bool
     */
    public function display($quiz, $cm, $course) {
        global $DB, $OUTPUT;

        $context = context_module::instance($cm->id);
        require_capability('quiz/questiontime:view', $context);
        $cap = (int) get_config('quiz_questiontime', 'maxview') ?: 30 * MINSECS;
        $baseurl = new moodle_url('/mod/quiz/report.php', ['id' => $cm->id, 'mode' => 'questiontime']);

        $questions = quiz_report_get_significant_questions($quiz);
        $counted = array_keys($questions);
        $numbers = [];
        foreach ($questions as $slot => $question) {
            $numbers[$slot] = $question->displaynumber;
        }

        $currentgroup = $this->get_current_group($cm, $course, $context);
        $userids = null;
        if ($currentgroup == self::NO_GROUPS_ALLOWED) {
            $userids = [];
        } else if ($currentgroup) {
            $userids = array_map('intval', array_keys(groups_get_members($currentgroup, 'u.id')));
        }
        $attempts = collector::attempts($quiz, $cm->id, $userids, $cap);

        $filename = quiz_report_download_filename(
            get_string('pluginname', 'quiz_questiontime'),
            $course->shortname,
            $quiz->name
        );
        $table = new attempts_table($baseurl, $numbers, optional_param('download', '', PARAM_ALPHA), $filename);
        if ($table->is_downloading() && $attempts) {
            $table->output($attempts, $this->users($attempts), $counted, self::PER_PAGE);
        }

        $this->print_header_and_tabs($cm, $course, $quiz, 'questiontime');
        if (groups_get_activity_groupmode($cm)) {
            groups_print_activity_menu($cm, $baseurl->out());
        }

        if ($attempts === null) {
            echo $OUTPUT->notification(get_string('nolog', 'quiz_questiontime'), 'warning', false);
            return true;
        }
        if ($currentgroup == self::NO_GROUPS_ALLOWED) {
            echo $OUTPUT->notification(get_string('notingroup', 'quiz_questiontime'), 'info', false);
            return true;
        }
        if (!$attempts) {
            $message = $currentgroup ? 'noattemptsgroup' : 'noattempts';
            echo $OUTPUT->notification(get_string($message, 'quiz_questiontime'), 'info', false);
            return true;
        }

        $gaps = summary::gaps($attempts);
        if ($gaps['nodata'] === $gaps['attempts']) {
            echo $OUTPUT->notification(get_string('alldatamissing', 'quiz_questiontime', $gaps['attempts']), 'info', false);
            return true;
        }

        echo $OUTPUT->render_from_template(
            'quiz_questiontime/summary',
            $this->summary_context($quiz, $questions, summary::per_slot($attempts, $counted), $gaps, $cap)
        );
        echo $OUTPUT->heading(get_string('attempts', 'quiz_questiontime'), 3, 'h4 mt-4');
        $table->output($attempts, $this->users($attempts), $counted, self::PER_PAGE);
        return true;
    }

    /**
     * The template data for the intro, the gaps and the questions table.
     *
     * @param stdClass $quiz
     * @param stdClass[] $questions From quiz_report_get_significant_questions().
     * @param stdClass[] $figures From summary::per_slot().
     * @param int[] $gaps From summary::gaps().
     * @param int $cap
     * @return array
     */
    protected function summary_context(stdClass $quiz, array $questions, array $figures, array $gaps, int $cap): array {
        global $DB;
        $fixed = [];
        foreach ($questions as $question) {
            if ($question->qtype !== 'random' && empty($question->random) && $question->id) {
                $fixed[] = $question->id;
            }
        }
        $names = $fixed ? $DB->get_records_list('question', 'id', $fixed, '', 'id, name') : [];
        $longest = max(1, max(array_map(fn($f) => (int) $f->median, $figures)));

        $rows = [];
        foreach ($questions as $slot => $question) {
            $figure = $figures[$slot];
            $name = isset($names[$question->id]) ? format_string($names[$question->id]->name) :
                get_string('randomquestion', 'quiz_questiontime');
            $range = null;
            if ($figure->measured >= self::MIN_FOR_RANGE) {
                $range = get_string(
                    'range',
                    'quiz_questiontime',
                    ['low' => summary::duration($figure->low), 'high' => summary::duration($figure->high)]
                );
            }
            $rows[] = [
                'number' => $question->displaynumber,
                'name' => $name,
                'shared' => $figure->shared,
                'hasmedian' => $figure->median !== null,
                'median' => $figure->median === null ? '' : summary::duration($figure->median),
                'bar' => $figure->median === null ? 0 : round(100 * $figure->median / $longest),
                'range' => $range,
                'measured' => $figure->measured,
            ];
        }

        $notes = [];
        if ($gaps['nodata']) {
            $notes[] = get_string('gapnodata', 'quiz_questiontime', $gaps['nodata']);
        }
        if ($gaps['withunknown']) {
            $notes[] = get_string('gapunknown', 'quiz_questiontime', $gaps['withunknown']);
        }
        if ($gaps['capped']) {
            $notes[] = get_string(
                'gapcapped',
                'quiz_questiontime',
                ['limit' => format_time($cap), 'count' => $gaps['capped']]
            );
        }

        $hasrange = (bool) array_filter(array_column($rows, 'range'));
        if (!$hasrange) {
            $notes[] = get_string('fewattempts', 'quiz_questiontime', self::MIN_FOR_RANGE);
        }

        return [
            'hasrange' => $hasrange,
            'intro' => get_string('intro', 'quiz_questiontime'),
            'basedon' => get_string('basedon', 'quiz_questiontime', $gaps['attempts'] - $gaps['nodata']),
            'notes' => $notes,
            'hasnotes' => (bool) $notes,
            'questions' => $rows,
            'fewattempts' => get_string('fewattempts', 'quiz_questiontime', self::MIN_FOR_RANGE),
        ];
    }

    /**
     * Name fields of the attempts' users.
     *
     * @param stdClass[] $attempts
     * @return stdClass[] By id.
     */
    protected function users(array $attempts): array {
        global $DB;
        $ids = array_unique(array_column($attempts, 'userid'));
        $fields = \core_user\fields::for_name()->get_sql('', false, '', '', false)->selects;
        return $DB->get_records_list('user', 'id', $ids, '', 'id, ' . $fields);
    }
}
