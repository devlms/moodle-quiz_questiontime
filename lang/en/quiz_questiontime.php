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
 * English strings for quiz_questiontime.
 *
 * @package    quiz_questiontime
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['alldatamissing'] = 'The log has no page views for the finished attempts ({$a}). It may have been cleared since they were taken.';
$string['attemptnumber'] = 'Attempt';
$string['attempts'] = 'Attempts';
$string['basedon'] = 'Finished attempts with times: {$a}.';
$string['fewattempts'] = 'The middle half of attempts shows for questions with at least {$a} measured attempts.';
$string['gapcapped'] = 'Page views longer than {$a->limit}, counted as {$a->limit}: {$a->count}.';
$string['gapnodata'] = 'Attempts with no page views in the log, left out: {$a}. The log may have been cleared, or logging was off when they were taken.';
$string['gapunknown'] = 'Attempts with some time not matched to a page: {$a}. This happens when a student moves between pages without the quiz saving, for example with the browser\'s back button. That time is in the total only.';
$string['intro'] = 'How long students spent on each question, worked out from the quiz pages they opened, as recorded in the site log. Finished attempts only, previews left out.';
$string['maxview'] = 'Longest page view counted';
$string['maxview_desc'] = 'A page left open longer than this, for example by a student who walked away, counts as this long. The report says how many views were shortened.';
$string['measured'] = 'Attempts measured';
$string['median'] = 'Median';
$string['middlehalf'] = 'Middle half of attempts';
$string['noattempts'] = 'No finished attempts yet. Times appear here once students submit the quiz.';
$string['noattemptsgroup'] = 'No finished attempts in this group.';
$string['nodata'] = 'No time recorded';
$string['nolog'] = 'The site log is turned off, so this report has nothing to measure. An administrator can turn on the Standard log in Site administration > Plugins > Logging > Manage log stores.';
$string['notingroup'] = 'You are not in any group of this quiz, so there are no attempts to show.';
$string['pluginname'] = 'Time on questions';
$string['privacy:metadata'] = 'The Time on questions report stores no data. It shows data kept by the quiz and the site log.';
$string['qheader'] = 'Q{$a}';
$string['qheaderseconds'] = 'Q{$a} (seconds)';
$string['question'] = 'Question';
$string['questions'] = 'Questions';
$string['questiontime'] = 'Time on questions';
$string['questiontime:view'] = 'See the Time on questions report';
$string['questiontimereport'] = 'Time on questions';
$string['randomquestion'] = 'Random question';
$string['range'] = '{$a->low} to {$a->high}';
$string['sharedpage'] = 'Time for the whole page, which has other questions too';
$string['total'] = 'Total measured';
$string['totalseconds'] = 'Total measured (seconds)';
$string['unmatched'] = 'Not matched to a page';
$string['unmatchedseconds'] = 'Not matched to a page (seconds)';
