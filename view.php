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
 * @copyright  2025 Essay Grader AI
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

// Add CSS.
$PAGE->requires->css('/mod/aivideoactivity/styles.css');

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

// Show different views based on capability.
if ($cancreate) {
    // Teacher/creator view - show navigation links.
    echo html_writer::start_div('va-teacher-nav mb-3');
    if ($canviewreports) {
        $reporturl = new moodle_url('/mod/aivideoactivity/report.php', ['id' => $cm->id]);
        echo html_writer::link(
            $reporturl,
            get_string('attemptsreport', 'mod_aivideoactivity'),
            ['class' => 'btn btn-secondary mr-2']
        );

        $moreattemptsurl = new moodle_url('/mod/aivideoactivity/moreattempts.php', ['id' => $cm->id]);
        echo html_writer::link(
            $moreattemptsurl,
            get_string('moreattempts', 'mod_aivideoactivity'),
            ['class' => 'btn btn-secondary']
        );
    }
    echo html_writer::end_div();
    echo '    <div id="va-app" class="va-container">' . "\n";

        // Bring your own AI: say which work runs on the site's own AI, and drop the credits badge when no
        // LMS Labs credentials are set (nothing is charged to credits then).
        $byokparts = array_keys(array_filter($byokstate));
    if ($byokparts) {
        echo html_writer::tag(
            'div',
            html_writer::tag('i', '', ['class' => 'fa fa-microchip', 'aria-hidden' => 'true']) .
                html_writer::span(get_string('byok:badge', 'mod_aivideoactivity'), 'va-byok-badge-label') .
                html_writer::span(
                    get_string('byok:badge_' . implode('_', $byokparts), 'mod_aivideoactivity'),
                    'va-byok-badge-detail'
                ),
            ['class' => 'va-byok-badge', 'data-testid' => 'badge-byok']
        );
    }
    echo '        <!-- Credits Badge (Teachers Only) -->' . "\n";
    echo '        <div class="va-credits-badge"';

    echo $hascredentials ? '' : ' style="display: none;"';
    echo '>' . "\n";
    echo '            <svg class="va-credits-icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16"' .
        ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"' .
        ' stroke-linejoin="round">' . "\n";
    echo '                <circle cx="12" cy="12" r="10"/>' . "\n";
    echo '                <path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"/>' . "\n";
    echo '                <path d="M12 18V6"/>' . "\n";
    echo '            </svg>' . "\n";
    echo '            <span id="va-credit-balance">--</span>' . "\n";
    echo '            <span class="va-credits-label">';

    echo get_string('credits_label', 'mod_aivideoactivity');
    echo '</span>' . "\n";
    echo '        </div>' . "\n";
    echo '        <!-- Main Form -->' . "\n";
    echo '        <div id="va-form-section" class="va-card">' . "\n";
    echo '            <h3 class="va-card-title">';

    echo get_string('page_heading', 'mod_aivideoactivity');
    echo '</h3>' . "\n";
    echo '            <p class="va-intro">';

    echo get_string('page_intro', 'mod_aivideoactivity');
    echo '</p>' . "\n";
    echo '            <form id="va-form" onsubmit="return false;">' . "\n";
    echo '                <!-- Media Type Selector -->' . "\n";
    echo '                <div class="va-form-group">' . "\n";
    echo '                    <label for="va-media-type" class="va-label">';

    echo get_string('mediatype', 'mod_aivideoactivity');
    echo '</label>' . "\n";
    echo '                    <select id="va-media-type" class="va-select">' . "\n";
    echo '                        <option value="video" ';

    echo (!isset($videoactivity->mediatype) || $videoactivity->mediatype === 'video') ? 'selected' : '';
    echo '>';

    echo get_string('mediatype_video', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        <option value="audio" ';

    echo (isset($videoactivity->mediatype) && $videoactivity->mediatype === 'audio') ? 'selected' : '';
    echo '>';

    echo get_string('mediatype_audio', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                    </select>' . "\n";
    echo '                    <small class="va-help">';

    echo get_string('mediatype_help', 'mod_aivideoactivity');
    echo '</small>' . "\n";
    echo '                </div>' . "\n";
    echo '                <!-- YouTube URL Input (video mode) -->' . "\n";
    echo '                <div class="va-form-group" id="va-youtube-url-group">' . "\n";
    echo '                    <label for="va-youtube-url" class="va-label">';

    echo get_string('youtubeurl', 'mod_aivideoactivity');
    echo '</label>' . "\n";
    echo '                    <input type="url" id="va-youtube-url" class="va-input"' . "\n";
    echo '                        placeholder="';

    echo get_string('youtubeurl_placeholder', 'mod_aivideoactivity');
    echo '"' . "\n";
    echo '                        value="';

    echo s(isset($videoactivity->youtubeurl) ? $videoactivity->youtubeurl : '');
    echo '">' . "\n";
    echo '                    <small class="va-help">';

    echo get_string('youtubeurl_help', 'mod_aivideoactivity');
    echo '</small>' . "\n";
    echo '                    <div id="va-youtube-preview" class="va-youtube-preview" style="display: none;"></div>' . "\n";
    echo '                </div>' . "\n";
    echo '                <!-- Audio File Info (audio mode) -->' . "\n";
    echo '                <div class="va-form-group" id="va-audio-url-group" style="display: none;">' . "\n";
    echo '                    <label class="va-label">';

    echo get_string('audiofile', 'mod_aivideoactivity');
    echo '</label>' . "\n";

                    $teacherfs = get_file_storage();
                    $teacheraudiofiles = $teacherfs->get_area_files(
                        $context->id,
                        'mod_aivideoactivity',
                        'audiofile',
                        0,
                        'id',
                        false
                    );
                    $teacheraudiourl = '';
                    $teacheraudiofilename = '';
    if ($teacheraudiofiles) {
        $taf = reset($teacheraudiofiles);
        $teacheraudiofilename = $taf->get_filename();
        $teacheraudiourl = moodle_url::make_pluginfile_url(
            $context->id,
            'mod_aivideoactivity',
            'audiofile',
            0,
            $taf->get_filepath(),
            $taf->get_filename()
        )->out(false);
    }

    if ($teacheraudiourl) {
        echo '                        <div class="va-audio-file-info">' . "\n";
        echo '                            <span class="va-audio-filename">' . "\n";
        echo '                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"' .
            ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"' .
            ' stroke-linejoin="round" style="vertical-align: middle; margin-right: 4px;">' . "\n";
        echo '                                    <path d="M9 18V5l12-2v13"/>' . "\n";
        echo '                                    <circle cx="6" cy="18" r="3"/>' . "\n";
        echo '                                    <circle cx="18" cy="16" r="3"/>' . "\n";
        echo '                                </svg>' . "\n";

        echo s($teacheraudiofilename);
        echo '                            </span>' . "\n";
        echo '                            <audio controls preload="metadata" style="width: 100%; margin-top: 8px;">' . "\n";
        echo '                                <source src="';

        echo s($teacheraudiourl);
        echo '">' . "\n";
        echo '                            </audio>' . "\n";
        echo '                        </div>' . "\n";
    } else {
        echo '                        <div class="va-audio-no-file">' . "\n";
        echo '                            <p style="color: var(--va-text-muted, #6b7280); font-style:' .
            ' italic;">No audio file uploaded. Go to the activity settings to upload an audio file (MP3,' .
            ' WAV, OGG, M4A, AAC, FLAC, and more).</p>' . "\n";
        echo '                        </div>' . "\n";
    }
    echo '                    <small class="va-help">';

    echo get_string('audiofile_teacher_help', 'mod_aivideoactivity');
    echo '</small>' . "\n";
    echo '                </div>' . "\n";
    echo '                <!-- Transcript Textarea -->' . "\n";
    echo '                <div class="va-form-group">' . "\n";
    echo '                    <label for="va-transcript" class="va-label">';

    echo get_string('transcript_label', 'mod_aivideoactivity');
    echo '</label>' . "\n";
    echo '                    <textarea id="va-transcript" class="va-textarea" rows="8"' . "\n";
    echo '                        placeholder="';

    echo get_string('transcript_placeholder', 'mod_aivideoactivity');
    echo '">';

    echo s(isset($videoactivity->transcripttext) ? $videoactivity->transcripttext : '');
    echo '</textarea>' . "\n";
    echo '                    <small class="va-help">Paste the video transcript here before generating' .
        ' questions. To get a YouTube transcript: open the video, click the three-dot menu below the' .
        ' video, and select "Show transcript" — then copy and paste it here.</small>' . "\n";
    echo '                    <div id="va-transcript-cost-info" class="va-transcript-cost-info" style="display: none;">' . "\n";
    echo '                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"' .
        ' width="16" height="16" style="flex-shrink:0;">' . "\n";
    echo '                            <circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>' . "\n";
    echo '                        </svg>' . "\n";
    echo '                        <span><strong id="va-transcript-word-count">0</strong> words &mdash; <strong' .
        ' id="va-transcript-credit-cost">5</strong> credits (5 credits per 150 words, minimum 5)</span>' . "\n";
    echo '                    </div>' . "\n";
    echo '                </div>' . "\n";
    echo '                <!-- Watch Mode Dropdown -->' . "\n";
    echo '                <div class="va-form-group">' . "\n";
    echo '                    <label for="va-watch-mode" class="va-label">';

    echo get_string('watchmode', 'mod_aivideoactivity');
    echo '</label>' . "\n";
    echo '                    <select id="va-watch-mode" class="va-select">' . "\n";
    echo '                        <option value="all" ';

    echo (isset($videoactivity->watchmode) && $videoactivity->watchmode === 'all') ? 'selected' : '';
    echo '>';

    echo get_string('watchmode_all', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        <option value="seconds" ';

    echo (isset($videoactivity->watchmode) && $videoactivity->watchmode === 'seconds') ? 'selected' : '';
    echo '>';

    echo get_string('watchmode_seconds', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        <option value="none" ';

    echo (isset($videoactivity->watchmode) && $videoactivity->watchmode === 'none') ? 'selected' : '';
    echo '>';

    echo get_string('watchmode_none', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                    </select>' . "\n";
    echo '                    <small class="va-help">';

    echo get_string('watchmode_help', 'mod_aivideoactivity');
    echo '</small>' . "\n";
    echo '                </div>' . "\n";
    echo '                <!-- Watch Seconds Input (only visible when mode=seconds) -->' . "\n";
    echo '                <div class="va-form-group" id="va-watch-seconds-field" ';

    echo (!isset($videoactivity->watchmode) || $videoactivity->watchmode !== 'seconds') ? 'style="display:none;"' : '';
    echo '>' . "\n";
    echo '                    <label for="va-watch-seconds" class="va-label">';

    echo get_string('watchseconds', 'mod_aivideoactivity');
    echo '</label>' . "\n";
    echo '                    <input type="number" id="va-watch-seconds" class="va-input" min="1" max="9999"' . "\n";
    echo '                        value="';

    echo (int)(isset($videoactivity->watchseconds) ? $videoactivity->watchseconds : 0);
    echo '">' . "\n";
    echo '                    <small class="va-help">';

    echo get_string('watchseconds_help', 'mod_aivideoactivity');
    echo '</small>' . "\n";
    echo '                </div>' . "\n";
    echo '                <!-- Number of Questions -->' . "\n";
    echo '                <div class="va-form-group">' . "\n";
    echo '                    <label for="va-num-questions" class="va-label">';

    echo get_string('num_questions_label', 'mod_aivideoactivity');
    echo '</label>' . "\n";
    echo '                    <select id="va-num-questions" class="va-select">' . "\n";

    for ($i = 1; $i <= 20; $i++) {
        echo '                            <option value="';

        echo $i;
        echo '" ';

        echo ($i === 5) ? 'selected' : '';
        echo '>';

        echo $i;
        echo ' questions</option>' . "\n";
    }
    echo '                    </select>' . "\n";
    echo '                    <small class="va-help">';

    echo get_string('num_questions_help', 'mod_aivideoactivity');
    echo '</small>' . "\n";
    echo '                </div>' . "\n";
    echo '                <!-- Question Style -->' . "\n";
    echo '                <div class="va-form-group">' . "\n";
    echo '                    <label for="va-question-type" class="va-label">';

    echo get_string('question_type_label', 'mod_aivideoactivity');
    echo '</label>' . "\n";
    echo '                    <select id="va-question-type" class="va-select">' . "\n";
    echo '                        <option value="application" selected>';

    echo get_string('question_type_application', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        <option value="scenario">';

    echo get_string('question_type_scenario', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        <option value="mixed">';

    echo get_string('question_type_mixed', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                    </select>' . "\n";
    echo '                    <small class="va-help">';

    echo get_string('question_type_help', 'mod_aivideoactivity');
    echo '</small>' . "\n";
    echo '                </div>' . "\n";
    echo '                <!-- Question Formats (checkboxes) -->' . "\n";
    echo '                <div class="va-form-group">' . "\n";
    echo '                    <label class="va-label">';

    echo get_string('question_formats_label', 'mod_aivideoactivity');
    echo '</label>' . "\n";
    echo '                    <div class="va-format-grid">' . "\n";
    echo '                        <label class="va-format-option">' . "\n";
    echo '                            <input type="checkbox" id="va-format-mcq" value="mcq" checked>' . "\n";
    echo '                            <span class="va-format-check"></span>' . "\n";
    echo '                            <span class="va-format-info">' . "\n";
    echo '                                <span class="va-format-name">';

    echo get_string('format_mcq', 'mod_aivideoactivity');
    echo '</span>' . "\n";
    echo '                                <span class="va-format-desc">';

    echo get_string('format_mcq_desc', 'mod_aivideoactivity');
    echo '</span>' . "\n";
    echo '                            </span>' . "\n";
    echo '                        </label>' . "\n";
    echo '                        <label class="va-format-option">' . "\n";
    echo '                            <input type="checkbox" id="va-format-cardselect" value="cardselect" checked>' . "\n";
    echo '                            <span class="va-format-check"></span>' . "\n";
    echo '                            <span class="va-format-info">' . "\n";
    echo '                                <span class="va-format-name">';

    echo get_string('format_cardselect', 'mod_aivideoactivity');
    echo '</span>' . "\n";
    echo '                                <span class="va-format-desc">';

    echo get_string('format_cardselect_desc', 'mod_aivideoactivity');
    echo '</span>' . "\n";
    echo '                            </span>' . "\n";
    echo '                        </label>' . "\n";
    echo '                        <label class="va-format-option">' . "\n";
    echo '                            <input type="checkbox" id="va-format-matching" value="matching" checked>' . "\n";
    echo '                            <span class="va-format-check"></span>' . "\n";
    echo '                            <span class="va-format-info">' . "\n";
    echo '                                <span class="va-format-name">';

    echo get_string('format_matching', 'mod_aivideoactivity');
    echo '</span>' . "\n";
    echo '                                <span class="va-format-desc">';

    echo get_string('format_matching_desc', 'mod_aivideoactivity');
    echo '</span>' . "\n";
    echo '                            </span>' . "\n";
    echo '                        </label>' . "\n";
    echo '                        <label class="va-format-option">' . "\n";
    echo '                            <input type="checkbox" id="va-format-ordering" value="ordering" checked>' . "\n";
    echo '                            <span class="va-format-check"></span>' . "\n";
    echo '                            <span class="va-format-info">' . "\n";
    echo '                                <span class="va-format-name">';

    echo get_string('format_ordering', 'mod_aivideoactivity');
    echo '</span>' . "\n";
    echo '                                <span class="va-format-desc">';

    echo get_string('format_ordering_desc', 'mod_aivideoactivity');
    echo '</span>' . "\n";
    echo '                            </span>' . "\n";
    echo '                        </label>' . "\n";
    echo '                        <label class="va-format-option">' . "\n";
    echo '                            <input type="checkbox" id="va-format-columnsort" value="columnsort" checked>' . "\n";
    echo '                            <span class="va-format-check"></span>' . "\n";
    echo '                            <span class="va-format-info">' . "\n";
    echo '                                <span class="va-format-name">';

    echo get_string('format_columnsort', 'mod_aivideoactivity');
    echo '</span>' . "\n";
    echo '                                <span class="va-format-desc">';

    echo get_string('format_columnsort_desc', 'mod_aivideoactivity');
    echo '</span>' . "\n";
    echo '                            </span>' . "\n";
    echo '                        </label>' . "\n";
    echo '                        <label class="va-format-option">' . "\n";
    echo '                            <input type="checkbox" id="va-format-categorysort" value="categorysort" checked>' . "\n";
    echo '                            <span class="va-format-check"></span>' . "\n";
    echo '                            <span class="va-format-info">' . "\n";
    echo '                                <span class="va-format-name">';

    echo get_string('format_categorysort', 'mod_aivideoactivity');
    echo '</span>' . "\n";
    echo '                                <span class="va-format-desc">';

    echo get_string('format_categorysort_desc', 'mod_aivideoactivity');
    echo '</span>' . "\n";
    echo '                            </span>' . "\n";
    echo '                        </label>' . "\n";
    echo '                        <label class="va-format-option">' . "\n";
    echo '                            <input type="checkbox" id="va-format-flashcards" value="flashcards" checked>' . "\n";
    echo '                            <span class="va-format-check"></span>' . "\n";
    echo '                            <span class="va-format-info">' . "\n";
    echo '                                <span class="va-format-name">';

    echo get_string('format_flashcards', 'mod_aivideoactivity');
    echo '</span>' . "\n";
    echo '                                <span class="va-format-desc">';

    echo get_string('format_flashcards_desc', 'mod_aivideoactivity');
    echo '</span>' . "\n";
    echo '                            </span>' . "\n";
    echo '                        </label>' . "\n";
    echo '                        <label class="va-format-option">' . "\n";
    echo '                            <input type="checkbox" id="va-format-truefalseswipe" value="truefalseswipe" checked>' . "\n";
    echo '                            <span class="va-format-check"></span>' . "\n";
    echo '                            <span class="va-format-info">' . "\n";
    echo '                                <span class="va-format-name">';

    echo get_string('format_truefalseswipe', 'mod_aivideoactivity');
    echo '</span>' . "\n";
    echo '                                <span class="va-format-desc">';

    echo get_string('format_truefalseswipe_desc', 'mod_aivideoactivity');
    echo '</span>' . "\n";
    echo '                            </span>' . "\n";
    echo '                        </label>' . "\n";
    echo '                        <label class="va-format-option">' . "\n";
    echo '                            <input type="checkbox" id="va-format-fillinblank" value="fillinblank" checked>' . "\n";
    echo '                            <span class="va-format-check"></span>' . "\n";
    echo '                            <span class="va-format-info">' . "\n";
    echo '                                <span class="va-format-name">';

    echo get_string('format_fillinblank', 'mod_aivideoactivity');
    echo '</span>' . "\n";
    echo '                                <span class="va-format-desc">';

    echo get_string('format_fillinblank_desc', 'mod_aivideoactivity');
    echo '</span>' . "\n";
    echo '                            </span>' . "\n";
    echo '                        </label>' . "\n";
    echo '                    </div>' . "\n";
    echo '                    <small class="va-help">';

    echo get_string('question_formats_help', 'mod_aivideoactivity');
    echo '</small>' . "\n";
    echo '                </div>' . "\n";
    echo '                <div class="va-form-group">' . "\n";
    echo '                    <label for="va-bloom-level" class="va-label">';

    echo get_string('bloom_level_label', 'mod_aivideoactivity');
    echo '</label>' . "\n";
    echo '                    <select id="va-bloom-level" class="va-select">' . "\n";
    echo '                        <option value="1">';

    echo get_string('bloom_level_1', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        <option value="2">';

    echo get_string('bloom_level_2', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        <option value="3" selected>';

    echo get_string('bloom_level_3', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        <option value="4">';

    echo get_string('bloom_level_4', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        <option value="5">';

    echo get_string('bloom_level_5', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        <option value="6">';

    echo get_string('bloom_level_6', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                    </select>' . "\n";
    echo '                    <small class="va-help">';

    echo get_string('bloom_level_help', 'mod_aivideoactivity');
    echo '</small>' . "\n";
    echo '                </div>' . "\n";
    echo '                <div class="va-form-group">' . "\n";
    echo '                    <label for="va-extra-instructions" class="va-label">';

    echo get_string('extra_instructions_label', 'mod_aivideoactivity');
    echo '</label>' . "\n";
    echo '                    <textarea id="va-extra-instructions" class="va-textarea" rows="3" maxlength="2000" placeholder="';

    echo get_string('extra_instructions_placeholder', 'mod_aivideoactivity');
    echo '"></textarea>' . "\n";
    echo '                    <small class="va-help">';

    echo get_string('extra_instructions_help', 'mod_aivideoactivity');
    echo '</small>' . "\n";
    echo '                </div>' . "\n";
    echo '                <!-- Scenario Context Fields (shown when scenario or mixed selected) -->' . "\n";
    echo '                <div id="va-scenario-context" class="va-scenario-context" style="display: none;">' . "\n";
    echo '                    <div class="va-context-header">' . "\n";
    echo '                        <span class="va-context-title">';

    echo get_string('scenario_context_title', 'mod_aivideoactivity');
    echo '</span>' . "\n";
    echo '                        <small class="va-help">';

    echo get_string('scenario_context_help', 'mod_aivideoactivity');
    echo '</small>' . "\n";
    echo '                    </div>' . "\n";
    echo '                    <div class="va-form-row">' . "\n";
    echo '                        <div class="va-form-group va-half">' . "\n";
    echo '                            <label for="va-scenario-country">';

    echo get_string('scenario_country', 'mod_aivideoactivity');
    echo '</label>' . "\n";
    echo '                            <select id="va-scenario-country" class="va-select">' . "\n";
    echo '                                <option value="">';

    echo get_string('select_option', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                                <option value="Australia" selected>Australia</option>' . "\n";
    echo '                                <option value="New Zealand">New Zealand</option>' . "\n";
    echo '                                <option value="United Kingdom">United Kingdom</option>' . "\n";
    echo '                                <option value="United States">United States</option>' . "\n";
    echo '                                <option value="Canada">Canada</option>' . "\n";
    echo '                                <option value="Singapore">Singapore</option>' . "\n";
    echo '                            </select>' . "\n";
    echo '                        </div>' . "\n";
    echo '                        <div class="va-form-group va-half">' . "\n";
    echo '                            <label for="va-scenario-industry">';

    echo get_string('scenario_industry', 'mod_aivideoactivity');
    echo '</label>' . "\n";
    echo '                            <select id="va-scenario-industry" class="va-select">' . "\n";
    echo '                                <option value="">';

    echo get_string('select_option', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            </select>' . "\n";
    echo '                        </div>' . "\n";
    echo '                    </div>' . "\n";
    echo '                    <div class="va-form-group">' . "\n";
    echo '                        <label for="va-scenario-sector">';

    echo get_string('scenario_subindustry', 'mod_aivideoactivity');
    echo '</label>' . "\n";
    echo '                        <select id="va-scenario-sector" class="va-select" disabled>' . "\n";
    echo '                            <option value="">Select industry first...</option>' . "\n";
    echo '                        </select>' . "\n";
    echo '                    </div>' . "\n";
    echo '                    <div class="va-form-row">' . "\n";
    echo '                        <div class="va-form-group">' . "\n";
    echo '                            <label>Job Level <small class="va-help-inline">(select one or more)</small></label>' . "\n";
    echo '                            <div class="va-level-pills" id="va-job-level-pills">' . "\n";
    echo '                                <button type="button" class="va-level-pill" data-value="Worker">Worker</button>' . "\n";
    echo '                                <button type="button" class="va-level-pill"' .
        ' data-value="Supervisor">Supervisor</button>' . "\n";
    echo '                                <button type="button" class="va-level-pill" data-value="Manager">Manager</button>' . "\n";
    echo '                                <button type="button" class="va-level-pill"' .
        ' data-value="Executive">Executive</button>' . "\n";
    echo '                            </div>' . "\n";
    echo '                        </div>' . "\n";
    echo '                    </div>' . "\n";
    echo '                    <div class="va-form-group">' . "\n";
    echo '                        <label for="va-job-role-input">Job Roles <small class="va-help-inline">(up to' .
        ' 5 — press Enter to add)</small></label>' . "\n";
    echo '                        <div class="va-role-chips" id="va-job-role-chips"></div>' . "\n";
    echo '                        <input type="text" id="va-job-role-input" class="va-input" placeholder="e.g.' .
        ' Site Supervisor, Project Manager...">' . "\n";
    echo '                    </div>' . "\n";
    echo '                </div>' . "\n";
    echo '                <!-- Content Language -->' . "\n";
    echo '                <div class="va-form-group">' . "\n";
    echo '                    <label for="va-voice-language" class="va-label">';

    echo get_string('voice_language', 'mod_aivideoactivity');
    echo '</label>' . "\n";
    echo '                    <small class="va-help">';

    echo get_string('language_help', 'mod_aivideoactivity');
    echo '</small>' . "\n";
    echo '                    <select id="va-voice-language" class="va-select">' . "\n";
    echo '                        <optgroup label="English">' . "\n";
    echo '                            <option value="en-AU" selected>';

    echo get_string('lang_en_au', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="en-GB">';

    echo get_string('lang_en_gb', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="en-IN">';

    echo get_string('lang_en_in', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="en-US">';

    echo get_string('lang_en_us', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        </optgroup>' . "\n";
    echo '                        <optgroup label="Spanish">' . "\n";
    echo '                            <option value="es-ES">';

    echo get_string('lang_es_es', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="es-US">';

    echo get_string('lang_es_us', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        </optgroup>' . "\n";
    echo '                        <optgroup label="French">' . "\n";
    echo '                            <option value="fr-CA">';

    echo get_string('lang_fr_ca', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="fr-FR">';

    echo get_string('lang_fr_fr', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        </optgroup>' . "\n";
    echo '                        <optgroup label="German">' . "\n";
    echo '                            <option value="de-DE">';

    echo get_string('lang_de_de', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        </optgroup>' . "\n";
    echo '                        <optgroup label="Portuguese">' . "\n";
    echo '                            <option value="pt-BR">';

    echo get_string('lang_pt_br', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        </optgroup>' . "\n";
    echo '                        <optgroup label="Dutch">' . "\n";
    echo '                            <option value="nl-BE">';

    echo get_string('lang_nl_be', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="nl-NL">';

    echo get_string('lang_nl_nl', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        </optgroup>' . "\n";
    echo '                        <optgroup label="Nordic">' . "\n";
    echo '                            <option value="da-DK">';

    echo get_string('lang_da_dk', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="fi-FI">';

    echo get_string('lang_fi_fi', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="nb-NO">';

    echo get_string('lang_nb_no', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="sv-SE">';

    echo get_string('lang_sv_se', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        </optgroup>' . "\n";
    echo '                        <optgroup label="Eastern European">' . "\n";
    echo '                            <option value="bg-BG">';

    echo get_string('lang_bg_bg', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="cs-CZ">';

    echo get_string('lang_cs_cz', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="hr-HR">';

    echo get_string('lang_hr_hr', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="hu-HU">';

    echo get_string('lang_hu_hu', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="pl-PL">';

    echo get_string('lang_pl_pl', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="ro-RO">';

    echo get_string('lang_ro_ro', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="ru-RU">';

    echo get_string('lang_ru_ru', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="sk-SK">';

    echo get_string('lang_sk_sk', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="sl-SI">';

    echo get_string('lang_sl_si', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="sr-RS">';

    echo get_string('lang_sr_rs', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="uk-UA">';

    echo get_string('lang_uk_ua', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        </optgroup>' . "\n";
    echo '                        <optgroup label="Baltic">' . "\n";
    echo '                            <option value="et-EE">';

    echo get_string('lang_et_ee', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="lt-LT">';

    echo get_string('lang_lt_lt', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="lv-LV">';

    echo get_string('lang_lv_lv', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        </optgroup>' . "\n";
    echo '                        <optgroup label="Southern European">' . "\n";
    echo '                            <option value="el-GR">';

    echo get_string('lang_el_gr', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="it-IT">';

    echo get_string('lang_it_it', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        </optgroup>' . "\n";
    echo '                        <optgroup label="East Asian">' . "\n";
    echo '                            <option value="cmn-CN">';

    echo get_string('lang_cmn_cn', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="ja-JP">';

    echo get_string('lang_ja_jp', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="ko-KR">';

    echo get_string('lang_ko_kr', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        </optgroup>' . "\n";
    echo '                        <optgroup label="Southeast Asian">' . "\n";
    echo '                            <option value="id-ID">';

    echo get_string('lang_id_id', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="th-TH">';

    echo get_string('lang_th_th', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="vi-VN">';

    echo get_string('lang_vi_vn', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        </optgroup>' . "\n";
    echo '                        <optgroup label="South Asian">' . "\n";
    echo '                            <option value="bn-IN">';

    echo get_string('lang_bn_in', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="gu-IN">';

    echo get_string('lang_gu_in', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="hi-IN">';

    echo get_string('lang_hi_in', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="kn-IN">';

    echo get_string('lang_kn_in', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="ml-IN">';

    echo get_string('lang_ml_in', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="mr-IN">';

    echo get_string('lang_mr_in', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="ta-IN">';

    echo get_string('lang_ta_in', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="te-IN">';

    echo get_string('lang_te_in', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="ur-IN">';

    echo get_string('lang_ur_in', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        </optgroup>' . "\n";
    echo '                        <optgroup label="Middle Eastern">' . "\n";
    echo '                            <option value="ar-XA">';

    echo get_string('lang_ar_xa', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="he-IL">';

    echo get_string('lang_he_il', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            <option value="tr-TR">';

    echo get_string('lang_tr_tr', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        </optgroup>' . "\n";
    echo '                        <optgroup label="African">' . "\n";
    echo '                            <option value="sw-KE">';

    echo get_string('lang_sw_ke', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                        </optgroup>' . "\n";
    echo '                    </select>' . "\n";
    echo '                </div>' . "\n";
    echo '                <!-- Voiceover Toggle -->' . "\n";
    echo '                <div class="va-form-group">' . "\n";
    echo '                    <div class="va-toggle-row">' . "\n";
    echo '                        <label class="va-toggle-label" for="va-voiceover-toggle">' . "\n";
    echo '                            <input type="checkbox" id="va-voiceover-toggle" ';

    echo (!empty($videoactivity->voiceoverenabled)) ? 'checked' : '';
    echo '>' . "\n";
    echo '                            <span>';

    echo get_string('voiceover_enabled', 'mod_aivideoactivity');
    echo '</span>' . "\n";
    echo '                        </label>' . "\n";
    echo '                        <small class="va-help">';

    echo get_string('voiceover_enabled_help', 'mod_aivideoactivity');
    echo '</small>' . "\n";
    echo '                    </div>' . "\n";
    echo '                </div>' . "\n";
    echo '                <!-- Voice Settings (only visible when voiceover is enabled) -->' . "\n";
    echo '                <div id="va-voice-settings-section" ';

    echo (empty($videoactivity->voiceoverenabled)) ? 'style="display:none;"' : '';
    echo '>' . "\n";
    echo '                    <div class="va-form-row">' . "\n";
    echo '                        <div class="va-form-group va-half">' . "\n";
    echo '                            <label for="va-voice-gender">';

    echo get_string('voice_gender', 'mod_aivideoactivity');
    echo '</label>' . "\n";
    echo '                            <select id="va-voice-gender" class="va-select">' . "\n";
    echo '                                <option value="female">';

    echo get_string('voice_female', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                                <option value="male">';

    echo get_string('voice_male', 'mod_aivideoactivity');
    echo '</option>' . "\n";
    echo '                            </select>' . "\n";
    echo '                        </div>' . "\n";
    echo '                        <div class="va-form-group va-half">' . "\n";
    echo '                            <label for="va-voice-style">';

    echo get_string('voice_style', 'mod_aivideoactivity');
    echo '</label>' . "\n";
    echo '                            <select id="va-voice-style" class="va-select">' . "\n";
    echo '                                <option value="Aoede">Aoede (warm, friendly)</option>' . "\n";
    echo '                                <option value="Kore">Kore (clear, professional)</option>' . "\n";
    echo '                                <option value="Leda">Leda (soft, nurturing)</option>' . "\n";
    echo '                                <option value="Zephyr">Zephyr (energetic, youthful)</option>' . "\n";
    echo '                            </select>' . "\n";
    echo '                        </div>' . "\n";
    echo '                    </div>' . "\n";
    echo '                </div>' . "\n";
    echo '                <!-- Credit Cost Banner -->' . "\n";
    echo '                <div id="preview-stats" class="va-credit-cost-banner" style="display: none;">' . "\n";
    echo '                    <div class="va-credit-cost-row">' . "\n";
    echo '                        <div class="va-credit-cost-info">' . "\n";
    echo '                            <span class="va-credit-cost-icon">' . "\n";
    echo '                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"' .
        ' stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . "\n";
    echo '                                    <circle cx="12" cy="12" r="10"/>' . "\n";
    echo '                                    <path d="M12 6v6l4 2"/>' . "\n";
    echo '                                </svg>' . "\n";
    echo '                            </span>' . "\n";
    echo '                            <span id="va-credit-formula" class="va-credit-formula"' .
        ' data-testid="text-credit-formula"></span>' . "\n";
    echo '                            <span class="va-credit-cost-label">to generate content</span>' . "\n";
    echo '                        </div>' . "\n";
    echo '                        <div class="va-credit-balance-box"';

    echo $hascredentials ? '' : ' style="display: none;"';
    echo '>' . "\n";
    echo '                            <span class="va-balance-label">Your balance:</span>' . "\n";
    echo '                            <span id="va-balance-amount" class="va-balance-amount"' .
        ' data-testid="text-credit-balance">--</span>' . "\n";
    echo '                            <span class="va-balance-unit">credits</span>' . "\n";
    echo '                            <a href="https://lms-labs.com/pricing" target="_blank"' .
        ' class="va-buy-credits-link" data-testid="link-buy-credits">' . "\n";
    echo '                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"' .
        ' stroke-width="2" width="14" height="14">' . "\n";
    echo '                                    <circle cx="12" cy="12" r="10"/>' . "\n";
    echo '                                    <path d="M12 8v8M8 12h8"/>' . "\n";
    echo '                                </svg>' . "\n";
    echo '                                Buy more' . "\n";
    echo '                            </a>' . "\n";
    echo '                        </div>' . "\n";
    echo '                    </div>' . "\n";
    echo '                </div>' . "\n";
    echo '                <!-- Generate Button -->' . "\n";
    echo '                <button type="submit" id="va-generate-btn" class="va-btn va-btn-primary" disabled>' . "\n";

    echo get_string('generate_btn', 'mod_aivideoactivity');
    echo '                </button>' . "\n";
    echo '            </form>' . "\n";
    echo '        </div>' . "\n";
    echo '        <!-- Progress Section (Hidden by default) -->' . "\n";
    echo '        <div id="va-progress-section" class="va-card" style="display: none;">' . "\n";
    echo '            <!-- Credit cost visible during generation -->' . "\n";
    echo '            <div id="va-progress-credit-banner" class="va-credit-cost-banner va-credit-cost-banner--progress">' . "\n";
    echo '                <div class="va-credit-cost-row">' . "\n";
    echo '                    <div class="va-credit-cost-info">' . "\n";
    echo '                        <span class="va-credit-cost-icon">' . "\n";
    echo '                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"' .
        ' stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . "\n";
    echo '                                <circle cx="12" cy="12" r="10"/>' . "\n";
    echo '                                <path d="M12 6v6l4 2"/>' . "\n";
    echo '                            </svg>' . "\n";
    echo '                        </span>' . "\n";
    echo '                        <span id="va-progress-credit-formula" class="va-credit-formula"' .
        ' data-testid="text-progress-credit-formula"></span>' . "\n";
    echo '                        <span class="va-credit-cost-label">to generate content</span>' . "\n";
    echo '                    </div>' . "\n";
    echo '                    <div class="va-credit-balance-box"';

    echo $hascredentials ? '' : ' style="display: none;"';
    echo '>' . "\n";
    echo '                        <span class="va-balance-label">Your balance:</span>' . "\n";
    echo '                        <span id="va-progress-balance" class="va-balance-amount"' .
        ' data-testid="text-progress-balance">--</span>' . "\n";
    echo '                        <span class="va-balance-unit">credits</span>' . "\n";
    echo '                        <a href="https://lms-labs.com/pricing" target="_blank"' .
        ' class="va-buy-credits-link" data-testid="link-progress-buy-credits">' . "\n";
    echo '                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"' .
        ' stroke-width="2" width="14" height="14">' . "\n";
    echo '                                <circle cx="12" cy="12" r="10"/>' . "\n";
    echo '                                <path d="M12 8v8M8 12h8"/>' . "\n";
    echo '                            </svg>' . "\n";
    echo '                            Buy more' . "\n";
    echo '                        </a>' . "\n";
    echo '                    </div>' . "\n";
    echo '                </div>' . "\n";
    echo '            </div>' . "\n";
    echo '            <h3 class="va-card-title">';

    echo get_string('generating', 'mod_aivideoactivity');
    echo '</h3>' . "\n";
    echo '            <div class="va-progress-bar">' . "\n";
    echo '                <div id="va-progress-fill" class="va-progress-fill"></div>' . "\n";
    echo '            </div>' . "\n";
    echo '            <p id="va-progress-message" class="va-progress-message">';

    echo get_string('generating', 'mod_aivideoactivity');
    echo '</p>' . "\n";
    echo '        </div>' . "\n";
    echo '        <!-- Quiz Ready Section (Hidden by default) -->' . "\n";
    echo '        <div id="va-ready-section" class="va-card va-ready-card" style="display: none;">' . "\n";
    echo '            <div class="va-ready-icon">' . "\n";
    echo '                <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24"' .
        ' fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"' .
        ' stroke-linejoin="round">' . "\n";
    echo '                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>' . "\n";
    echo '                    <polyline points="22 4 12 14.01 9 11.01"/>' . "\n";
    echo '                </svg>' . "\n";
    echo '            </div>' . "\n";
    echo '            <h3 class="va-ready-title">';

    echo get_string('quiz_ready', 'mod_aivideoactivity');
    echo '</h3>' . "\n";
    echo '            <p id="va-ready-summary" class="va-ready-summary"></p>' . "\n";
    echo '            <div id="va-teacher-eta"></div>' . "\n";
    echo '            <div class="va-ready-regen-section">' . "\n";
    echo '                <div class="va-form-group">' . "\n";
    echo '                    <label for="va-ready-extra-instructions" class="va-label">Extra AI Instructions</label>' . "\n";
    echo '                    <textarea id="va-ready-extra-instructions" class="va-textarea" rows="3"' . "\n";
    echo '                        placeholder="Add or modify instructions for the AI to refine the generated' .
        ' questions..."></textarea>' . "\n";
    echo '                    <small class="va-help">Edit these instructions and click Regenerate to refine your questions. ';

                        echo $byokstate['text'] ? get_string('byok:regenhelp', 'mod_aivideoactivity') :
                            'First 3 regenerations are free.';
    echo '</small>' . "\n";
    echo '                </div>' . "\n";
    echo '                <div class="va-regen-controls">' . "\n";
    echo '                    <button id="va-ready-regenerate-btn" class="va-btn va-btn-secondary">' . "\n";
    echo '                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0' .
        ' 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"' .
        ' stroke-linejoin="round" style="margin-right: 4px; vertical-align: middle;">' . "\n";
    echo '                            <polyline points="1 4 1 10 7 10"/>' . "\n";
    echo '                            <polyline points="23 20 23 14 17 14"/>' . "\n";
    echo '                            <path d="M20.49 9A9 9 0 0 0 5.64 5.64L1 10m22 4l-4.64 4.36A9 9 0 0 1 3.51 15"/>' . "\n";
    echo '                        </svg>' . "\n";
    echo '                        Regenerate Questions' . "\n";
    echo '                    </button>' . "\n";
    echo '                    <span id="va-ready-regen-count" class="va-regen-count"></span>' . "\n";
    echo '                </div>' . "\n";
    echo '            </div>' . "\n";
    echo '            <div class="va-ready-actions">' . "\n";
    echo '                <button id="va-preview-btn" class="va-btn va-btn-primary">' . "\n";

    echo get_string('review', 'mod_aivideoactivity');
    echo '                </button>' . "\n";
    echo '                <button id="va-edit-btn" class="va-btn va-btn-secondary">' . "\n";
    echo '                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24' .
        ' 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"' .
        ' stroke-linejoin="round" style="margin-right: 4px; vertical-align: middle;">' . "\n";
    echo '                        <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>' . "\n";
    echo '                        <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>' . "\n";
    echo '                    </svg>' . "\n";
    echo '                    Edit Questions' . "\n";
    echo '                </button>' . "\n";
    echo '            </div>' . "\n";
    echo '        </div>' . "\n";
    echo '        <!-- Edit Questions Section (Hidden by default) -->' . "\n";
    echo '        <div id="va-edit-section" class="va-card" style="display: none;">' . "\n";
    echo '            <div class="va-edit-header">' . "\n";
    echo '                <h3 class="va-card-title">Edit Questions</h3>' . "\n";
    echo '                <div class="va-edit-actions">' . "\n";
    echo '                    <button id="va-settings-btn" class="va-btn va-btn-outline" title="Settings">' . "\n";
    echo '                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0' .
        ' 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"' .
        ' stroke-linejoin="round" style="margin-right: 4px; vertical-align: middle;">' . "\n";
    echo '                            <circle cx="12" cy="12" r="3"/>' . "\n";
    echo '                            <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0' .
        ' 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0' .
        ' 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1' .
        ' 0-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1' .
        ' 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1' .
        ' 2.83 0l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2' .
        ' 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0' .
        ' 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2' .
        ' 2h-.09a1.65 1.65 0 0 0-1.51 1z"/>' . "\n";
    echo '                        </svg>' . "\n";
    echo '                        Settings' . "\n";
    echo '                    </button>' . "\n";
    echo '                    <button id="va-save-edits-btn" class="va-btn va-btn-primary">' . "\n";
    echo '                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0' .
        ' 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"' .
        ' stroke-linejoin="round" style="margin-right: 4px; vertical-align: middle;">' . "\n";
    echo '                            <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/>' . "\n";
    echo '                            <polyline points="17 21 17 13 7 13 7 21"/>' . "\n";
    echo '                            <polyline points="7 3 7 8 15 8"/>' . "\n";
    echo '                        </svg>' . "\n";
    echo '                        Save Changes' . "\n";
    echo '                    </button>' . "\n";
    echo '                    <button id="va-cancel-edits-btn" class="va-btn va-btn-secondary">Cancel</button>' . "\n";
    echo '                </div>' . "\n";
    echo '            </div>' . "\n";
    echo '            <p class="va-edit-info">Edit question text, answer options, correct answer, and explanations.</p>' . "\n";
    echo '            <div class="va-edit-regen-section">' . "\n";
    echo '                <div class="va-form-group">' . "\n";
    echo '                    <label for="va-edit-extra-instructions" class="va-label">Extra AI Instructions</label>' . "\n";
    echo '                    <textarea id="va-edit-extra-instructions" class="va-textarea" rows="3"' . "\n";
    echo '                        placeholder="Add or modify instructions for the AI to refine the generated' .
        ' questions..."></textarea>' . "\n";
    echo '                    <small class="va-help">Edit these instructions and click Regenerate to refine your questions. ';

                        echo $byokstate['text'] ? get_string('byok:regenhelp', 'mod_aivideoactivity') :
                            'First 3 regenerations are free.';
    echo '</small>' . "\n";
    echo '                </div>' . "\n";
    echo '                <div class="va-regen-controls">' . "\n";
    echo '                    <button id="va-edit-regenerate-btn" class="va-btn va-btn-secondary">' . "\n";
    echo '                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0' .
        ' 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"' .
        ' stroke-linejoin="round" style="margin-right: 4px; vertical-align: middle;">' . "\n";
    echo '                            <polyline points="1 4 1 10 7 10"/>' . "\n";
    echo '                            <polyline points="23 20 23 14 17 14"/>' . "\n";
    echo '                            <path d="M20.49 9A9 9 0 0 0 5.64 5.64L1 10m22 4l-4.64 4.36A9 9 0 0 1 3.51 15"/>' . "\n";
    echo '                        </svg>' . "\n";
    echo '                        Regenerate Questions' . "\n";
    echo '                    </button>' . "\n";
    echo '                    <span id="va-edit-regen-count" class="va-regen-count"></span>' . "\n";
    echo '                </div>' . "\n";
    echo '                <p id="va-edit-summary" class="va-ready-summary"></p>' . "\n";
    echo '            </div>' . "\n";
    echo '            <div id="va-edit-questions-container"></div>' . "\n";
    echo '        </div>' . "\n";
    echo '        <!-- Settings Modal Overlay -->' . "\n";
    echo '        <div id="va-settings-overlay" class="va-settings-overlay" style="display: none;">' . "\n";
    echo '            <div class="va-settings-modal">' . "\n";
    echo '                <div class="va-settings-modal-header">' . "\n";
    echo '                    <h3 class="va-settings-modal-title">' . "\n";
    echo '                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0' .
        ' 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"' .
        ' stroke-linejoin="round">' . "\n";
    echo '                            <circle cx="12" cy="12" r="3"/>' . "\n";
    echo '                            <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0' .
        ' 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0' .
        ' 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1' .
        ' 0-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1' .
        ' 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1' .
        ' 2.83 0l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2' .
        ' 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0' .
        ' 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2' .
        ' 2h-.09a1.65 1.65 0 0 0-1.51 1z"/>' . "\n";
    echo '                        </svg>' . "\n";
    echo '                        Quiz Settings' . "\n";
    echo '                    </h3>' . "\n";
    echo '                    <button id="va-settings-close-btn" class="va-settings-close" title="Close">' . "\n";
    echo '                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0' .
        ' 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6"' .
        ' y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>' . "\n";
    echo '                    </button>' . "\n";
    echo '                </div>' . "\n";
    echo '                <div class="va-settings-modal-body">' . "\n";
    echo '                    <div class="va-settings-section">' . "\n";
    echo '                        <h4 class="va-settings-section-title">Content Language</h4>' . "\n";
    echo '                        <p class="va-settings-section-desc">Controls the spelling and grammar of' .
        ' generated questions (e.g. colour vs color).</p>' . "\n";
    echo '                        <div class="va-form-group" style="margin-bottom: 0;">' . "\n";
    echo '                            <select id="va-settings-voice-language" class="va-select">' . "\n";
    echo '                                <optgroup label="English">' . "\n";
    echo '                                    <option value="en-AU" selected>English (Australia)</option>' . "\n";
    echo '                                    <option value="en-GB">English (UK)</option>' . "\n";
    echo '                                    <option value="en-IN">English (India)</option>' . "\n";
    echo '                                    <option value="en-US">English (US)</option>' . "\n";
    echo '                                </optgroup>' . "\n";
    echo '                                <optgroup label="Spanish">' . "\n";
    echo '                                    <option value="es-ES">Spanish (Spain)</option>' . "\n";
    echo '                                    <option value="es-US">Spanish (US)</option>' . "\n";
    echo '                                </optgroup>' . "\n";
    echo '                                <optgroup label="French">' . "\n";
    echo '                                    <option value="fr-CA">French (Canada)</option>' . "\n";
    echo '                                    <option value="fr-FR">French (France)</option>' . "\n";
    echo '                                </optgroup>' . "\n";
    echo '                                <optgroup label="German">' . "\n";
    echo '                                    <option value="de-DE">German</option>' . "\n";
    echo '                                </optgroup>' . "\n";
    echo '                                <optgroup label="Portuguese">' . "\n";
    echo '                                    <option value="pt-BR">Portuguese (Brazil)</option>' . "\n";
    echo '                                </optgroup>' . "\n";
    echo '                                <optgroup label="Dutch">' . "\n";
    echo '                                    <option value="nl-BE">Dutch (Belgium)</option>' . "\n";
    echo '                                    <option value="nl-NL">Dutch (Netherlands)</option>' . "\n";
    echo '                                </optgroup>' . "\n";
    echo '                                <optgroup label="Nordic">' . "\n";
    echo '                                    <option value="da-DK">Danish</option>' . "\n";
    echo '                                    <option value="fi-FI">Finnish</option>' . "\n";
    echo '                                    <option value="nb-NO">Norwegian</option>' . "\n";
    echo '                                    <option value="sv-SE">Swedish</option>' . "\n";
    echo '                                </optgroup>' . "\n";
    echo '                                <optgroup label="Eastern European">' . "\n";
    echo '                                    <option value="bg-BG">Bulgarian</option>' . "\n";
    echo '                                    <option value="cs-CZ">Czech</option>' . "\n";
    echo '                                    <option value="hr-HR">Croatian</option>' . "\n";
    echo '                                    <option value="hu-HU">Hungarian</option>' . "\n";
    echo '                                    <option value="pl-PL">Polish</option>' . "\n";
    echo '                                    <option value="ro-RO">Romanian</option>' . "\n";
    echo '                                    <option value="ru-RU">Russian</option>' . "\n";
    echo '                                    <option value="sk-SK">Slovak</option>' . "\n";
    echo '                                    <option value="sl-SI">Slovenian</option>' . "\n";
    echo '                                    <option value="sr-RS">Serbian</option>' . "\n";
    echo '                                    <option value="uk-UA">Ukrainian</option>' . "\n";
    echo '                                </optgroup>' . "\n";
    echo '                                <optgroup label="Baltic">' . "\n";
    echo '                                    <option value="et-EE">Estonian</option>' . "\n";
    echo '                                    <option value="lt-LT">Lithuanian</option>' . "\n";
    echo '                                    <option value="lv-LV">Latvian</option>' . "\n";
    echo '                                </optgroup>' . "\n";
    echo '                                <optgroup label="Southern European">' . "\n";
    echo '                                    <option value="el-GR">Greek</option>' . "\n";
    echo '                                    <option value="it-IT">Italian</option>' . "\n";
    echo '                                </optgroup>' . "\n";
    echo '                                <optgroup label="East Asian">' . "\n";
    echo '                                    <option value="cmn-CN">Chinese (Mandarin)</option>' . "\n";
    echo '                                    <option value="ja-JP">Japanese</option>' . "\n";
    echo '                                    <option value="ko-KR">Korean</option>' . "\n";
    echo '                                </optgroup>' . "\n";
    echo '                                <optgroup label="Southeast Asian">' . "\n";
    echo '                                    <option value="id-ID">Indonesian</option>' . "\n";
    echo '                                    <option value="th-TH">Thai</option>' . "\n";
    echo '                                    <option value="vi-VN">Vietnamese</option>' . "\n";
    echo '                                </optgroup>' . "\n";
    echo '                                <optgroup label="South Asian">' . "\n";
    echo '                                    <option value="bn-IN">Bengali</option>' . "\n";
    echo '                                    <option value="gu-IN">Gujarati</option>' . "\n";
    echo '                                    <option value="hi-IN">Hindi</option>' . "\n";
    echo '                                    <option value="kn-IN">Kannada</option>' . "\n";
    echo '                                    <option value="ml-IN">Malayalam</option>' . "\n";
    echo '                                    <option value="mr-IN">Marathi</option>' . "\n";
    echo '                                    <option value="ta-IN">Tamil</option>' . "\n";
    echo '                                    <option value="te-IN">Telugu</option>' . "\n";
    echo '                                    <option value="ur-IN">Urdu</option>' . "\n";
    echo '                                </optgroup>' . "\n";
    echo '                                <optgroup label="Middle Eastern">' . "\n";
    echo '                                    <option value="ar-XA">Arabic</option>' . "\n";
    echo '                                    <option value="he-IL">Hebrew</option>' . "\n";
    echo '                                    <option value="tr-TR">Turkish</option>' . "\n";
    echo '                                </optgroup>' . "\n";
    echo '                                <optgroup label="African">' . "\n";
    echo '                                    <option value="sw-KE">Swahili</option>' . "\n";
    echo '                                </optgroup>' . "\n";
    echo '                            </select>' . "\n";
    echo '                        </div>' . "\n";
    echo '                    </div>' . "\n";
    echo '                    <div class="va-settings-divider"></div>' . "\n";
    echo '                    <div class="va-settings-section">' . "\n";
    echo '                        <h4 class="va-settings-section-title">Voiceover</h4>' . "\n";
    echo '                        <div class="va-toggle-row" style="margin-bottom: 12px;">' . "\n";
    echo '                            <label class="va-toggle-label" for="va-settings-voiceover-toggle">' . "\n";
    echo '                                <input type="checkbox" id="va-settings-voiceover-toggle" ';

    echo (!empty($videoactivity->voiceoverenabled)) ? 'checked' : '';
    echo '>' . "\n";
    echo '                                <span>Enable voiceover narration</span>' . "\n";
    echo '                            </label>' . "\n";
    echo '                            <small class="va-help">AI-generated voice reads explanations aloud after' .
        ' each answer.</small>' . "\n";
    echo '                        </div>' . "\n";
    echo '                    </div>' . "\n";
    echo '                    <div id="va-settings-voice-options">' . "\n";
    echo '                        <div class="va-settings-divider"></div>' . "\n";
    echo '                        <div class="va-settings-section">' . "\n";
    echo '                            <h4 class="va-settings-section-title">Voice Settings</h4>' . "\n";
    echo '                            <div class="va-form-row">' . "\n";
    echo '                                <div class="va-form-group va-half">' . "\n";
    echo '                                    <label for="va-settings-voice-gender">Voice Gender</label>' . "\n";
    echo '                                    <select id="va-settings-voice-gender" class="va-select">' . "\n";
    echo '                                        <option value="female">Female</option>' . "\n";
    echo '                                        <option value="male">Male</option>' . "\n";
    echo '                                    </select>' . "\n";
    echo '                                </div>' . "\n";
    echo '                                <div class="va-form-group va-half">' . "\n";
    echo '                                    <label for="va-settings-voice-style">Voice Style</label>' . "\n";
    echo '                                    <select id="va-settings-voice-style" class="va-select">' . "\n";
    echo '                                        <option value="Aoede">Aoede (warm, friendly)</option>' . "\n";
    echo '                                        <option value="Kore">Kore (clear, professional)</option>' . "\n";
    echo '                                        <option value="Leda">Leda (soft, nurturing)</option>' . "\n";
    echo '                                        <option value="Zephyr">Zephyr (energetic, youthful)</option>' . "\n";
    echo '                                    </select>' . "\n";
    echo '                                </div>' . "\n";
    echo '                            </div>' . "\n";
    echo '                        </div>' . "\n";
    echo '                    </div>' . "\n";
    echo '                </div>' . "\n";
    echo '                <div class="va-settings-modal-footer">' . "\n";
    echo '                    <p id="va-settings-warning-text" class="va-settings-warning">' . "\n";
    echo '                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0' .
        ' 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12"' .
        ' r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>' . "\n";
    echo '                        <span id="va-settings-warning-msg">';

                        echo $byokstate['text'] ? get_string('byok:settingswarning', 'mod_aivideoactivity')
                            : 'Changing language will regenerate questions and uses credits.';
    echo '</span>' . "\n";
    echo '                    </p>' . "\n";
    echo '                    <div class="va-settings-footer-actions">' . "\n";
    echo '                        <button id="va-settings-cancel-btn" class="va-btn va-btn-secondary">Cancel</button>' . "\n";
    echo '                        <button id="va-settings-save-btn" class="va-btn va-btn-primary">' . "\n";
    echo '                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0' .
        ' 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 4px;' .
        ' vertical-align: middle;"><polyline points="23 4 11.5 15.5 6 10"/></svg>' . "\n";
    echo '                            Save Settings' . "\n";
    echo '                        </button>' . "\n";
    echo '                    </div>' . "\n";
    echo '                </div>' . "\n";
    echo '            </div>' . "\n";
    echo '        </div>' . "\n";
    echo '        <!-- Quiz Player (Hidden by default) -->' . "\n";
    echo '        <div id="va-quiz-player" class="va-card" style="display: none;">' . "\n";
    echo '            <div class="va-quiz-header">' . "\n";
    echo '                <span id="va-question-counter" class="va-question-counter"></span>' . "\n";
    echo '                <span id="va-quiz-score" class="va-quiz-score"></span>' . "\n";
    echo '            </div>' . "\n";
    echo '            <div id="va-question-container" class="va-question-container">' . "\n";
    echo '                <h4 id="va-question-text" class="va-question-text"></h4>' . "\n";
    echo '                <div id="va-options-container" class="va-options"></div>' . "\n";
    echo '            </div>' . "\n";
    echo '            <div id="va-feedback-container" class="va-feedback" style="display: none;">' . "\n";
    echo '                <div id="va-feedback-result" class="va-feedback-result"></div>' . "\n";
    echo '                <p id="va-feedback-explanation" class="va-feedback-explanation"></p>' . "\n";
    echo '                <button id="va-play-audio-btn" class="va-btn va-btn-secondary">' . "\n";

    echo get_string('play_explanation', 'mod_aivideoactivity');
    echo '                </button>' . "\n";
    echo '            </div>' . "\n";
    echo '            <div class="va-quiz-actions">' . "\n";
    echo '                <button id="va-check-answer-btn" class="va-btn va-btn-primary" disabled>' . "\n";

    echo get_string('check_answer', 'mod_aivideoactivity');
    echo '                </button>' . "\n";
    echo '                <button id="va-try-again-btn" class="va-btn va-btn-warning" style="display: none;">' . "\n";

    echo get_string('try_again', 'mod_aivideoactivity');
    echo '                </button>' . "\n";
    echo '                <button id="va-next-question-btn" class="va-btn va-btn-primary" style="display: none;">' . "\n";

    echo get_string('next_question', 'mod_aivideoactivity');
    echo '                </button>' . "\n";
    echo '            </div>' . "\n";
    echo '        </div>' . "\n";
    echo '        <!-- Quiz Results (Hidden by default) -->' . "\n";
    echo '        <div id="va-results-section" style="display: none;"></div>' . "\n";
    echo '    </div>' . "\n";


    // Check for any in-progress student attempts (for edit warning).
    $inprogresscount = $DB->count_records('aivideoactivity_attempts', [
        'aivideoactivityid' => $videoactivity->id,
        'status' => 0, // In progress.
    ]);

    $PAGE->requires->js_call_amd('mod_aivideoactivity/videoactivity', 'init', [[
        'cmid' => $cm->id,
        'wwwroot' => $CFG->wwwroot,
        'sesskey' => sesskey(),
        'isTeacher' => true,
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
        'audioUrl' => isset($teacheraudiourl) ? $teacheraudiourl : '',
        'audioFilename' => isset($teacheraudiofilename) ? $teacheraudiofilename : '',
        'transcriptText' => isset($videoactivity->transcripttext) ? $videoactivity->transcripttext : '',
        'watchMode' => isset($videoactivity->watchmode) ? $videoactivity->watchmode : 'all',
        'watchSeconds' => isset($videoactivity->watchseconds) ? (int)$videoactivity->watchseconds : 0,
        'showVideoDuringQuiz' => !empty($videoactivity->showvideoduringquiz),
        'showChapterStamps' => !empty($videoactivity->showchapterstamps),
        'courseUrl' => (new moodle_url('/course/view.php', ['id' => $course->id]))->out(),
    ]]);
} else {
    // Student view.
    if ($questioncount == 0) {
        // No questions yet.
        echo html_writer::div(get_string('students_view_message', 'mod_aivideoactivity'), 'alert alert-info');
    } else {
        // Get attempt info.
        $userid = $USER->id;
        $attemptsused = aivideoactivity_count_attempts($videoactivity->id, $userid);
        $maxattempts = aivideoactivity_effective_maxattempts($videoactivity, $userid);
        $canattempt = aivideoactivity_can_attempt($videoactivity, $userid);

        // Check for in-progress attempt.
        $inprogress = $DB->get_record('aivideoactivity_attempts', [
            'aivideoactivityid' => $videoactivity->id,
            'userid' => $userid,
            'status' => 0,
        ]);

        // Build attempts label.
        if ($maxattempts > 0) {
            $attemptslabel = get_string('attemptsused', 'mod_aivideoactivity') . ': ' . $attemptsused . ' / ' . $maxattempts;
        } else {
            $attemptslabel = get_string('attemptsused', 'mod_aivideoactivity') . ': ' . $attemptsused . ' ('
                . get_string('unlimited', 'mod_aivideoactivity') . ')';
        }

        // Show previous attempts table.
        $attempts = $DB->get_records('aivideoactivity_attempts', [
            'aivideoactivityid' => $videoactivity->id,
            'userid' => $userid,
            'status' => 1,
        ], 'id ASC');

        if ($attempts) {
            echo html_writer::start_tag('details', ['class' => 'va-details mb-3']);
            echo html_writer::tag('summary', get_string('review', 'mod_aivideoactivity'));

            $table = new html_table();
            $table->head = [
                get_string('attempt', 'mod_aivideoactivity'),
                get_string('score', 'mod_aivideoactivity'),
                get_string('timeended', 'mod_aivideoactivity'),
            ];

            $num = 1;
            foreach ($attempts as $a) {
                $table->data[] = [
                    $num++,
                    $a->correctcount . '/' . $a->totalcount,
                    userdate($a->timeended),
                ];
            }

            echo html_writer::table($table);
            echo html_writer::end_tag('details');
        }
        echo '        <div id="va-app" class="va-container">' . "\n";

        if (!$canattempt && !$inprogress) {
            echo '                <!-- Limit reached -->' . "\n";
            echo '                <div class="va-card">' . "\n";
            echo '                    <div class="alert alert-warning">' . "\n";

            echo get_string('attemptslimitreached', 'mod_aivideoactivity', $maxattempts);
            echo '                    </div>' . "\n";
            echo '                </div>' . "\n";
        } else {
            echo '                <!-- Estimated Time Banner -->' . "\n";

                    $mediatype = isset($videoactivity->mediatype) ? $videoactivity->mediatype : 'video';
                    $isaudio = ($mediatype === 'audio');
                    $watchmodes = isset($videoactivity->watchmode) ? $videoactivity->watchmode : 'all';
                    $watchsec = isset($videoactivity->watchseconds) ? (int)$videoactivity->watchseconds : 0;
                    $mediasec = 0;
            if ($watchmodes === 'seconds' && $watchsec > 0) {
                $mediasec = $watchsec;
            } else if ($watchmodes === 'all') {
                $mediasec = 300;
            }
                    $quizsec = $questioncount * 45;
                    $totaletasec = $mediasec + $quizsec;
                    $etamin = (int)ceil($totaletasec / 60);
            if ($etamin < 1) {
                $etamin = 1;
            }
            if ($etamin < 60) {
                $etastr = '~' . $etamin . ' minute' . ($etamin > 1 ? 's' : '');
            } else {
                $etahrs = floor($etamin / 60);
                $etarem = $etamin % 60;
                $etastr = '~' . $etahrs . ($etahrs == 1 ? ' hr ' : ' hrs ') . $etarem . ' min';
            }
                    $medialabel = $isaudio ? 'audio' : 'video';
                    $etadetail = ($watchmodes !== 'none' ? ucfirst($medialabel) . ' + ' : '') . $questioncount
                        . ' quiz question' . ($questioncount != 1 ? 's' : '');
            echo '                <div class="va-eta-banner">' . "\n";
            echo '                    <div class="va-eta-icon-wrap">' . "\n";
            echo '                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"' .
                ' fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"' .
                ' stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16' .
                ' 14"/></svg>' . "\n";
            echo '                    </div>' . "\n";
            echo '                    <div class="va-eta-body">' . "\n";
            echo '                        <span class="va-eta-label">Estimated completion time</span>' . "\n";
            echo '                        <span class="va-eta-time">';

            echo $etastr;
            echo '</span>' . "\n";
            echo '                        <span class="va-eta-detail">';

            echo $etadetail;
            echo '</span>' . "\n";
            echo '                    </div>' . "\n";
            echo '                </div>' . "\n";
            echo '                <!-- Media Player Section -->' . "\n";
            echo '                <div id="va-start-section" class="va-card">' . "\n";
            echo '                    <h3 class="va-card-title">';

            echo get_string($isaudio ? 'audio_player_title' : 'video_player_title', 'mod_aivideoactivity');
            echo '</h3>' . "\n";

            if ($isaudio) {
                        $fs = get_file_storage();
                        $audiofiles = $fs->get_area_files($context->id, 'mod_aivideoactivity', 'audiofile', 0, 'id', false);
                        $audiofileurl = '';
                if ($audiofiles) {
                    $audiofile = reset($audiofiles);
                    $audiofileurl = moodle_url::make_pluginfile_url(
                        $context->id,
                        'mod_aivideoactivity',
                        'audiofile',
                        0,
                        $audiofile->get_filepath(),
                        $audiofile->get_filename()
                    )->out(false);
                }
                echo '                    <div id="va-audio-player-container" class="va-audio-container">' . "\n";
                echo '                        <audio id="va-audio-player" controls preload="metadata" style="width: 100%;">' . "\n";

                if ($audiofileurl) {
                    echo '                            <source src="';

                    echo s($audiofileurl);
                    echo '">' . "\n";
                }
                echo '                            Your browser does not support the audio element.' . "\n";
                echo '                        </audio>' . "\n";
                echo '                    </div>' . "\n";
            } else {
                echo '                    <div id="va-youtube-player-container" class="va-youtube-container">' . "\n";
                echo '                    </div>' . "\n";
            }

                    $watchmode = isset($videoactivity->watchmode) ? $videoactivity->watchmode : 'all';
            if ($watchmode !== 'none') {
                echo '                        <div id="va-watch-progress" class="va-watch-progress">' . "\n";
                echo '                            <div class="va-watch-progress-bar">' . "\n";
                echo '                                <div id="va-watch-progress-fill"' .
                    ' class="va-watch-progress-fill" style="width: 0%;"></div>' . "\n";
                echo '                            </div>' . "\n";
                echo '                            <p id="va-watch-progress-text" class="va-watch-progress-text">' . "\n";

                echo get_string($isaudio ? 'listen_requirement_msg' : 'watch_requirement_msg', 'mod_aivideoactivity');
                echo '                            </p>' . "\n";
                echo '                        </div>' . "\n";
            }
            echo '                    <div class="va-video-actions">' . "\n";

                        // FIX-VA-RETAKE-FREE-VIDEO (v1.0.108): Lift haspreviousattempts
                        // up so it gates BOTH the disabled state (button enabled if the
                        // student has already completed at least one attempt — they have
                        // already proved they watched the video, so re-imposing the watch
                        // gate just blocks them from reattempting) AND the existing label
                        // toggle ("Start Quiz" vs "Retake Quiz"). Continue-attempt is
                        // never disabled because by definition the student was already
                        // past the watch gate when they started that in-progress attempt.
                        $haspreviousattempts = $DB->record_exists('aivideoactivity_attempts', [
                            'aivideoactivityid' => $videoactivity->id,
                            'userid' => $userid,
                            'status' => 1,
                        ]);
                        $startdisabled = ($watchmode !== 'none' && !$haspreviousattempts) ? 'disabled' : '';

            if ($inprogress) {
                echo '                            <button id="va-continue-attempt-btn" class="va-btn' .
                    ' va-btn-primary va-btn-lg" data-attemptid="';

                echo $inprogress->id;
                echo '">' . "\n";
                echo '                                <svg xmlns="http://www.w3.org/2000/svg" width="20"' .
                    ' height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"' .
                    ' stroke-linecap="round" stroke-linejoin="round">' . "\n";
                echo '                                    <polygon points="5 3 19 12 5 21 5 3"></polygon>' . "\n";
                echo '                                </svg>' . "\n";
                echo '                                Continue Attempt' . "\n";
                echo '                            </button>' . "\n";
            } else {
                echo '                            <button id="va-start-quiz-btn" class="va-btn va-btn-primary va-btn-lg" ';

                echo $startdisabled;
                echo '>' . "\n";
                echo '                                <svg xmlns="http://www.w3.org/2000/svg" width="20"' .
                    ' height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"' .
                    ' stroke-linecap="round" stroke-linejoin="round">' . "\n";
                echo '                                    <polygon points="5 3 19 12 5 21 5 3"></polygon>' . "\n";
                echo '                                </svg>' . "\n";

                echo get_string($haspreviousattempts ? 'retakequiz' : 'startquiz', 'mod_aivideoactivity');
                echo '                            </button>' . "\n";
            }
            echo '                        <span class="va-attempts-badge">' . "\n";
            echo '                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14"' .
                ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"' .
                ' stroke-linejoin="round">' . "\n";
            echo '                                <path d="M1 4v6h6"></path>' . "\n";
            echo '                                <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path>' . "\n";
            echo '                            </svg>' . "\n";

            echo $attemptslabel;
            echo '                        </span>' . "\n";
            echo '                    </div>' . "\n";
            echo '                </div>' . "\n";
            echo '                <!-- Quiz Player (Hidden by default) -->' . "\n";
            echo '                <div id="va-quiz-player" class="va-card" style="display: none;">' . "\n";
            echo '                    <div class="va-quiz-header">' . "\n";
            echo '                        <span id="va-question-counter" class="va-question-counter"></span>' . "\n";
            echo '                        <div class="va-quiz-header-right">' . "\n";
            echo '                            <span class="va-attempts-badge va-attempts-badge-sm">' . "\n";
            echo '                                <svg xmlns="http://www.w3.org/2000/svg" width="12"' .
                ' height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"' .
                ' stroke-linecap="round" stroke-linejoin="round">' . "\n";
            echo '                                    <path d="M1 4v6h6"></path>' . "\n";
            echo '                                    <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path>' . "\n";
            echo '                                </svg>' . "\n";

            echo $attemptslabel;
            echo '                            </span>' . "\n";
            echo '                            <span id="va-quiz-score" class="va-quiz-score"></span>' . "\n";
            echo '                        </div>' . "\n";
            echo '                    </div>' . "\n";
            echo '                    <div id="va-question-container" class="va-question-container">' . "\n";
            echo '                        <h4 id="va-question-text" class="va-question-text"></h4>' . "\n";
            echo '                        <div id="va-options-container" class="va-options"></div>' . "\n";
            echo '                    </div>' . "\n";
            echo '                    <div id="va-feedback-container" class="va-feedback" style="display: none;">' . "\n";
            echo '                        <div id="va-feedback-result" class="va-feedback-result"></div>' . "\n";
            echo '                        <p id="va-feedback-explanation" class="va-feedback-explanation"></p>' . "\n";
            echo '                    </div>' . "\n";
            echo '                    <div class="va-quiz-actions">' . "\n";
            echo '                        <button id="va-check-answer-btn" class="va-btn va-btn-primary" disabled>' . "\n";

            echo get_string('check_answer', 'mod_aivideoactivity');
            echo '                        </button>' . "\n";
            echo '                        <button id="va-try-again-btn" class="va-btn va-btn-warning"' .
                ' style="display: none;">' . "\n";

            echo get_string('try_again', 'mod_aivideoactivity');
            echo '                        </button>' . "\n";
            echo '                        <button id="va-next-question-btn" class="va-btn va-btn-primary"' .
                ' style="display: none;">' . "\n";

            echo get_string('next_question', 'mod_aivideoactivity');
            echo '                        </button>' . "\n";
            echo '                    </div>' . "\n";
            echo '                </div>' . "\n";
            echo '                <!-- Quiz Results (Hidden by default, JS builds the content) -->' . "\n";
            echo '                <div id="va-results-section" style="display: none;"></div>' . "\n";
        }
        echo '        </div>' . "\n";


        // Initialize JS module for student.
        $PAGE->requires->js_call_amd('mod_aivideoactivity/videoactivity', 'init', [[
            'cmid' => $cm->id,
            'wwwroot' => $CFG->wwwroot,
            'sesskey' => sesskey(),
            'isTeacher' => false,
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
            'audioUrl' => isset($audiofileurl) ? $audiofileurl : '',
            'watchMode' => isset($videoactivity->watchmode) ? $videoactivity->watchmode : 'all',
            'watchSeconds' => isset($videoactivity->watchseconds) ? (int)$videoactivity->watchseconds : 0,
            'showVideoDuringQuiz' => !empty($videoactivity->showvideoduringquiz),
            'showChapterStamps' => !empty($videoactivity->showchapterstamps),
            'scoringMode' => isset($videoactivity->scoringmode) ? (int)$videoactivity->scoringmode : 0,
            'courseUrl' => (new moodle_url('/course/view.php', ['id' => $course->id]))->out(),
        ]]);
    }
}

echo $OUTPUT->footer();
