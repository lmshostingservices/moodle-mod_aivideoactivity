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
 * mod_aivideoactivity file.
 *
 * @package    mod_aivideoactivity
 * @copyright  2026 LMS-Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// AI Video Activity — Diagnostic Tool v1.0.119
// Access: /mod/aivideoactivity/diag.php?id=<cmid>
// Requires: site admin or moodle/site:config capability.
// Safe to ship — no data is modified and no external requests are made.
//
// ════════════════════════════════════════════════════════════════════════════
// DIAG COVERAGE RULE — Every diagnostic section covers exactly one layer of
// the stack. When adding a new feature, a corresponding diag section MUST be
// added for each layer that feature touches. Layers are:
//
// LAYER 1 — DB PERSISTENCE (Section 1)
// What is stored in aivideoactivity_questions after generation.
// Check: explanations[], correctIndex, audioData alignment for cardselect.
// e.g. Does explanations[correctIndex] start with "Correct."?
//
// LAYER 2 — CARD SELECT EXPLANATION ORDER (Section 2)
// The FIX-VA-CARDSELECT-EXPLANATION-ORDER check (v1.0.119).
// Check: for each cardselect question, is explanations[correctIndex] the
// one that starts with "Correct."?
//
// LAYER 3 — AUDIO DATA ALIGNMENT (Section 3)
// Per-card TTS clips added in v1.0.117.
// Check: audioData.length === cards.length for every cardselect question.
//
// LAYER 4 — PHP → JS CONFIG (Section 4)
// What view.php injects into the JS via js_init_call / M.util.js_init_call.
// Check: voiceoverEnabled, scoringMode, showChapterStamps visible in source.
//
// LAYER 5 — AMD BUILD (Section 5)
// The compiled videoactivity.min.js served to the browser.
// Check: key Card Select symbols present in the built file.
//
// LAYER 6 — SOURCE INPUT (Section 6)
// The raw activity record fields needed for generation.
// Check: videourl or audiosourcetype set, transcript or audiofileurl present.
//
// ════════════════════════════════════════════════════════════════════════════.

require_once(__DIR__ . '/../../config.php');
require_login();
require_capability('moodle/site:config', context_system::instance());

// Accept either ?id=X or ?cmid=X (view.php uses ?id= for the cmid).
$cmid = optional_param('id', 0, PARAM_INT) ?: optional_param('cmid', 0, PARAM_INT);
if (!$cmid) {
    throw new moodle_exception('missingparam', 'error', '', 'id or cmid');
}

