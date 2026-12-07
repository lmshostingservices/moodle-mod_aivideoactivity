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
 * Admin: bulk Card Select audio upgrade.
 *
 * FEAT-VA-BULK-CARDSELECT-AUDIO-UPGRADE (v1.0.114): site-admin-only page that
 * walks every cardselect question across the whole site and upgrades each
 * legacy single-clip question to the v1.0.110+ per-card 4-clip format by
 * calling /api/videoactivity-regenerate-audio for each one. Processes one
 * question per HTTP call (via the bulkregenstep ajax action) so the page
 * cannot time out even on large sites. Live progress bar + count badges.
 *
 * @package    mod_aivideoactivity
 * @copyright  2026 Essay Grader AI
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_login();
require_capability('moodle/site:config', context_system::instance());

$pageurl = new moodle_url('/mod/aivideoactivity/admin/bulkregen_cardselect.php');
$PAGE->set_context(context_system::instance());
$PAGE->set_url($pageurl);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('bulkregen_pagetitle', 'mod_aivideoactivity'));
$PAGE->set_heading(get_string('bulkregen_pagetitle', 'mod_aivideoactivity'));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('bulkregen_heading', 'mod_aivideoactivity'));

$ajaxurl = new moodle_url('/mod/aivideoactivity/ajax.php');
$sesskey = sesskey();
echo '<div style="max-width: 720px;">' . "\n";
echo '    <div style="padding: 16px; background: #f0f9ff; border: 1px solid #0ea5e9; border-radius: 8px;' .
    ' margin-bottom: 16px;">' . "\n";
echo '        <p style="margin: 0;">';

echo get_string('bulkregen_info', 'mod_aivideoactivity');
echo '</p>' . "\n";
echo '    </div>' . "\n";
echo '    <div style="padding: 12px; background: #fef3c7; border: 1px solid #f59e0b; border-radius: 8px;' .
    ' margin-bottom: 16px;">' . "\n";
echo '        <p style="margin: 0;"><strong>How this works:</strong> the page processes one question per HTTP' .
    ' call to avoid server timeouts. Click <em>Count</em> first to see how many legacy questions' .
    ' will be upgraded, then click <em>Run</em>. The progress bar fills as each question is' .
    ' processed. You can safely close the page mid-run and resume later — already-upgraded questions' .
    ' are skipped automatically.</p>' . "\n";
echo '    </div>' . "\n";
echo '    <div style="margin: 16px 0;">' . "\n";
echo '        <button type="button" id="va-bulkregen-count-btn" class="btn btn-secondary"' .
    ' data-testid="button-bulkregen-count">' . "\n";

echo get_string('bulkregen_count_button', 'mod_aivideoactivity');
echo '        </button>' . "\n";
echo '        <button type="button" id="va-bulkregen-run-btn" class="btn btn-primary"' .
    ' data-testid="button-bulkregen-run" disabled>' . "\n";

echo get_string('bulkregen_run_button', 'mod_aivideoactivity');
echo '        </button>' . "\n";
echo '        <button type="button" id="va-bulkregen-stop-btn" class="btn btn-warning"' .
    ' data-testid="button-bulkregen-stop" style="display: none;">' . "\n";
echo '            Stop' . "\n";
echo '        </button>' . "\n";
echo '    </div>' . "\n";
echo '    <div id="va-bulkregen-status" style="padding: 12px; background: #f8fafc; border: 1px solid #cbd5e1;' .
    ' border-radius: 8px; min-height: 60px; margin-bottom: 12px; font-family: monospace; font-size:' .
    ' 13px;">' . "\n";
echo '        Click "Count" to begin.' . "\n";
echo '    </div>' . "\n";
echo '    <div id="va-bulkregen-progress-wrap" style="display: none; margin-bottom: 12px;">' . "\n";
echo '        <div style="background: #e2e8f0; border-radius: 6px; overflow: hidden; height: 24px; position: relative;">' . "\n";
echo '            <div id="va-bulkregen-progress-bar" style="background: #0ea5e9; height: 100%; width: 0%;' .
    ' transition: width 0.3s;"></div>' . "\n";
echo '            <div id="va-bulkregen-progress-label" style="position: absolute; top: 0; left: 0; right: 0;' .
    ' bottom: 0; text-align: center; line-height: 24px; font-weight: 600; color: #0f172a;">0 /' .
    ' 0</div>' . "\n";
