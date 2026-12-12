<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * AI Video Activity view page.
 *
 * @package    mod_aivideoactivity
 * @copyright  2025 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$id = optional_param('id', 0, PARAM_INT);
$a  = optional_param('a', 0, PARAM_INT);

if ($id) {
    $cm = get_coursemodule_from_id('aivideoactivity', $id, 0, false, MUST_EXIST);
    $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
    $videoactivity = $DB->get_record('aivideoactivity', ['id' => $cm->instance], '*', MUST_EXIST);
} else if ($a) {
    $videoactivity = $DB->get_record('aivideoactivity', ['id' => $a], '*', MUST_EXIST);
    $course = $DB->get_record('course', ['id' => $videoactivity->course], '*', MUST_EXIST);
    $cm = get_coursemodule_from_instance('aivideoactivity', $videoactivity->id, $course->id, false, MUST_EXIST);
    $id = $cm->id;
} else {
    throw new \moodle_exception(
        'missingparam',
        '',
        '',
        'id',
        'To access an AI Video Activity, open it from your course page. ' .
        'Direct URL access requires ?id= (course module ID) or ?a= (activity instance ID).'
    );
}

require_login($course, true, $cm);

$context = context_module::instance($cm->id);
require_capability('mod/aivideoactivity:view', $context);

$cancreate = has_capability('mod/aivideoactivity:create', $context);
$canviewreports = has_capability('mod/aivideoactivity:viewreports', $context);

// Explicitly include aiconfig lib.php if available.
$aiconfiglib = $CFG->dirroot . '/local/aiconfig/lib.php';
if (file_exists($aiconfiglib)) {
    require_once($aiconfiglib);
}

// Priority 1: Central Config (recommended for multi-plugin setups).
$siteid = '';
$apikey = '';
if (function_exists('local_aiconfig_get_siteid')) {
    $siteid = local_aiconfig_get_siteid();
}
if (function_exists('local_aiconfig_get_apikey')) {
    $apikey = local_aiconfig_get_apikey();
}

// Priority 2: Plugin settings as fallback.
if (empty($siteid)) {
    $siteid = get_config('mod_aivideoactivity', 'siteid');
}
if (empty($apikey)) {
    $apikey = get_config('mod_aivideoactivity', 'apikey');
}

