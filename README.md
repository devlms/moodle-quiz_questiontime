# Time on questions (quiz_questiontime)

A quiz report that shows how long students spent on each question: the median time per question across finished attempts, the middle half of attempts, and each attempt's time on every question. Download it as CSV, Excel or ODS.

Moodle's own reports show only the time for a whole attempt. Seeing which question students linger on has been requested in Moodle's tracker since 2015 ([MDL-52248](https://moodle.atlassian.net/browse/MDL-52248), "Track time spent on each quiz question", 5 votes when we checked in December 2026). The closest plugin we found, [Random question summary](https://marketplace.moodle.com/plugins/quiz_randomsummary), adds the average time for the whole attempt, not per question.

Supports Moodle 4.5 LTS to 5.3.

![The report: median time per question with a bar, the middle half of attempts, and how many attempts were measured.](docs/screenshots/report.png)

## Where the times come from

Nothing new is recorded. The report reads the quiz events Moodle already writes to the standard log: a student opening a quiz page, saving it with Next or Previous, autosaving, opening the summary page. The time between opening a page and leaving it is the time on that page.

- **One question per page gives time per question.** When a page holds several questions, each of them shows the time for the whole page, and the report says so.
- **Finished attempts only, previews left out.** Only the student's own events count.
- **Time the report cannot place is not guessed.** If a student moves between pages without the quiz saving (the browser's back button, a typed address), that time is counted in the attempt's total as "Not matched to a page", and the report says how many attempts have some.
- **A page left open counts at most 30 minutes** (a setting). The report says how many views were shortened.
- **Nothing counts after the attempt finished**, so attempts closed later by the "time is up" task do not gain time.
- **No log, no time:** attempts older than the log keeps show as no data, never as zero.

Moodle logs the page number of "attempt viewed" one page late ([MDL-90028](https://moodle.atlassian.net/browse/MDL-90028), open). The report does not rely on that number: it takes the page from the save that closes each view, so it stays right when Moodle fixes it.

## Use

Quiz > Results > Time on questions. Teachers, editing teachers and managers can see it (capability `quiz/questiontime:view`). It follows the quiz's group mode.

Site administration > Plugins > Activity modules > Quiz > Time on questions: the longest page view counted (default 30 minutes).

## Requirements

- Moodle 4.5 to 5.3.
- The Standard log turned on (Site administration > Plugins > Logging > Manage log stores). It is on by default. Without it the report says it has nothing to measure.

## What it does not do

- It measures when pages were open, not attention: a student reading another tab still counts.
- The Moodle app: it sends the same quiz events, but we have not tested it.
- No time per question inside a page with several questions.

## Privacy

The report stores nothing. It reads quiz attempts and the site log.

## Tests

- **PHPUnit:** 34 tests on Moodle 4.5 and 5.3. One drives core's own event code in the order the quiz pages run it, so a change in core shows up. Others cover the page rules above, old (serialised) log rows, other users' rows, other quizzes, groups, previews, unfinished attempts, missing logs, description items and the figures. We broke each rule on purpose to confirm a test fails.
- **Behat:** 4 scenarios on Moodle 4.5 and 5.3. A student moves forward, to the summary, back and finishes in a real browser; the teacher then sees a time for each question and nothing unmatched, with an accessibility check. Others cover no attempts yet, the log turned off, and attempts with no log rows.

## Licence

GPL v3 or later. Made by [DevLMS](https://devlms.com).