echo '        </div>' . "\n";
echo '    </div>' . "\n";
echo '    <div id="va-bulkregen-log" style="padding: 12px; background: #0f172a; color: #e2e8f0; border-radius:' .
    ' 8px; max-height: 300px; overflow-y: auto; font-family: monospace; font-size: 12px;' .
    ' line-height: 1.5; display: none;"></div>' . "\n";
echo '</div>' . "\n";
echo '<script>' . "\n";
echo '(function () {' . "\n";
echo '    var ajaxUrl = \'';

echo $ajaxurl->out(false);
echo '\';' . "\n";
echo '    var sesskey = \'';

echo $sesskey;
echo '\';' . "\n";
echo '    var countBtn = document.getElementById(\'va-bulkregen-count-btn\');' . "\n";
echo '    var runBtn = document.getElementById(\'va-bulkregen-run-btn\');' . "\n";
echo '    var stopBtn = document.getElementById(\'va-bulkregen-stop-btn\');' . "\n";
echo '    var statusEl = document.getElementById(\'va-bulkregen-status\');' . "\n";
echo '    var progressWrap = document.getElementById(\'va-bulkregen-progress-wrap\');' . "\n";
echo '    var progressBar = document.getElementById(\'va-bulkregen-progress-bar\');' . "\n";
echo '    var progressLabel = document.getElementById(\'va-bulkregen-progress-label\');' . "\n";
echo '    var logEl = document.getElementById(\'va-bulkregen-log\');' . "\n";
echo '    var totalLegacy = 0;' . "\n";
echo '    var processed = 0;' . "\n";
echo '    var lastId = 0;' . "\n";
echo '    var stopRequested = false;' . "\n";
echo '    function logLine(msg) {' . "\n";
echo '        logEl.style.display = \'block\';' . "\n";
echo '        var line = document.createElement(\'div\');' . "\n";
echo '        var ts = new Date().toLocaleTimeString();' . "\n";
echo '        line.textContent = \'[\' + ts + \'] \' + msg;' . "\n";
echo '        logEl.appendChild(line);' . "\n";
echo '        logEl.scrollTop = logEl.scrollHeight;' . "\n";
echo '    }' . "\n";
echo '    function updateProgress() {' . "\n";
echo '        var pct = totalLegacy > 0 ? Math.min(100, Math.floor((processed / totalLegacy) * 100)) : 0;' . "\n";
echo '        progressBar.style.width = pct + \'%\';' . "\n";
echo '        progressLabel.textContent = processed + \' / \' + totalLegacy + \' (\' + pct + \'%)\';' . "\n";
echo '    }' . "\n";
echo '    function postForm(action, extra) {' . "\n";
echo '        var fd = new FormData();' . "\n";
echo '        fd.append(\'action\', action);' . "\n";
echo '        fd.append(\'sesskey\', sesskey);' . "\n";
echo '        if (extra) {' . "\n";
echo '            for (var k in extra) {' . "\n";
echo '                if (Object.prototype.hasOwnProperty.call(extra, k)) {' . "\n";
echo '                    fd.append(k, extra[k]);' . "\n";
echo '                }' . "\n";
echo '            }' . "\n";
echo '        }' . "\n";
echo '        return fetch(ajaxUrl, { method: \'POST\', body: fd, credentials: \'same-origin\' })' . "\n";
echo '            .then(function (r) { return r.json(); });' . "\n";
echo '    }' . "\n";
echo '    countBtn.addEventListener(\'click\', function () {' . "\n";
echo '        countBtn.disabled = true;' . "\n";
echo '        statusEl.textContent = \'Counting Card Select questions...\';' . "\n";
echo '        postForm(\'bulkregencount\').then(function (resp) {' . "\n";
echo '            countBtn.disabled = false;' . "\n";
echo '            if (!resp.ok) {' . "\n";
echo '                statusEl.textContent = \'Error: \' + (resp.error || \'unknown\');' . "\n";
echo '                return;' . "\n";
echo '            }' . "\n";
echo '            totalLegacy = parseInt(resp.legacy_cardselect, 10) || 0;' . "\n";
echo '            var totalAll = parseInt(resp.total_cardselect, 10) || 0;' . "\n";
echo '            statusEl.innerHTML =' . "\n";
echo '                \'<strong>Total Card Select questions on site:</strong> \' + totalAll + \'<br>\' +' . "\n";
echo '                \'<strong>Legacy (single-clip, need upgrade):</strong> \' + totalLegacy + \'<br>\' +' . "\n";
echo '                \'<strong>Already upgraded (per-card audio):</strong> \' + (totalAll - totalLegacy);' . "\n";
echo '            if (totalLegacy === 0) {' . "\n";
echo '                statusEl.innerHTML += \'<br><br><em>';

