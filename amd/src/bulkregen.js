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
 * Site administration page: narrate older card select questions card by card, one question per request.
 *
 * @module     mod_aivideoactivity/bulkregen
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import {getString} from 'core/str';

const call = (methodname, args) => Ajax.call([{methodname, args}])[0].then(result => JSON.parse(result.json));

/**
 * Wire up the page.
 */
export const init = () => {
    const countBtn = document.getElementById('va-bulkregen-count-btn');
    const runBtn = document.getElementById('va-bulkregen-run-btn');
    const stopBtn = document.getElementById('va-bulkregen-stop-btn');
    const statusEl = document.getElementById('va-bulkregen-status');
    const progressWrap = document.getElementById('va-bulkregen-progress-wrap');
    const progressBar = document.getElementById('va-bulkregen-progress-bar');
    const progressLabel = document.getElementById('va-bulkregen-progress-label');
    const logEl = document.getElementById('va-bulkregen-log');
    if (!countBtn) {
        return;
    }
    let totalLegacy = 0;
    let processed = 0;
    let lastId = 0;
    let stopRequested = false;

    const logLine = (msg) => {
        logEl.classList.remove('d-none');
        const line = document.createElement('div');
        line.textContent = '[' + new Date().toLocaleTimeString() + '] ' + msg;
        logEl.appendChild(line);
        logEl.scrollTop = logEl.scrollHeight;
    };
    const setStatus = async(key, a) => {
        statusEl.textContent = await getString(key, 'mod_aivideoactivity', a);
    };
    const updateProgress = () => {
        const pct = totalLegacy > 0 ? Math.min(100, Math.floor((processed / totalLegacy) * 100)) : 0;
        progressBar.style.width = pct + '%';
        progressBar.setAttribute('aria-valuenow', pct);
        progressLabel.textContent = processed + ' / ' + totalLegacy + ' (' + pct + '%)';
    };
    const finish = () => {
        stopBtn.classList.add('d-none');
        runBtn.disabled = false;
        countBtn.disabled = false;
    };

    countBtn.addEventListener('click', async() => {
        countBtn.disabled = true;
        setStatus('bulkregen_counting');
        try {
            const resp = await call('mod_aivideoactivity_bulk_audio_count', {});
            countBtn.disabled = false;
            if (!resp.ok) {
                await setStatus('bulkregen_error', resp.error || '');
                return;
            }
            totalLegacy = parseInt(resp.legacy_cardselect, 10) || 0;
            const totalAll = parseInt(resp.total_cardselect, 10) || 0;
            await setStatus('bulkregen_counted', {total: totalAll, legacy: totalLegacy, done: totalAll - totalLegacy});
            if (totalLegacy === 0) {
                statusEl.textContent += ' ' + await getString('bulkregen_no_legacy', 'mod_aivideoactivity');
                runBtn.disabled = true;
            } else {
                runBtn.disabled = false;
                progressWrap.classList.remove('d-none');
                processed = 0;
                lastId = 0;
                updateProgress();
            }
        } catch (err) {
            countBtn.disabled = false;
            await setStatus('bulkregen_error', err.message || '');
        }
    });

    const processNext = async() => {
        if (stopRequested) {
            logLine(await getString('bulkregen_stopped', 'mod_aivideoactivity', processed));
            finish();
            return;
        }
        try {
            const resp = await call('mod_aivideoactivity_bulk_audio_step', {lastid: lastId});
            if (resp.done) {
                logLine(await getString('bulkregen_alldone', 'mod_aivideoactivity', processed));
                await setStatus('bulkregen_alldone', processed);
                progressBar.style.width = '100%';
                finish();
                return;
            }
            lastId = parseInt(resp.lastid, 10) || lastId;
            processed++;
            updateProgress();
            logLine(resp.ok ? resp.message : await getString('bulkregen_steperror', 'mod_aivideoactivity',
                {id: resp.lastid || '?', error: resp.error || ''}));
            setTimeout(processNext, resp.ok ? 200 : 500);
        } catch (err) {
            logLine(await getString('bulkregen_retrying', 'mod_aivideoactivity', err.message || ''));
            setTimeout(processNext, 5000);
        }
    };

    runBtn.addEventListener('click', async() => {
        if (totalLegacy === 0) {
            return;
        }
        runBtn.disabled = true;
        countBtn.disabled = true;
        stopBtn.classList.remove('d-none');
        stopBtn.disabled = false;
        stopRequested = false;
        logEl.textContent = '';
        logLine(await getString('bulkregen_running', 'mod_aivideoactivity') + ' (' + totalLegacy + ')');
        processNext();
    });

    stopBtn.addEventListener('click', async() => {
        stopRequested = true;
        stopBtn.disabled = true;
        logLine(await getString('bulkregen_stoprequested', 'mod_aivideoactivity'));
    });
};