// Graceful cmid lookup — check if it's a course ID and offer a picker.
$cmraw = get_coursemodule_from_id('aivideoactivity', $cmid, 0, false, IGNORE_MISSING);
if (!$cmraw) {
    $css = '<style>body{font-family:sans-serif;margin:2rem;background:#f5f5f5;color:#111;}
h2{font-size:1.2rem;margin-bottom:.5rem;}
.box{background:#fff;border:1px solid #ddd;border-radius:6px;padding:1.2rem 1.5rem;max-width:750px;margin-bottom:1.5rem;}
.err{background:#f8d7da;color:#721c24;}.info{background:#d1ecf1;color:#0c5460;}
table{width:100%;border-collapse:collapse;margin-top:.5rem;}
td,th{padding:.4rem .7rem;font-size:.85rem;border-bottom:1px solid #eee;text-align:left;}
th{background:#f0f0f0;font-weight:600;}a{color:#0070f3;}code{background:#eee;padding:2px 5px;border-radius:3px;}</style>';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>VA Diag — Pick activity</title>' . $css
        . '</head><body>';
    echo '<h2>AI Video Activity Diagnostic — Choose an Activity</h2>';
    $coursecheck = $DB->get_record('course', ['id' => $cmid], 'id,fullname', IGNORE_MISSING);
    if ($coursecheck) {
        echo '<div class="box info"><p><strong>' . htmlspecialchars($coursecheck->fullname) . '</strong> (course id=' . $cmid .
            ') — that is a <strong>course</strong> id, not an activity id.</p><p>Pick a Video Activity from' .
            ' this course below:</p></div>';
        $cms = $DB->get_records_sql(
            "SELECT cm.id AS cmid, cm.instance FROM {course_modules} cm JOIN {modules} m ON m.id = cm.module" .
                " WHERE cm.course = :cid AND m.name = 'aivideoactivity' ORDER BY cm.id ASC",
            ['cid' => $cmid]
        );
        if ($cms) {
            echo '<div class="box"><table><tr><th>Activity</th><th>cmid</th><th>Action</th></tr>';
            foreach ($cms as $r) {
                $name = $DB->get_field('aivideoactivity', 'name', ['id' => $r->instance]);
                $url  = new moodle_url('/mod/aivideoactivity/diag.php', ['id' => $r->cmid]);
                echo '<tr><td>' . htmlspecialchars($name ?: '(unnamed)') . '</td><td>' . $r->cmid . '</td><td><a href="'
                    . $url->out() . '">Run diag</a></td></tr>';
            }
            echo '</table></div>';
        } else {
            echo '<div class="box err"><p>No Video Activity activities found in this course.</p></div>';
        }
    } else {
        echo '<div class="box err"><p><strong>id=' . $cmid . ' is not a valid Video Activity or course id.</strong></p>';
        echo '<p>Navigate to a Video Activity in Moodle and copy the <code>id=</code> number from the URL.</p></div>';
    }
    echo '</body></html>';
    exit;
}

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'aivideoactivity');
$activity = $DB->get_record('aivideoactivity', ['id' => $cm->instance], '*', MUST_EXIST);

// Helpers.

/**
 * Va diag pass.
 *
 * @param string $label
 * @param string $value
 * @return string
 */
function va_diag_pass(string $label, string $value = ''): string {
    return '<tr><td class="label">' . htmlspecialchars($label) . '</td>'
         . '<td class="pass">PASS</td>'
         . '<td class="val">' . htmlspecialchars($value) . '</td></tr>';
}

/**
 * Va diag fail.
 *
 * @param string $label
 * @param string $detail
 * @return string
 */
function va_diag_fail(string $label, string $detail = ''): string {
    return '<tr><td class="label">' . htmlspecialchars($label) . '</td>'
         . '<td class="fail">FAIL</td>'
         . '<td class="val">' . htmlspecialchars($detail) . '</td></tr>';
}

/**
 * Va diag info.
 *
 * @param string $label
 * @param string $value
 * @return string
 */
function va_diag_info(string $label, string $value = ''): string {
    return '<tr><td class="label">' . htmlspecialchars($label) . '</td>'
         . '<td class="info">INFO</td>'
         . '<td class="val">' . htmlspecialchars($value) . '</td></tr>';
}

$rowsdb        = '';
$rowsexpl      = '';
$rowsaudio     = '';
$rowsphpjs     = '';
$rowsamd       = '';
$rowssource    = '';
$overallpass   = true;

// SECTION 1: DB persistence — stored questions.

$dbquestions = $DB->get_records(
    'aivideoactivity_questions',
    ['aivideoactivityid' => $activity->id],
    'questionnumber ASC'
);

if (empty($dbquestions)) {
    $rowsdb .= va_diag_info('Stored questions', 'No questions generated yet for this activity');
} else {
    $total = count($dbquestions);
    $mcqcount       = 0;
    $cardselectcount = 0;
    $othercount     = 0;
    foreach ($dbquestions as $dq) {
        $qd = json_decode($dq->questiondata ?? '{}', true);
        $type = $qd['type'] ?? 'unknown';
        if ($type === 'mcq') {
            $mcqcount++;
        } else if ($type === 'cardselect') {
            $cardselectcount++;
        } else {
            $othercount++;
        }
    }
    $rowsdb .= va_diag_info('Stored questions total', "$total questions (MCQ: $mcqcount, Card Select:" .
        " $cardselectcount, Other: $othercount)");

    // Check each question's questiondata JSON parses cleanly.
    $badjson = 0;
    foreach ($dbquestions as $dq) {
        if (empty($dq->questiondata)) {
            $badjson++;
        } else {
            $decoded = json_decode($dq->questiondata, true);
            if (!is_array($decoded)) {
                $badjson++;
            }
        }
    }
    if ($badjson > 0) {
        $rowsdb .= va_diag_fail('questiondata JSON integrity', "$badjson / $total questions have invalid or" .
            " empty questiondata JSON");
        $overallpass = false;
    } else {
        $rowsdb .= va_diag_pass('questiondata JSON integrity', "All $total questions have valid JSON questiondata");
    }
}

// SECTION 2: Card Select — explanation order check (FIX-VA-CARDSELECT-EXPLANATION-ORDER v1.0.119).

if (empty($dbquestions)) {
    $rowsexpl .= va_diag_info('Card Select questions', 'No questions stored yet');
} else {
    $csquestions = [];
    foreach ($dbquestions as $dq) {
        $qd = json_decode($dq->questiondata ?? '{}', true);
        if (($qd['type'] ?? '') === 'cardselect') {
            $csquestions[] = ['row' => $dq, 'qd' => $qd];
        }
    }

    if (empty($csquestions)) {
        $rowsexpl .= va_diag_info('Card Select questions', 'No Card Select questions found in this activity');
    } else {
        $totalcs       = count($csquestions);
        $orderok       = 0;
        $orderfail     = 0;
        $missingexpl   = 0;
        $extracorrect  = 0;

        foreach ($csquestions as $csq) {
            $qd           = $csq['qd'];
            $qnum         = $csq['row']->questionnumber ?? '?';
            $cards        = $qd['cards'] ?? [];
            $correctindex = isset($qd['correctIndex']) ? intval($qd['correctIndex']) : 0;
            $explanations = $qd['explanations'] ?? null;

            if (!is_array($explanations) || count($explanations) !== count($cards)) {
                $rowsexpl .= va_diag_fail(
                    "Q{$qnum} Card Select explanations[]",
                    'explanations[] is missing or has wrong length (' . count($explanations ?? []) . ' vs ' . count($cards) .
                        ' cards). Run Regenerate Audio to rebuild.'
                );
                $missingexpl++;
                $overallpass = false;
                continue;
            }

            // Check that explanations[correctIndex] starts with "Correct.".
            $correctexpl = isset($explanations[$correctindex]) ? trim($explanations[$correctindex]) : '';
            $startscorrect = (stripos($correctexpl, 'correct') === 0);

            if (!$startscorrect) {
                // Find where "Correct." actually is.
                $foundat = -1;
                foreach ($explanations as $ei => $etxt) {
                    if (stripos(trim($etxt), 'correct') === 0) {
                        $foundat = $ei;
                        break;
                    }
                }
                if ($foundat === -1) {
                    $rowsexpl .= va_diag_fail(
                        "Q{$qnum} explanations[correctIndex={$correctindex}]",
                        "No explanation starts with 'Correct.' — all four explanations appear to be" .
                            " 'Incorrect.' text. Re-generate this question."
                    );
                } else {
                    $rowsexpl .= va_diag_fail(
                        "Q{$qnum} explanations[correctIndex={$correctindex}]",
                        "'Correct.' explanation is at index {$foundat}, not at correctIndex={$correctindex}." .
                            " This is the FIX-VA-CARDSELECT-EXPLANATION-ORDER bug. Regenerate this question with v1.0.119+" .
                            " server to fix."
                    );
                }
                $orderfail++;
                $overallpass = false;
            } else {
                // Also check no wrong-card explanation starts with "Correct.".
                $extraok = true;
                foreach ($explanations as $ei => $etxt) {
                    if ($ei === $correctindex) {
                        continue;
                    }
                    if (stripos(trim($etxt), 'correct') === 0) {
                        $rowsexpl .= va_diag_fail(
                            "Q{$qnum} explanations[{$ei}] (wrong card)",
                            "Wrong-card explanation at index {$ei} starts with 'Correct.' — student clicking" .
                                " this card would see 'Correct.' feedback. Regenerate with v1.0.119+ to fix."
                        );
                        $extracorrect++;
                        $extraok = false;
                        $overallpass = false;
                    }
                }
                if ($extraok) {
                    $short = mb_substr($correctexpl, 0, 60) . (mb_strlen($correctexpl) > 60 ? '…' : '');
                    $rowsexpl .= va_diag_pass(
                        "Q{$qnum} explanations[correctIndex={$correctindex}]",
                        '"' . $short . '"'
                    );
                    $orderok++;
                }
            }
        }

        if ($orderfail === 0 && $extracorrect === 0 && $missingexpl === 0) {
            $rowsexpl .= va_diag_pass(
                'Card Select explanation order (all questions)',
                "All {$totalcs} Card Select questions have explanations[correctIndex] starting with 'Correct.'" .
                    " — FIX-VA-CARDSELECT-EXPLANATION-ORDER is clean"
            );
        } else {
            $rowsexpl .= va_diag_info(
                'Card Select explanation order summary',
                "OK: {$orderok}, wrong-order: {$orderfail}, extra-Correct.: {$extracorrect}, missing explanations[]: {$missingexpl}"
            );
        }
    }
}

// SECTION 3: Audio data alignment.

if (empty($dbquestions)) {
    $rowsaudio .= va_diag_info('Card Select audio data', 'No questions stored yet');
} else {
    $cstotal   = 0;
    $adok      = 0;
    $adsingle  = 0;
    $admissing = 0;
    $adwrong   = 0;

    foreach ($dbquestions as $dq) {
        $qd = json_decode($dq->questiondata ?? '{}', true);
        if (($qd['type'] ?? '') !== 'cardselect') {
            continue;
        }
        $cstotal++;
        $qnum     = $dq->questionnumber ?? '?';
        $cards    = $qd['cards'] ?? [];
        $nc       = count($cards);
        $audiodata = $qd['audioData'] ?? null;

        if (!is_array($audiodata) || count($audiodata) === 0) {
            $rowsaudio .= va_diag_info(
                "Q{$qnum} audioData",
                "No audioData — voiceover is off or question was created before v1.0.110. v1.0.118 Chirp top-up" .
                    " will supply clips on demand during student playback."
            );
            $admissing++;
        } else if (count($audiodata) === 1 && $nc > 1) {
            $rowsaudio .= va_diag_fail(
                "Q{$qnum} audioData length",
                "audioData has 1 clip for {$nc} cards (pre-v1.0.117 generation). Wrong-card clicks fall back to" .
                    " Chirp top-up (v1.0.118). Regenerate Audio to get {$nc} per-card clips and eliminate top-up" .
                    " latency."
            );
            $adsingle++;
            $overallpass = false;
        } else if (count($audiodata) === $nc) {
            $emptyslots = count(array_filter($audiodata, fn($c) => empty($c)));
            if ($emptyslots > 0) {
                $rowsaudio .= va_diag_info(
                    "Q{$qnum} audioData",
                    count($audiodata) . " clips ({$emptyslots} empty slot(s) — Chirp top-up will fill them on demand)"
                );
            } else {
                $rowsaudio .= va_diag_pass(
                    "Q{$qnum} audioData",
                    count($audiodata) . " clips aligned with {$nc} cards — per-card TTS is correct"
                );
                $adok++;
            }
        } else {
            $rowsaudio .= va_diag_fail(
                "Q{$qnum} audioData length mismatch",
                count($audiodata) . " clips vs {$nc} cards — unexpected. Regenerate Audio to fix."
            );
            $adwrong++;
            $overallpass = false;
        }
    }

    if ($cstotal === 0) {
        $rowsaudio .= va_diag_info('Card Select audio data', 'No Card Select questions found in this activity');
    } else if ($adwrong === 0 && $adsingle === 0) {
        $rowsaudio .= va_diag_pass(
            'Card Select audio alignment (summary)',
            "All {$cstotal} Card Select questions — OK: {$adok}, missing (voiceover off): {$admissing}"
        );
    }
}

// SECTION 4: PHP → JS config (view.php injected variables).

// We simulate what view.php injects into the page by checking the DB columns
// that feed M.util.js_init_call / js_init_call for this activity.

$voiceovercol = isset($activity->voiceoverenabled) ? intval($activity->voiceoverenabled) : null;
if ($voiceovercol === null) {
    $rowsphpjs .= va_diag_fail('voiceoverEnabled in JS config', 'Column voiceoverenabled missing — DB upgrade may not have run');
    $overallpass = false;
} else if ($voiceovercol === 0) {
    $rowsphpjs .= va_diag_info('voiceoverEnabled in JS config', 'Value = 0 (voiceover is OFF for this activity)');
} else {
    $rowsphpjs .= va_diag_pass('voiceoverEnabled in JS config', 'Value = ' . $voiceovercol .
        ' — voiceover enabled, TTS clips will be played');
}

$scoringcol = isset($activity->scoringmode) ? $activity->scoringmode : null;
if ($scoringcol === null) {
    $rowsphpjs .= va_diag_info('scoringMode in JS config', 'Column scoringmode missing or null — will default in JS');
} else {
    $rowsphpjs .= va_diag_pass('scoringMode in JS config', '"' . $scoringcol . '"');
}

$stampscol = isset($activity->showchapterstamps) ? intval($activity->showchapterstamps) : null;
if ($stampscol === null) {
    $rowsphpjs .= va_diag_info('showChapterStamps in JS config', 'Column showchapterstamps missing or null —' .
        ' chapter stamps disabled');
} else if ($stampscol === 0) {
    $rowsphpjs .= va_diag_info('showChapterStamps in JS config', 'Value = 0 (chapter stamps OFF for this activity)');
} else {
    $rowsphpjs .= va_diag_pass('showChapterStamps in JS config', 'Value = ' . $stampscol . ' — chapter stamps enabled');
}

// SECTION 5: AMD build check.

$minjspath = __DIR__ . '/amd/build/videoactivity.min.js';

if (!file_exists($minjspath)) {
    $rowsamd .= va_diag_fail('videoactivity.min.js exists', 'File not found at amd/build/videoactivity.min.js —' .
        ' AMD build is missing');
    $overallpass = false;
} else {
    $minjs = file_get_contents($minjspath);
    $minsize = strlen($minjs);
    $rowsamd .= va_diag_pass('videoactivity.min.js exists', 'File size: ' . number_format($minsize) . ' bytes');

    // Check for Card Select key symbols.
    $symbols = [
        'checkCardSelectAnswer'            => 'Card Select answer checker',
        'fixCardSelectExplanationOrder'    => 'Explanation-order fix label (v1.0.119)',
        'va-card-option'                   => 'Card option CSS class',
        'va-cards-grid'                    => 'Cards grid CSS class',
        'topUpMissingClipAndPlay'          => 'Chirp top-up function (v1.0.118)',
        'explanations'                     => 'explanations[] field reference',
        'correctIndex'                     => 'correctIndex field reference',
        'hasPerCardText'                   => 'Per-card text guard variable',
    ];

    foreach ($symbols as $sym => $desc) {
        if (strpos($minjs, $sym) !== false) {
            $rowsamd .= va_diag_pass("AMD: $sym", $desc);
        } else {
            if (in_array($sym, ['fixCardSelectExplanationOrder'])) {
                // This is a server-side symbol — expected to be absent from JS.
                $rowsamd .= va_diag_info("AMD: $sym", "$desc — server-side only, correctly absent from JS");
            } else {
                $rowsamd .= va_diag_fail("AMD: $sym", "$desc — symbol missing from compiled JS; AMD build may be stale");
                $overallpass = false;
            }
        }
    }

    // Check AMD define wrapper is present (not ES module syntax).
    if (strpos($minjs, "define(") !== false) {
        $rowsamd .= va_diag_pass('AMD define() wrapper', 'Correct AMD format — not ES module syntax');
    } else {
        $rowsamd .= va_diag_fail('AMD define() wrapper', 'define() not found — file may be ES module format' .
            ' which Moodle cannot load');
        $overallpass = false;
    }
}

// SECTION 6: Source input fields.

// Check the activity has a video/audio source configured.
$videourl = $activity->videourl ?? '';
$audiosourcetype = $activity->audiosourcetype ?? '';
$audiofileurl = $activity->audiofileurl ?? '';

if (!empty($videourl)) {
    $rowssource .= va_diag_pass('videourl', '"' . htmlspecialchars(mb_substr($videourl, 0, 80)) . '"');
} else {
    $rowssource .= va_diag_info('videourl', 'Empty — this activity uses audio or no source configured yet');
}

if (!empty($audiosourcetype)) {
    $rowssource .= va_diag_pass('audiosourcetype', '"' . $audiosourcetype . '"');
    if (!empty($audiofileurl)) {
        $rowssource .= va_diag_pass('audiofileurl', '"' . htmlspecialchars(mb_substr($audiofileurl, 0, 80)) . '"');
    } else {
        $rowssource .= va_diag_info('audiofileurl', 'Empty — audio source type set but no file URL stored yet');
    }
} else {
    $rowssource .= va_diag_info('audiosourcetype', 'Not set (video-only activity or source not yet configured)');
}

// Check transcript is present (needed for question generation)
// FIX-VA-DIAG-TRANSCRIPT-FIELD (v1.0.121): DB column is 'transcripttext', not 'transcript'.
$transcript = $activity->transcripttext ?? '';
if (empty($transcript)) {
    $rowssource .= va_diag_fail('transcript', 'Empty — transcript must be provided before questions can be generated');
    $overallpass = false;
} else {
    $wc = str_word_count($transcript);
    $rowssource .= va_diag_pass('transcript', "$wc words stored");
}

// OUTPUT.

$css = <<<CSS
<style>
body { font-family: sans-serif; margin: 2rem; background: #f5f5f5; color: #111; }
h1   { font-size: 1.4rem; margin-bottom: .25rem; }
h2   { font-size: 1.1rem; margin: 1.5rem 0 .4rem; border-bottom: 1px solid #ccc; padding-bottom: .25rem; }
.box {
    background: #fff;
    border: 1px solid #ddd;
    border-radius: 6px;
    padding: 1.2rem 1.5rem;
    max-width: 900px;
    margin-bottom: 1.5rem;
}
.pass-box  { border-color: #5cb85c; background: #f0fff0; }
.fail-box  { border-color: #d9534f; background: #fff5f5; }
table { width: 100%; border-collapse: collapse; margin-top: .5rem; }
td, th { padding: .4rem .7rem; font-size: .85rem; border-bottom: 1px solid #eee; text-align: left; }
th     { background: #f0f0f0; font-weight: 600; }
.label { width: 38%; font-weight: 500; }
.val   { width: 52%; word-break: break-word; }
td.pass, td.fail, td.info { width: 10%; font-weight: 700; text-align: center; }
td.pass { color: #2a7a2a; }
td.fail { color: #c0392b; }
td.info { color: #2980b9; }
a { color: #0070f3; }
code { background: #eee; padding: 2px 5px; border-radius: 3px; }
.overall-pass {
    background: #d4edda;
    border: 1px solid #5cb85c;
    border-radius: 6px;
    padding: .8rem 1.2rem;
    max-width: 900px;
    margin-bottom: 1rem;
    font-weight: 600;
    color: #155724;
}
.overall-fail {
    background: #f8d7da;
    border: 1px solid #d9534f;
    border-radius: 6px;
    padding: .8rem 1.2rem;
    max-width: 900px;
    margin-bottom: 1rem;
    font-weight: 600;
    color: #721c24;
}
</style>
CSS;

$viewurl   = new moodle_url('/mod/aivideoactivity/view.php', ['id' => $cmid]);
$overallcls = $overallpass ? 'overall-pass' : 'overall-fail';
$overalltxt = $overallpass ? 'ALL CHECKS PASSED' : 'ONE OR MORE CHECKS FAILED — see FAIL rows below';

echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">';
echo '<title>VA Diag — ' . htmlspecialchars($activity->name) . '</title>';
echo $css;
echo '</head><body>';
echo '<h1>AI Video Activity — Diagnostic</h1>';
echo '<p><strong>Activity:</strong> ' . htmlspecialchars($activity->name) . ' &nbsp;|&nbsp; <strong>cmid:</strong> ' . $cmid;
echo ' &nbsp;|&nbsp; <a href="' . $viewurl->out() . '">View activity</a></p>';
echo '<div class="' . $overallcls . '">' . $overalltxt . '</div>';

$sections = [
    ['Section 1: DB Persistence — Stored Questions', $rowsdb],
    ['Section 2: Card Select Explanation Order (v1.0.119)', $rowsexpl],
    ['Section 3: Card Select Audio Data Alignment (v1.0.117–118)', $rowsaudio],
    ['Section 4: PHP → JS Config (view.php Injected Variables)', $rowsphpjs],
    ['Section 5: AMD Build — videoactivity.min.js', $rowsamd],
    ['Section 6: Source Input Fields', $rowssource],
];

foreach ($sections as [$title, $rows]) {
    if (empty($rows)) {
        continue;
    }
    echo '<h2>' . htmlspecialchars($title) . '</h2>';
    echo '<div class="box"><table>';
    echo '<tr><th class="label">Check</th><th>Result</th><th class="val">Detail</th></tr>';
    echo $rows;
    echo '</table></div>';
}

echo '<p style="color:#888;font-size:.8rem;margin-top:2rem">AI Video Activity Diagnostic v1.0.119 — Read-only.' .
    ' No data was modified.</p>';
echo '</body></html>';