echo get_string('bulkregen_no_legacy', 'mod_aivideoactivity');
echo '</em>\';' . "\n";
echo '                runBtn.disabled = true;' . "\n";
echo '            } else {' . "\n";
echo '                runBtn.disabled = false;' . "\n";
echo '                progressWrap.style.display = \'block\';' . "\n";
echo '                processed = 0;' . "\n";
echo '                lastId = 0;' . "\n";
echo '                updateProgress();' . "\n";
echo '            }' . "\n";
echo '        }).catch(function (err) {' . "\n";
echo '            countBtn.disabled = false;' . "\n";
echo '            statusEl.textContent = \'Network error: \' + err.message;' . "\n";
echo '        });' . "\n";
echo '    });' . "\n";
echo '    function processNext() {' . "\n";
echo '        if (stopRequested) {' . "\n";
echo '            logLine(\'Stopped by user.\');' . "\n";
echo '            stopBtn.style.display = \'none\';' . "\n";
echo '            runBtn.disabled = false;' . "\n";
echo '            countBtn.disabled = false;' . "\n";
echo '            statusEl.innerHTML += \'<br><strong>Stopped.</strong> \' + processed + \' question(s) upgraded so far.\';' . "\n";
echo '            return;' . "\n";
echo '        }' . "\n";
echo '        postForm(\'bulkregenstep\', { lastid: lastId }).then(function (resp) {' . "\n";
echo '            if (!resp.ok && !resp.done) {' . "\n";
echo '                logLine(\'Error on id=\' + (resp.lastid || \'?\') + \': \' + (resp.error || \'unknown\')' .
    ' + \' — continuing.\');' . "\n";
echo '                if (resp.lastid) lastId = parseInt(resp.lastid, 10);' . "\n";
echo '                processed++;' . "\n";
echo '                updateProgress();' . "\n";
echo '                setTimeout(processNext, 500);' . "\n";
echo '                return;' . "\n";
echo '            }' . "\n";
echo '            if (resp.done) {' . "\n";
echo '                logLine(\'All done. \' + processed + \' question(s) upgraded.\');' . "\n";
echo '                stopBtn.style.display = \'none\';' . "\n";
echo '                countBtn.disabled = false;' . "\n";
echo '                statusEl.innerHTML += \'<br><br><strong style="color: #047857;">';

echo get_string('bulkregen_done', 'mod_aivideoactivity');
echo '</strong> Upgraded \' + processed + \' question(s).\';' . "\n";
echo '                progressBar.style.width = \'100%\';' . "\n";
echo '                progressLabel.textContent = processed + \' / \' + processed + \' (100%)\';' . "\n";
echo '                return;' . "\n";
echo '            }' . "\n";
echo '            lastId = parseInt(resp.lastid, 10) || lastId;' . "\n";
echo '            processed++;' . "\n";
echo '            updateProgress();' . "\n";
echo '            logLine(resp.message || (\'Upgraded id=\' + resp.lastid));' . "\n";
echo '            // Tiny pause to keep the browser UI responsive and avoid hammering the SaaS.' . "\n";
echo '            setTimeout(processNext, 200);' . "\n";
echo '        }).catch(function (err) {' . "\n";
echo '            logLine(\'Network error: \' + err.message + \' — retrying in 5s.\');' . "\n";
echo '            setTimeout(processNext, 5000);' . "\n";
echo '        });' . "\n";
echo '    }' . "\n";
echo '    runBtn.addEventListener(\'click\', function () {' . "\n";
echo '        if (totalLegacy === 0) return;' . "\n";
echo '        runBtn.disabled = true;' . "\n";
echo '        countBtn.disabled = true;' . "\n";
echo '        stopBtn.style.display = \'inline-block\';' . "\n";
echo '        stopRequested = false;' . "\n";
echo '        logEl.style.display = \'block\';' . "\n";
echo '        logEl.innerHTML = \'\';' . "\n";
echo '        logLine(\'';

echo get_string('bulkregen_running', 'mod_aivideoactivity');
echo ' (\' + totalLegacy + \' question(s) to process)\');' . "\n";
echo '        processNext();' . "\n";
echo '    });' . "\n";
echo '    stopBtn.addEventListener(\'click\', function () {' . "\n";
echo '        stopRequested = true;' . "\n";
echo '        stopBtn.disabled = true;' . "\n";
echo '        logLine(\'Stop requested...\');' . "\n";
echo '    });' . "\n";
echo '})();' . "\n";
echo '</script>' . "\n";

echo $OUTPUT->footer();