// Page setup.
$PAGE->set_url('/mod/aivideoactivity/view.php', ['id' => $id]);
$PAGE->set_title(format_string($videoactivity->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');

// Trigger module viewed event.
aivideoactivity_view($videoactivity, $course, $cm, $context);

echo $OUTPUT->header();

// Check configuration. Bring your own AI: with text on the site's own AI, questions are written without LMS Labs.
$byokstate = \mod_aivideoactivity\byok::state();
$hascredentials = !empty($siteid) && !empty($apikey);
if (!$hascredentials && !$byokstate['text']) {
    echo $OUTPUT->notification(get_string('not_configured', 'mod_aivideoactivity'), 'warning');
    echo $OUTPUT->footer();
    return;
}

// Check if there are questions saved.
$questioncount = $DB->count_records('aivideoactivity_questions', ['aivideoactivityid' => $videoactivity->id]);

// Load passing grade from gradebook (authoritative source).
$gradepass = 0;
$maxgrade = isset($videoactivity->grade) ? (int)$videoactivity->grade : 100;
if ($maxgrade <= 0) {
    $maxgrade = 100;
}
require_once($CFG->libdir . '/gradelib.php');
$gradeitem = grade_item::fetch([
    'itemtype' => 'mod',
    'itemmodule' => 'aivideoactivity',
    'iteminstance' => $videoactivity->id,
    'courseid' => $course->id,
]);
if ($gradeitem && $gradeitem->gradepass > 0) {
    $gradepass = (float)$gradeitem->gradepass;
}

// The uploaded audio file, if any.
$audiourl = '';
$audiofilename = '';
$audiofiles = get_file_storage()->get_area_files($context->id, 'mod_aivideoactivity', 'audiofile', 0, 'id', false);
if ($audiofiles) {
    $audiofile = reset($audiofiles);
    $audiofilename = $audiofile->get_filename();
    $audiourl = moodle_url::make_pluginfile_url(
        $context->id,
        'mod_aivideoactivity',
        'audiofile',
        0,
        $audiofile->get_filepath(),
        $audiofile->get_filename()
    )->out(false);
}
$jsstrings = [
    'checkfailed' => get_string('js_checkfailed', 'mod_aivideoactivity'),
];

if ($cancreate) {
    // Teacher view.
    $byokparts = array_keys(array_filter($byokstate));
    $watchmode = $videoactivity->watchmode ?? 'all';
    $numquestions = [];
    for ($i = 1; $i <= 20; $i++) {
        $numquestions[] = ['n' => $i, 'label' => get_string('num_questions_option', 'mod_aivideoactivity', $i),
            'selected' => $i === 5];
    }
    $templatedata = [
        'reporturl' => $canviewreports ? (new moodle_url('/mod/aivideoactivity/report.php', ['id' => $cm->id]))->out(false) : '',
        'moreattemptsurl' => (new moodle_url('/mod/aivideoactivity/moreattempts.php', ['id' => $cm->id]))->out(false),
        'byokbadge' => $byokparts ? get_string('byok:badge_' . implode('_', $byokparts), 'mod_aivideoactivity') : '',
        'hascredentials' => $hascredentials,
        'mediatype_audio' => ($videoactivity->mediatype ?? 'video') === 'audio',
        'youtubeurl' => (string)($videoactivity->youtubeurl ?? ''),
        'audiourl' => $audiourl,
        'audiofilename' => $audiofilename,
        'transcript' => (string)($videoactivity->transcripttext ?? ''),
        'watchmode_all' => $watchmode === 'all',
        'watchmode_seconds' => $watchmode === 'seconds',
        'watchmode_none' => $watchmode === 'none',
        'watchseconds' => (int)($videoactivity->watchseconds ?? 0),
        'numquestions' => $numquestions,
        'voiceoverenabled' => !empty($videoactivity->voiceoverenabled),
        'regenhelp' => get_string($byokstate['text'] ? 'byok:regenhelp' : 'regen_free', 'mod_aivideoactivity'),
        'settingswarning' => get_string(
            $byokstate['text'] ? 'byok:settingswarning' : 'settings_warning',
            'mod_aivideoactivity'
        ),
    ];
    echo $OUTPUT->render_from_template('mod_aivideoactivity/view_teacher', $templatedata);

    // In-progress learner attempts (the editor warns before changing questions).
    $inprogresscount = $DB->count_records('aivideoactivity_attempts', [
        'aivideoactivityid' => $videoactivity->id,
        'status' => 0,
    ]);

    $PAGE->requires->js_call_amd('mod_aivideoactivity/videoactivity', 'init', [[
        'cmid' => $cm->id,
        'wwwroot' => $CFG->wwwroot,
        'isTeacher' => true,
        'strings' => $jsstrings,
        'byok' => $byokstate,
        'byokStrings' => [
            'formula' => get_string('js_byokformula', 'mod_aivideoactivity'),
            'voiceformula' => get_string('js_byokvoiceformula', 'mod_aivideoactivity'),
            'textformula' => get_string('js_byoktextformula', 'mod_aivideoactivity'),
            'regen' => get_string('js_byokregen', 'mod_aivideoactivity'),
            'nocredits' => get_string('js_byoknocredits', 'mod_aivideoactivity'),
        ],
        'questionCount' => (int)$questioncount,
        'inProgressAttempts' => (int)$inprogresscount,
        'gradePass' => $gradepass,
        'maxGrade' => $maxgrade,
        'voiceoverEnabled' => isset($videoactivity->voiceoverenabled) ? (int)$videoactivity->voiceoverenabled : 0,
        'scoringMode' => isset($videoactivity->scoringmode) ? (int)$videoactivity->scoringmode : 0,
        'voiceLanguage' => isset($videoactivity->voicelanguage) ? $videoactivity->voicelanguage : 'en-AU',
        'voiceGender' => isset($videoactivity->voicegender) ? $videoactivity->voicegender : 'female',
        'voiceStyle' => isset($videoactivity->voicestyle) ? $videoactivity->voicestyle : 'Aoede',
        'mediaType' => isset($videoactivity->mediatype) ? $videoactivity->mediatype : 'video',
        'youtubeUrl' => isset($videoactivity->youtubeurl) ? $videoactivity->youtubeurl : '',
        'audioUrl' => $audiourl,
        'audioFilename' => $audiofilename,
        'transcriptText' => isset($videoactivity->transcripttext) ? $videoactivity->transcripttext : '',
        'watchMode' => isset($videoactivity->watchmode) ? $videoactivity->watchmode : 'all',
        'watchSeconds' => isset($videoactivity->watchseconds) ? (int)$videoactivity->watchseconds : 0,
        'showVideoDuringQuiz' => !empty($videoactivity->showvideoduringquiz),
        'showChapterStamps' => !empty($videoactivity->showchapterstamps),
        'courseUrl' => (new moodle_url('/course/view.php', ['id' => $course->id]))->out(),
    ]]);
} else if ($questioncount == 0) {
    echo html_writer::div(get_string('students_view_message', 'mod_aivideoactivity'), 'alert alert-info');
} else {
    // Learner view.
    $userid = $USER->id;
    $attemptsused = aivideoactivity_count_attempts($videoactivity->id, $userid);
    $maxattempts = aivideoactivity_effective_maxattempts($videoactivity, $userid);
    $canattempt = aivideoactivity_can_attempt($videoactivity, $userid);
    $inprogress = $DB->get_record('aivideoactivity_attempts', [
        'aivideoactivityid' => $videoactivity->id,
        'userid' => $userid,
        'status' => 0,
    ]);
    $attemptslabel = get_string('attemptsused', 'mod_aivideoactivity') . ': ' . $attemptsused .
        ($maxattempts > 0 ? ' / ' . $maxattempts : ' (' . get_string('unlimited', 'mod_aivideoactivity') . ')');

    // Previous attempts.
    $attempts = $DB->get_records('aivideoactivity_attempts', [
        'aivideoactivityid' => $videoactivity->id,
        'userid' => $userid,
        'status' => 1,
    ], 'id ASC');
    if ($attempts) {
        $table = new html_table();
        $table->head = [
            get_string('attempt', 'mod_aivideoactivity'),
            get_string('score', 'mod_aivideoactivity'),
            get_string('timeended', 'mod_aivideoactivity'),
        ];
        $num = 1;
        foreach ($attempts as $a) {
            $table->data[] = [$num++, $a->correctcount . '/' . $a->totalcount, userdate($a->timeended)];
        }
        echo html_writer::tag('details', html_writer::tag('summary', get_string('review', 'mod_aivideoactivity')) .
            html_writer::table($table), ['class' => 'va-details mb-3']);
    }
    // Once a learner has finished an attempt they have already watched, so the watch gate no longer applies.
    $haspreviousattempts = !empty($attempts);
    $watchmode = $videoactivity->watchmode ?? 'all';
    $isaudio = ($videoactivity->mediatype ?? 'video') === 'audio';

    // Estimated time: the watch requirement plus about 45 seconds a question.
    $watchsec = (int)($videoactivity->watchseconds ?? 0);
    $mediasec = 0;
    if ($watchmode === 'seconds' && $watchsec > 0) {
        $mediasec = $watchsec;
    } else if ($watchmode === 'all') {
        $mediasec = 300;
    }
    $etamin = max(1, (int)ceil(($mediasec + $questioncount * 45) / 60));
    $eta = $etamin < 60 ? get_string('eta_minutes', 'mod_aivideoactivity', $etamin)
        : get_string('eta_hours', 'mod_aivideoactivity', ['h' => floor($etamin / 60), 'm' => $etamin % 60]);
    $etadetail = get_string(
        $watchmode !== 'none' ? ($isaudio ? 'eta_detail_audio' : 'eta_detail_video') : 'eta_detail_quiz',
        'mod_aivideoactivity',
        $questioncount
    );

    $templatedata = [
        'limitreached' => (!$canattempt && !$inprogress)
            ? get_string('attemptslimitreached', 'mod_aivideoactivity', $maxattempts) : '',
        'eta' => $eta,
        'etadetail' => $etadetail,
        'isaudio' => $isaudio,
        'audiourl' => $audiourl,
        'watchgate' => $watchmode !== 'none',
        'inprogressid' => $inprogress ? (int)$inprogress->id : 0,
        'startdisabled' => $watchmode !== 'none' && !$haspreviousattempts,
        'haspreviousattempts' => $haspreviousattempts,
        'attemptslabel' => $attemptslabel,
    ];
    echo $OUTPUT->render_from_template('mod_aivideoactivity/view_learner', $templatedata);

    $PAGE->requires->js_call_amd('mod_aivideoactivity/videoactivity', 'init', [[
        'cmid' => $cm->id,
        'wwwroot' => $CFG->wwwroot,
        'isTeacher' => false,
        'strings' => $jsstrings,
        'questionCount' => (int)$questioncount,
        'attemptsUsed' => $attemptsused,
        'attemptsUsedStr' => get_string('attemptsused', 'mod_aivideoactivity'),
        'attemptsUnlimitedStr' => get_string('unlimited', 'mod_aivideoactivity'),
        'maxAttempts' => $maxattempts,
        'canAttempt' => $canattempt,
        'hasInProgress' => !empty($inprogress),
        'hasPreviousAttempts' => !empty($haspreviousattempts),
        'startQuizLabel' => get_string('startquiz', 'mod_aivideoactivity'),
        'retakeQuizLabel' => get_string('retakequiz', 'mod_aivideoactivity'),
        'inProgressAttemptId' => $inprogress ? (int)$inprogress->id : null,
        'inProgressAttemptQuestion' => $inprogress ? (int)$inprogress->currentquestion : 0,
        'gradePass' => $gradepass,
        'maxGrade' => $maxgrade,
        'mediaType' => isset($videoactivity->mediatype) ? $videoactivity->mediatype : 'video',
        'youtubeUrl' => isset($videoactivity->youtubeurl) ? $videoactivity->youtubeurl : '',
        'audioUrl' => $audiourl,
        'watchMode' => isset($videoactivity->watchmode) ? $videoactivity->watchmode : 'all',
        'watchSeconds' => isset($videoactivity->watchseconds) ? (int)$videoactivity->watchseconds : 0,
        'showVideoDuringQuiz' => !empty($videoactivity->showvideoduringquiz),
        'showChapterStamps' => !empty($videoactivity->showchapterstamps),
        'scoringMode' => isset($videoactivity->scoringmode) ? (int)$videoactivity->scoringmode : 0,
        'courseUrl' => (new moodle_url('/course/view.php', ['id' => $course->id]))->out(),
    ]]);
}

echo $OUTPUT->footer();
