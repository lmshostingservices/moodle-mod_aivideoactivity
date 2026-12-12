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

namespace mod_aivideoactivity\local;

/**
 * The work behind the activity's web services (classes/external).
 *
 * Each external function checks the context and capability, then calls one method here. Every method answers with
 * the array the page's JavaScript reads.
 *
 * @package    mod_aivideoactivity
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class service {
    /**
     * LMS Labs address and credentials: AI Grader Central Config first, then this plugin's settings.
     *
     * @return string[] [apibase, siteid, apikey]
     */
    public static function credentials(): array {
        global $CFG;
        $apibase = get_config('mod_aivideoactivity', 'apiurl');
        if (empty($apibase)) {
            $apibase = 'https://lms-labs.com';
        }
        $apibase = rtrim($apibase, '/');
        $aiconfiglib = $CFG->dirroot . '/local/aiconfig/lib.php';
        if (file_exists($aiconfiglib)) {
            require_once($aiconfiglib);
        }
        $siteid = '';
        $apikey = '';
        if (function_exists('local_aiconfig_get_siteid')) {
            $siteid = trim(local_aiconfig_get_siteid() ?? '');
        }
        if (function_exists('local_aiconfig_get_apikey')) {
            $apikey = trim(local_aiconfig_get_apikey() ?? '');
        }
        if (empty($siteid)) {
            $siteid = trim(get_config('mod_aivideoactivity', 'siteid') ?? '');
        }
        if (empty($apikey)) {
            $apikey = trim(get_config('mod_aivideoactivity', 'apikey') ?? '');
        }
        return [$apibase, $siteid, $apikey];
    }

    /**
     * Tell Client Portal (when installed) what LMS Labs charged for a call, so the site owner can bill the client.
     * Only the service's own figure is used: prices here depend on the transcript length and settings.
     *
     * @param \context|null $context
     * @param mixed $reply decoded reply
     * @param string $description
     * @param string $ref job id, so a polled job is counted once
     * @return void
     */
    public static function report_usage($context, $reply, $description, $ref = '') {
        global $USER;
        if (method_exists('\\local_clientportal\\api', 'record_lmslabs_call')) {
            $contextid = $context ? (int)$context->id : (int)\context_system::instance()->id;
            \local_clientportal\api::record_lmslabs_call(
                (int)$USER->id,
                $contextid,
                'mod_aivideoactivity',
                $reply,
                0,
                $description,
                (string)$ref
            );
        }
    }

    /**
     * Action getcredits.
     *
     * @param array $p parameters
     * @param \stdClass|null $cm course module
     * @param \stdClass|null $videoactivity activity record
     * @param \context $context context
     * @return array
     */
    public static function getcredits(array $p, ?\stdClass $cm, ?\stdClass $videoactivity, \context $context): array {
        [$apibase, $siteid, $apikey] = self::credentials();
        // Bring your own AI: question writing on the site's own AI needs no LMS Labs balance.
        if (\mod_aivideoactivity\byok::uses('text') && (strlen($siteid) === 0 || strlen($apikey) === 0)) {
            return (['ok' => true, 'credits' => null, 'ownAi' => \mod_aivideoactivity\byok::state()]);
        }
        // Debug: Check if credentials are configured (including whitespace-only check).
        if (strlen($siteid) === 0 || strlen($apikey) === 0) {
            return ([
                'ok' => false,
                'error' => get_string('not_configured', 'mod_aivideoactivity'),
                'debug' => [
                    'hasSiteId' => strlen($siteid) > 0,
                    'hasApiKey' => strlen($apikey) > 0,
                    'apiBase' => $apibase,
                    'siteIdLength' => strlen($siteid),
                    'apiKeyLength' => strlen($apikey),
                ],
            ]);
        }

        // Fetch credits from API (GET request with query parameters).
        // Note: Must specify '&' as separator - some PHP configs default to '&amp;' which breaks URLs.
        $url = $apibase . '/api/credits?' . http_build_query([
            'siteId' => $siteid,
            'apiKey' => $apikey,
        ], '', '&');

        $curl = new \curl();
        $curl->setopt(['CURLOPT_TIMEOUT' => 30, 'CURLOPT_SSL_VERIFYPEER' => true, 'CURLOPT_FOLLOWLOCATION' => true]);
        $response = $curl->get($url);
        $curlerror = $curl->error;
        $httpcode = $curl->info['http_code'];

        if ($curlerror) {
            return ([
                'ok' => false,
                'error' => get_string('error_connection', 'mod_aivideoactivity', $curlerror),
                'debug' => ['httpCode' => $httpcode, 'curlError' => $curlerror],
            ]);
        }

        if ($httpcode === 200) {
            $result = json_decode($response, true);
            if (isset($result['credits'])) {
                return (['ok' => true, 'credits' => $result['credits'],
                    'ownAi' => \mod_aivideoactivity\byok::state()]);
            } else {
                return ([
                    'ok' => false,
                    'error' => get_string('error_apiresponse', 'mod_aivideoactivity'),
                    'debug' => ['httpCode' => $httpcode, 'response' => substr($response, 0, 200)],
                ]);
            }
        } else {
            $result = json_decode($response, true);
            return ([
                'ok' => false,
                'error' => $result['error'] ?? get_string('error_apihttp', 'mod_aivideoactivity', $httpcode),
                'debug' => [
                    'httpCode' => $httpcode,
                    'response' => substr($response, 0, 200),
                    'requestUrl' => preg_replace('/apiKey=[^&]+/', 'apiKey=[REDACTED]', $url),
                    'siteIdSent' => $siteid,
                    'apiKeyLengthSent' => strlen($apikey),
                ],
            ]);
        }
    }

    /**
     * Action generate.
     *
     * @param array $p parameters
     * @param \stdClass|null $cm course module
     * @param \stdClass|null $videoactivity activity record
     * @param \context $context context
     * @return array
     */
    public static function generate(array $p, ?\stdClass $cm, ?\stdClass $videoactivity, \context $context): array {
        [$apibase, $siteid, $apikey] = self::credentials();
        $cmid = $cm ? (int)$cm->id : 0;
        // Start video activity question generation from transcript.
        // Free-form rich text/HTML, escaped or format_text()d on output.
        $transcriptraw = $p['transcript'];
        $transcript = clean_param($transcriptraw, PARAM_TEXT);

        // Validate transcript not empty.
        if (empty(trim($transcript))) {
            return (['ok' => false, 'error' => get_string('error_transcriptrequired', 'mod_aivideoactivity')]);
        }

        // Validate minimum length.
        if (strlen(trim($transcript)) < 50) {
            return (['ok' => false, 'error' => get_string('error_transcriptshort', 'mod_aivideoactivity')]);
        }

        // Limit transcript length to prevent abuse.
        if (strlen($transcript) > 50000) {
            return (['ok' => false, 'error' => get_string('error_transcriptlong', 'mod_aivideoactivity')]);
        }

        $numquestions = $p['numquestions'];
        $numquestions = max(1, min(20, $numquestions)); // Clamp between 1-20.

        // Voice settings.
        $voiceoverenabled = $p['voiceoverenabled'];
        $voicelanguage = $p['voicelanguage'];
        $voicegender = $p['voicegender'];
        $voiceid = $p['voiceid'];

        // Extra AI instructions (sanitized).
        $extrainstructions = clean_param($p['extrainstructions'], PARAM_TEXT);
        if (strlen($extrainstructions) > 2000) {
            $extrainstructions = substr($extrainstructions, 0, 2000);
        }

        // Question type and scenario context.
        $questiontype = $p['questiontype'];
        if (!in_array($questiontype, ['application', 'scenario', 'mixed'])) {
            $questiontype = 'application';
        }
        $bloomlevel = $p['bloomlevel'];
        if ($bloomlevel < 1 || $bloomlevel > 6) {
            $bloomlevel = 3;
        }
        $scenariocountry = $p['scenariocountry'];
        $scenarioindustry = $p['scenarioindustry'];
        $scenariosubindustry = clean_param($p['scenariosubindustry'], PARAM_TEXT);
        $scenariojoblevel = clean_param($p['scenariojoblevel'], PARAM_TEXT);
        $scenariojobroles = clean_param($p['scenariojobroles'], PARAM_TEXT);

        $selectedformatsraw = $p['selectedformats'];
        $allowedformats = [
            'mcq',
            'cardselect',
            'matching',
            'ordering',
            'columnsort',
            'categorysort',
            'flashcards',
            'truefalseswipe',
            'fillinblank',
        ];
        $selectedformats = [];
        if (!empty($selectedformatsraw)) {
            $parsed = json_decode($selectedformatsraw, true);
            if (is_array($parsed)) {
                foreach ($parsed as $fmt) {
                    if (in_array($fmt, $allowedformats)) {
                        $selectedformats[] = $fmt;
                    }
                }
            }
        }
        if (empty($selectedformats)) {
            $selectedformats = ['mcq'];
        }

        $url = $apibase . '/api/generate-videoactivity';
        $payload = [
            'siteId' => $siteid,
            'apiKey' => $apikey,
            'cmid' => $cmid,
            'videoactivityId' => $videoactivity->id,
            'transcript' => $transcript,
            'numQuestions' => $numquestions,
            'voiceoverEnabled' => (bool)$voiceoverenabled,
            'voiceLanguage' => $voicelanguage,
            'voiceGender' => $voicegender,
            'voiceId' => $voiceid,
            'extraInstructions' => $extrainstructions,
            'questionType' => $questiontype,
            'bloomLevel' => $bloomlevel,
            'scenarioCountry' => $scenariocountry,
            'scenarioIndustry' => $scenarioindustry,
            'scenarioSubindustry' => $scenariosubindustry,
            'scenarioJobLevel' => $scenariojoblevel,
            'scenarioJobRoles' => $scenariojobroles,
            'selectedFormats' => $selectedformats,
        ];
        // Bring your own AI: the questions are written on the site's own AI, by a task the page polls.
        if (\mod_aivideoactivity\byok::uses('text')) {
            return (\mod_aivideoactivity\byok::start_generation($payload, $context));
        }
        // Questions on credits, narration on the site's own voice: LMS Labs writes them without voiceover.
        $ownvoice = $payload['voiceoverEnabled'] && \mod_aivideoactivity\byok::uses('voice');
        if ($ownvoice) {
            $payload['voiceoverEnabled'] = false;
        }
        $data = json_encode($payload);

        $curl = new \curl();
        $curl->setopt(['CURLOPT_TIMEOUT' => 120]);
        $curl->setHeader(['Content-Type: application/json']);
        $response = $curl->post($url, $data);
        $curlerror = $curl->error;
        $httpcode = $curl->info['http_code'];

        if ($curlerror) {
            return (['ok' => false, 'error' => get_string('error_connection', 'mod_aivideoactivity', $curlerror)]);
        }

        if ($httpcode === 200) {
            $result = json_decode($response, true);
            if (is_array($result) && empty($result['jobId'])) {
                self::report_usage($context, $result, 'Video questions');
            }
            if ($result === null) {
                return (['ok' => false, 'error' => get_string('error_apiresponse', 'mod_aivideoactivity')]);
            } else {
                if ($ownvoice && !empty($result['ok']) && !empty($result['jobId'])) {
                    \mod_aivideoactivity\byok::narrate_later((string)$result['jobId'], $context, $voicelanguage, $voiceid);
                }
                return ($result);
            }
        } else {
            $result = json_decode($response, true);
            $error = $result['error'] ?? get_string('error_apihttp', 'mod_aivideoactivity', $httpcode);
            return (['ok' => false, 'error' => $error]);
        }
    }

    /**
     * Action status.
     *
     * @param array $p parameters
     * @param \stdClass|null $cm course module
     * @param \stdClass|null $videoactivity activity record
     * @param \context $context context
     * @return array
     */
    public static function status(array $p, ?\stdClass $cm, ?\stdClass $videoactivity, \context $context): array {
        [$apibase, $siteid, $apikey] = self::credentials();
        // Check generation status.
        // Opaque job identifier token compared server-side.
        $jobid = $p['jobid'];

        // Bring your own AI: a generation (or its narration) running on the site's own AI.
        $ownstatus = \mod_aivideoactivity\byok::status((string)$jobid, $context);
        if ($ownstatus !== null) {
            return ($ownstatus);
        }

        $url = $apibase . '/api/videoactivity-status/' . urlencode($jobid);

        $curl = new \curl();
        $curl->setopt(['CURLOPT_TIMEOUT' => 30]);
        $response = $curl->get($url);
        $httpcode = $curl->info['http_code'];

        if ($httpcode === 200) {
            $result = json_decode($response, true);
            if (is_array($result) && in_array($result['status'] ?? '', ['done', 'complete', 'completed'], true)) {
                // A finished job: Client Portal (when installed) bills it once.
                self::report_usage($context, $result, 'Video questions', (string)$jobid);
            }
            // Written by LMS Labs, to be narrated on the site's own voice.
            $ownstatus = is_array($result) ? \mod_aivideoactivity\byok::status((string)$jobid, $context, $result) : null;
            return ($ownstatus ?? $result);
        } else {
            return (['ok' => false, 'error' => get_string('error_jobstatus', 'mod_aivideoactivity')]);
        }
    }

    /**
     * Action savequestions.
     *
     * @param array $p parameters
     * @param \stdClass|null $cm course module
     * @param \stdClass|null $videoactivity activity record
     * @param \context $context context
     * @return array
     */
    public static function savequestions(array $p, ?\stdClass $cm, ?\stdClass $videoactivity, \context $context): array {
        global $DB;
        // Save generated questions to the database.
        // JSON blob, immediately json_decode()d and validated.
        $questions = $p['questions'];

        $questionsdata = json_decode($questions, true);
        if (!is_array($questionsdata)) {
            return (['ok' => false, 'error' => get_string('error_questionsdata', 'mod_aivideoactivity')]);
        }

        // Clear existing questions.
        $DB->delete_records('aivideoactivity_questions', ['aivideoactivityid' => $cm->instance]);

        // Allowed question types.
        $validtypes = [
            'mcq',
            'cardselect',
            'matching',
            'ordering',
            'columnsort',
            'categorysort',
            'flashcards',
            'truefalseswipe',
            'fillinblank',
        ];

        // Insert new questions.
        $questionnumber = 1;
        foreach ($questionsdata as $q) {
            $record = new \stdClass();
            $record->aivideoactivityid = $cm->instance;
            $record->questionnumber = $questionnumber++;
            $record->questiontext = $q['question'] ?? '';

            // Determine question type.
            $qtype = isset($q['type']) && in_array($q['type'], $validtypes) ? $q['type'] : 'mcq';
            $record->questiontype = $qtype;

            // Store full question data as JSON for all types.
            $record->questiondata = json_encode($q);

            // For MCQ, also populate legacy answer fields for backward compat.
            if ($qtype === 'mcq') {
                $record->answer1 = $q['options'][0] ?? '';
                $record->answer2 = $q['options'][1] ?? '';
                $record->answer3 = $q['options'][2] ?? '';
                $record->answer4 = $q['options'][3] ?? '';
                $record->correctanswer = $q['correctAnswer'] ?? 0;
                $explanations = $q['explanations'] ?? [];
                $record->feedback1 = $explanations[0] ?? '';
                $record->feedback2 = $explanations[1] ?? '';
                $record->feedback3 = $explanations[2] ?? '';
                $record->feedback4 = $explanations[3] ?? '';
            } else {
                $record->answer1 = '';
                $record->answer2 = '';
                $record->answer3 = '';
                $record->answer4 = '';
                $record->correctanswer = 0;
                $record->feedback1 = '';
                $record->feedback2 = '';
                $record->feedback3 = '';
                $record->feedback4 = '';
            }

            // Save audio data if available.
            if (!empty($q['audioData'])) {
                $record->audiodata = is_string($q['audioData']) ? $q['audioData'] : json_encode($q['audioData']);
            }
            $DB->insert_record('aivideoactivity_questions', $record);
        }

        // Update question count.
        $DB->set_field('aivideoactivity', 'questioncount', count($questionsdata), ['id' => $cm->instance]);

        return (['ok' => true, 'saved' => count($questionsdata)]);
    }

    /**
     * Action startattempt.
     *
     * @param array $p parameters
     * @param \stdClass|null $cm course module
     * @param \stdClass|null $videoactivity activity record
     * @param \context $context context
     * @return array
     */
    public static function startattempt(array $p, ?\stdClass $cm, ?\stdClass $videoactivity, \context $context): array {
        global $DB, $USER;
        // Start a new attempt for a student.

        $userid = $USER->id;

        // Use transaction to prevent race conditions (duplicate in-progress attempts).
        $transaction = $DB->start_delegated_transaction();
        try {
            // Check if there's an in-progress attempt (inside transaction for consistency).
            $inprogress = $DB->get_record('aivideoactivity_attempts', [
                'aivideoactivityid' => $videoactivity->id,
                'userid' => $userid,
                'status' => 0,
            ]);

            if ($inprogress) {
                $transaction->allow_commit();
                return ([
                    'ok' => true,
                    'attemptid' => $inprogress->id,
                    'resumed' => true,
                    'currentquestion' => (int)$inprogress->currentquestion,
                    'answers' => json_decode($inprogress->answers, true) ?: [],
                ]);
            }

            // Check if user can start a new attempt.
            if (!aivideoactivity_can_attempt($videoactivity, $userid)) {
                $transaction->allow_commit();
                $maxattempts = aivideoactivity_effective_maxattempts($videoactivity, $userid);
                return ([
                    'ok' => false,
                    'error' => get_string('attemptslimitreached', 'mod_aivideoactivity', $maxattempts),
                ]);
            }

            // Create new attempt.
            $now = time();
            $attempt = new \stdClass();
            $attempt->aivideoactivityid = $videoactivity->id;
            $attempt->userid = $userid;
            $attempt->currentquestion = 0;
            $attempt->answers = '{}';
            $attempt->correctcount = 0;
            $attempt->totalcount = 0;
            $attempt->status = 0;
            $attempt->timecreated = $now;
            $attempt->timemodified = $now;
            $attempt->timestarted = $now;
            $attempt->timeended = null;

            $attemptid = $DB->insert_record('aivideoactivity_attempts', $attempt);
            $transaction->allow_commit();

            return ([
                'ok' => true,
                'attemptid' => $attemptid,
                'resumed' => false,
                'currentquestion' => 0,
                'answers' => [],
            ]);
        } catch (\Exception $e) {
            $transaction->rollback($e);
            return (['ok' => false, 'error' => get_string('error_startattempt', 'mod_aivideoactivity')]);
        }
    }

    /**
     * Action submitanswer: check a learner's whole answer on the server, record it, and return the feedback.
     *
     * With attemptid 0 nothing is recorded; that is the teacher's preview and needs the create capability.
     *
     * @param array $p parameters (attemptid, questionid, response JSON)
     * @param \stdClass|null $cm course module
     * @param \stdClass|null $videoactivity activity record
     * @param \context $context context
     * @return array
     */
    public static function submitanswer(array $p, ?\stdClass $cm, ?\stdClass $videoactivity, \context $context): array {
        global $DB;
        $attempt = self::attempt_or_preview((int)$p['attemptid'], $videoactivity, $context);
        $record = self::question_record((int)$p['questionid'], $videoactivity);
        $q = player::full_question($record);
        $response = json_decode((string)$p['response'], true);
        if (!is_array($response)) {
            $response = [];
        }
        $firstonly = !empty($videoactivity->scoringmode);
        $answers = $attempt ? (json_decode($attempt->answers, true) ?: []) : [];
        $qid = (string)$record->id;
        $steps = (isset($answers[$qid]['steps']) && is_array($answers[$qid]['steps'])) ? $answers[$qid]['steps'] : [];
        if (!$attempt && in_array($q['type'], player::STEP_TYPES, true)) {
            // A preview keeps no steps: the teacher's own run of the items stands.
            $steps = self::preview_steps($response);
        }
        $fb = player::grade($q, $attempt ? (int)$attempt->id : 0, $response, $steps, $firstonly);
        $fb = self::add_card_audio($fb, $q, $record, $videoactivity, $context);

        if ($attempt) {
            $locked = $firstonly && isset($answers[$qid]) && array_key_exists('iscorrect', $answers[$qid]);
            if ($locked) {
                // First attempt only: the first answer stands.
                $fb['iscorrect'] = !empty($answers[$qid]['iscorrect']);
                $fb['locked'] = true;
            } else {
                $answers[$qid] = [
                    'answer' => isset($fb['original']) ? (int)$fb['original'] : $response,
                    'iscorrect' => (bool)$fb['iscorrect'],
                    'steps' => $steps,
                ];
            }
            [$correct, $answered] = player::counts($answers);
            $attempt->answers = json_encode($answers);
            $attempt->currentquestion = max((int)$attempt->currentquestion, (int)$record->questionnumber);
            $attempt->correctcount = $correct;
            $attempt->totalcount = $answered;
            $attempt->timemodified = time();
            $DB->update_record('aivideoactivity_attempts', $attempt);
        }
        unset($fb['original']);
        $fb['ok'] = true;
        return $fb;
    }

    /**
     * Action checkstep: check one item of a true/false or sorting question, and record the result.
     *
     * @param array $p parameters (attemptid, questionid, item, choice)
     * @param \stdClass|null $cm course module
     * @param \stdClass|null $videoactivity activity record
     * @param \context $context context
     * @return array
     */
    public static function checkstep(array $p, ?\stdClass $cm, ?\stdClass $videoactivity, \context $context): array {
        global $DB;
        $attempt = self::attempt_or_preview((int)$p['attemptid'], $videoactivity, $context);
        $record = self::question_record((int)$p['questionid'], $videoactivity);
        $q = player::full_question($record);
        $firstonly = !empty($videoactivity->scoringmode);
        $res = player::check_step($q, $attempt ? (int)$attempt->id : 0, (int)$p['item'], (string)$p['choice'], $firstonly);
        if ($attempt) {
            $answers = json_decode($attempt->answers, true) ?: [];
            $qid = (string)$record->id;
            if (!isset($answers[$qid]) || !is_array($answers[$qid])) {
                $answers[$qid] = ['steps' => []];
            }
            if (!array_key_exists('iscorrect', $answers[$qid])) {
                $orig = (string)$res['item'];
                $step = $answers[$qid]['steps'][$orig] ?? null;
                if ($step === null) {
                    $step = ['first' => (bool)$res['correct'], 'solved' => false];
                }
                $step['solved'] = $step['solved'] || $res['correct'];
                $answers[$qid]['steps'][$orig] = $step;
                $attempt->answers = json_encode($answers);
                $attempt->timemodified = time();
                $DB->update_record('aivideoactivity_attempts', $attempt);
            }
        }
        unset($res['item']);
        $res['ok'] = true;
        return $res;
    }

    /**
     * Action finishattempt.
     *
     * @param array $p parameters
     * @param \stdClass|null $cm course module
     * @param \stdClass|null $videoactivity activity record
     * @param \context $context context
     * @return array
     */
    public static function finishattempt(array $p, ?\stdClass $cm, ?\stdClass $videoactivity, \context $context): array {
        global $DB, $USER;
        $attempt = self::attempt_or_preview((int)$p['attemptid'], $videoactivity, $context, false);
        $course = get_course($cm->course);

        $answers = json_decode($attempt->answers, true) ?: [];
        [$correctcount] = player::counts($answers);
        // Every question counts: one left unanswered scores nothing.
        $totalcount = max(
            $DB->count_records('aivideoactivity_questions', ['aivideoactivityid' => $videoactivity->id]),
            player::counts($answers)[1]
        );

        $now = time();
        $attempt->status = 1;
        $attempt->correctcount = $correctcount;
        $attempt->totalcount = $totalcount;
        $attempt->timemodified = $now;
        $attempt->timeended = $now;
        $DB->update_record('aivideoactivity_attempts', $attempt);

        // Grade first: completion may need the passing grade, which it reads from the gradebook.
        aivideoactivity_update_grades($videoactivity, $USER->id);
        $completion = new \completion_info($course);
        if ($completion->is_enabled($cm)) {
            $completion->update_state($cm, COMPLETION_UNKNOWN, $USER->id);
        }
        if (!aivideoactivity_can_attempt($videoactivity, $USER->id)) {
            $user = $DB->get_record('user', ['id' => $USER->id]);
            aivideoactivity_send_attempts_notification($videoactivity, $course, $cm, $user);
        }
        return ['ok' => true, 'correctcount' => $correctcount, 'totalcount' => $totalcount];
    }

    /**
     * Action getquestions: the questions for the player, without answers.
     *
     * People who can edit the activity also get the full questions, for the editor and the preview.
     *
     * @param array $p parameters (attemptid)
     * @param \stdClass|null $cm course module
     * @param \stdClass|null $videoactivity activity record
     * @param \context $context context
     * @return array
     */
    public static function getquestions(array $p, ?\stdClass $cm, ?\stdClass $videoactivity, \context $context): array {
        global $DB;
        $attemptid = (int)$p['attemptid'];
        $editor = has_capability('mod/aivideoactivity:create', $context);
        if ($attemptid || !$editor) {
            // Learners only get questions for an attempt of their own; attempt 0 is a teacher preview.
            self::attempt_or_preview($attemptid, $videoactivity, $context, false);
        }
        $records = $DB->get_records('aivideoactivity_questions', ['aivideoactivityid' => $videoactivity->id], 'questionnumber ASC');
        $player = [];
        $full = [];
        foreach ($records as $record) {
            $q = player::full_question($record);
            $player[] = player::learner_view($q, $attemptid);
            if ($editor) {
                $full[] = $q;
            }
        }
        $result = ['ok' => true, 'player' => $player];
        if ($editor) {
            $result['questions'] = $full;
        }
        return $result;
    }

    /**
     * Fill in a card select clip that is missing, from the stored text.
     *
     * @param array $fb feedback
     * @param array $q full question
     * @param \stdClass $record question row
     * @param \stdClass $videoactivity activity
     * @param \context $context context
     * @return array
     */
    protected static function add_card_audio(
        array $fb,
        array $q,
        \stdClass $record,
        \stdClass $videoactivity,
        \context $context
    ): array {
        if (!empty($fb['audiomissing']) && isset($fb['original']) && !empty($videoactivity->voiceoverenabled)) {
            $fb['audio'] = self::card_clip($q, (int)$fb['original'], $record, $videoactivity, $context);
        }
        unset($fb['audiomissing']);
        return $fb;
    }

    /**
     * Make (or reuse) the clip for one card and keep it with the question.
     *
     * @param array $q full question
     * @param int $card original card index
     * @param \stdClass $record question row
     * @param \stdClass $videoactivity activity
     * @param \context $context context
     * @return string base64 clip, or '' when none could be made
     */
    protected static function card_clip(
        array $q,
        int $card,
        \stdClass $record,
        \stdClass $videoactivity,
        \context $context
    ): string {
        global $DB;
        $cards = array_values($q['cards'] ?? []);
        if (($q['type'] ?? '') !== 'cardselect' || !isset($cards[$card])) {
            throw new \invalid_parameter_exception('card');
        }
        $audio = is_array($q['audioData'] ?? null) ? array_values($q['audioData']) : [];
        if (count($audio) === count($cards) && !empty($audio[$card])) {
            return (string)$audio[$card];
        }
        $reply = self::tts(
            player::card_voice_text($q, $card),
            (string)($videoactivity->voicelanguage ?: 'en-AU'),
            (string)($videoactivity->voicestyle ?: 'Aoede'),
            $context
        );
        if (empty($reply['ok']) || empty($reply['audioData'])) {
            return '';
        }
        // Keep it, so the card is only ever narrated once.
        if (count($audio) !== count($cards)) {
            $audio = array_fill(0, count($cards), '');
        }
        $audio[$card] = (string)$reply['audioData'];
        $DB->set_field('aivideoactivity_questions', 'audiodata', json_encode($audio), ['id' => $record->id]);
        return (string)$reply['audioData'];
    }

    /**
     * Narrate one text with the activity's voice (site's own voice, or LMS Labs).
     *
     * @param string $text text
     * @param string $voicelanguage language
     * @param string $voiceid voice
     * @param \context $context context
     * @return array reply with ok and audioData
     */
    protected static function tts(string $text, string $voicelanguage, string $voiceid, \context $context): array {
        [$apibase, $siteid, $apikey] = self::credentials();
        if (\mod_aivideoactivity\byok::uses('voice')) {
            return \mod_aivideoactivity\byok::tts_single(['siteId' => $siteid, 'apiKey' => $apikey,
                'text' => $text, 'voiceLanguage' => $voicelanguage, 'voiceId' => $voiceid]);
        }
        $curl = new \curl();
        $raw = $curl->post($apibase . '/api/videoactivity-tts-single', json_encode([
            'siteId' => $siteid,
            'apiKey' => $apikey,
            'text' => $text,
            'voiceLanguage' => $voicelanguage,
            'voiceId' => $voiceid,
        ]), [
            'CURLOPT_TIMEOUT' => 30,
            'CURLOPT_HTTPHEADER' => ['Content-Type: application/json'],
        ]);
        $code = (int)($curl->get_info()['http_code'] ?? 0);
        $result = json_decode((string)$raw, true);
        if ($curl->error || $code !== 200 || !is_array($result)) {
            return ['ok' => false];
        }
        self::report_usage($context, $result, 'Voice clip');
        return $result;
    }

    /**
     * The learner's in-progress attempt, or null for a teacher's preview.
     *
     * @param int $attemptid attempt id, 0 for a preview
     * @param \stdClass $videoactivity activity
     * @param \context $context context
     * @param bool $allowpreview whether attemptid 0 (preview) is allowed
     * @return \stdClass|null
     */
    protected static function attempt_or_preview(
        int $attemptid,
        \stdClass $videoactivity,
        \context $context,
        bool $allowpreview = true
    ): ?\stdClass {
        global $DB, $USER;
        if (!$attemptid) {
            if (!$allowpreview) {
                throw new \moodle_exception('invalidattempt', 'mod_aivideoactivity');
            }
            require_capability('mod/aivideoactivity:create', $context);
            return null;
        }
        $attempt = $DB->get_record('aivideoactivity_attempts', ['id' => $attemptid], '*', MUST_EXIST);
        if ((int)$attempt->aivideoactivityid !== (int)$videoactivity->id || (int)$attempt->userid !== (int)$USER->id) {
            throw new \moodle_exception('invalidattempt', 'mod_aivideoactivity');
        }
        if ((int)$attempt->status !== 0) {
            throw new \moodle_exception('attemptfinished', 'mod_aivideoactivity');
        }
        return $attempt;
    }

    /**
     * A question of this activity.
     *
     * @param int $questionid question id
     * @param \stdClass $videoactivity activity
     * @return \stdClass
     */
    protected static function question_record(int $questionid, \stdClass $videoactivity): \stdClass {
        global $DB;
        return $DB->get_record(
            'aivideoactivity_questions',
            ['id' => $questionid, 'aivideoactivityid' => $videoactivity->id],
            '*',
            MUST_EXIST
        );
    }

    /**
     * Steps a teacher's preview reports for itself (nothing is recorded for a preview).
     *
     * @param array $response response with 'steps'
     * @return array
     */
    protected static function preview_steps(array $response): array {
        $steps = [];
        foreach ((array)($response['steps'] ?? []) as $i => $s) {
            $steps[(int)$i] = ['first' => !empty($s['first']), 'solved' => !empty($s['solved'])];
        }
        return $steps;
    }

    /**
     * Action regenerateaudio.
     *
     * @param array $p parameters
     * @param \stdClass|null $cm course module
     * @param \stdClass|null $videoactivity activity record
     * @param \context $context context
     * @return array
     */
    public static function regenerateaudio(array $p, ?\stdClass $cm, ?\stdClass $videoactivity, \context $context): array {
        [$apibase, $siteid, $apikey] = self::credentials();
        // Regenerate voiceover audio for existing questions.
        // JSON blob, immediately json_decode()d and validated.
        $questionsjson = $p['questions'];
        $voicelanguage = $p['voicelanguage'];
        $voiceid = $p['voiceid'];

        $questionsdata = json_decode($questionsjson, true);
        if (!is_array($questionsdata) || empty($questionsdata)) {
            return (['ok' => false, 'error' => get_string('error_questionsdata', 'mod_aivideoactivity')]);
        }

        // Bring your own AI: narration on the site's own voice.
        if (\mod_aivideoactivity\byok::uses('voice')) {
            return (\mod_aivideoactivity\byok::audio(['siteId' => $siteid, 'apiKey' => $apikey,
                'questions' => $questionsdata, 'voiceLanguage' => $voicelanguage, 'voiceId' => $voiceid]));
        }

        $url = $apibase . '/api/videoactivity-regenerate-audio';
        $payload = json_encode([
            'siteId' => $siteid,
            'apiKey' => $apikey,
            'questions' => $questionsdata,
            'voiceLanguage' => $voicelanguage,
            'voiceId' => $voiceid,
        ]);

        // BUG-REGEN-AUDIO-CURL: Replace raw curl_init() with Moodle \curl class so that the
        // site's proxy, SSL CA bundle, and redirect configuration are honoured. Also add a
        // 3-attempt retry loop for transient HTTP 429/503 or ok:false busy responses.
        $raresult   = null;
        $rahttpcode = 0;
        $raerror    = '';
        for ($raattempt = 1; $raattempt <= 3; $raattempt++) {
            $rach = new \curl();
            $rach->setopt([
                'CURLOPT_TIMEOUT'    => 110,
                'CURLOPT_HTTPHEADER' => ['Content-Type: application/json'],
            ]);
            $raraw      = $rach->post($url, $payload);
            $raerror    = $rach->error;
            $rainfo     = $rach->get_info();
            $rahttpcode = (int)$rainfo['http_code'];

            if ($raerror) {
                break; // Connection-level error — no benefit retrying.
            }

            $raresult    = json_decode($raraw, true);
            if ($rahttpcode === 200) {
                self::report_usage($context, $raresult, 'Voiceover regenerated');
            }
            $ratransient = ($rahttpcode === 429 || $rahttpcode === 503 ||
                ($rahttpcode === 200 && $raresult !== null &&
                 isset($raresult['ok']) && $raresult['ok'] === false &&
                 isset($raresult['error']) && stripos($raresult['error'], 'busy') !== false));

            if (!$ratransient || $raattempt >= 3) {
                break;
            }
            sleep(5);
        }

        if ($raerror) {
            return (['ok' => false, 'error' => get_string('error_connection', 'mod_aivideoactivity', $raerror)]);
        }

        if ($rahttpcode === 200) {
            if ($raresult === null) {
                return (['ok' => false, 'error' => get_string('error_apiresponse', 'mod_aivideoactivity')]);
            } else {
                return ($raresult);
            }
        } else {
            $raerrmsg = $raresult['error'] ?? get_string('error_apihttp', 'mod_aivideoactivity', $rahttpcode);
            return (['ok' => false, 'error' => $raerrmsg]);
        }
    }

    /**
     * Action regenerateinstructions.
     *
     * @param array $p parameters
     * @param \stdClass|null $cm course module
     * @param \stdClass|null $videoactivity activity record
     * @param \context $context context
     * @return array
     */
    public static function regenerateinstructions(array $p, ?\stdClass $cm, ?\stdClass $videoactivity, \context $context): array {
        [$apibase, $siteid, $apikey] = self::credentials();
        // JSON blob, immediately json_decode()d and validated.
        $questionsjson = $p['questions'];
        // Free-form rich text/HTML, escaped or format_text()d on output.
        $extrainstructions = $p['extrainstructions'];
        $voicelanguage = $p['voicelanguage'];
        $voiceoverenabled = $p['voiceoverenabled'];
        $voicegender = $p['voicegender'];
        $voiceid = $p['voiceid'];

        $questionsdata = json_decode($questionsjson, true);
        if (!is_array($questionsdata) || empty($questionsdata)) {
            return (['ok' => false, 'error' => get_string('error_questionsdata', 'mod_aivideoactivity')]);
        }

        // FIX-VA-REGEN-GROUNDING (v1.0.99): Forward the persisted video transcript so the SaaS
        // regenerator has the same source-of-truth as the original generate call. Without this,
        // the AI only saw the OLD questions (no transcript) and drifted into generic content
        // that no longer reflected what the video actually says. Trim defensively to the same
        // 200k-char ceiling the generate path uses so payloads stay under the curl limit.
        $vatranscript = isset($videoactivity->transcripttext) ? (string)$videoactivity->transcripttext : '';
        if (strlen($vatranscript) > 200000) {
            $vatranscript = substr($vatranscript, 0, 200000);
        }

        $url = $apibase . '/api/videoactivity-regenerate-instructions';
        $ribody = [
            'siteId' => $siteid,
            'apiKey' => $apikey,
            'activityId' => (string)$cm->instance,
            'questions' => $questionsdata,
            'extraInstructions' => $extrainstructions,
            'voiceLanguage' => $voicelanguage,
            'voiceoverEnabled' => (bool)$voiceoverenabled,
            'voiceGender' => $voicegender,
            'voiceId' => $voiceid,
            'transcript' => $vatranscript,
        ];
        // Bring your own AI: the rewrite runs on the site's own AI.
        if (\mod_aivideoactivity\byok::uses('text')) {
            return (\mod_aivideoactivity\byok::regenerate('instructions', $ribody, $context));
        }
        // Rewritten by LMS Labs, narrated on the site's own voice.
        $riownvoice = $voiceoverenabled && \mod_aivideoactivity\byok::uses('voice');
        if ($riownvoice) {
            $ribody['voiceoverEnabled'] = false;
        }
        $payload = json_encode($ribody);

        // BUG-REGEN-TIMEOUT (v1.0.82): Same fix as regeneratewithsettings above.
        // PHP retry loop (3×150s) ran far longer than the 90s JS AJAX timeout, causing JS to
        // always fire .fail() before PHP returned. Server max_execution_time (30-60s) also killed
        // PHP mid-curl producing no JSON output. Fix: single attempt, 75s curl timeout, connect
        // timeout 10s, set_time_limit(120) so the server does not kill PHP before curl returns.
        // BUG-CURL-RESETOPT (v1.0.83): Same fix as regeneratewithsettings above — pass curl
        // options as 3rd argument to post() so they survive the internal resetopt() call.
        // FIX-VA-REGEN-BATCH (v1.0.89): JS now sends all questions in a single batch call with a
        // 180s AJAX timeout. Raised curl timeout to 160s (below JS) and set_time_limit to 200s
        // (above curl) so PHP does not get killed before the batch response arrives.
        set_time_limit(200);
        $rich  = new \curl();
        $riraw = $rich->post($url, $payload, [
            'CURLOPT_TIMEOUT'        => 160,
            'CURLOPT_CONNECTTIMEOUT' => 10,
            'CURLOPT_HTTPHEADER'     => ['Content-Type: application/json'],
        ]);
        $rierror    = $rich->error;
        $riinfo     = $rich->get_info();
        $rihttpcode = (int)$riinfo['http_code'];
        $riresult   = json_decode($riraw, true);
        if ($rihttpcode === 200) {
            self::report_usage($context, $riresult, 'Questions regenerated');
        }

        if ($rierror) {
            return (['ok' => false, 'error' => get_string('error_connection', 'mod_aivideoactivity', $rierror)]);
        }

        if ($rihttpcode === 200) {
            if ($riresult === null) {
                return (['ok' => false, 'error' => get_string('error_apiresponse', 'mod_aivideoactivity')]);
            } else if ($riownvoice && is_array($riresult)) {
                return (\mod_aivideoactivity\byok::narrate_result($riresult, $voicelanguage, $voiceid));
            } else {
                return ($riresult);
            }
        } else {
            $rierrmsg = $riresult['error'] ?? get_string('error_apihttp', 'mod_aivideoactivity', $rihttpcode);
            return (['ok' => false, 'error' => $rierrmsg]);
        }
    }

    /**
     * Action savevoicesettings.
     *
     * @param array $p parameters
     * @param \stdClass|null $cm course module
     * @param \stdClass|null $videoactivity activity record
     * @param \context $context context
     * @return array
     */
    public static function savevoicesettings(array $p, ?\stdClass $cm, ?\stdClass $videoactivity, \context $context): array {
        global $DB;
        $voiceoverenabled = $p['voiceoverenabled'];
        $voicelanguage = $p['voicelanguage'];
        $voicegender = $p['voicegender'];
        $voicestyle = $p['voicestyle'];

        $DB->set_field('aivideoactivity', 'voiceoverenabled', $voiceoverenabled ? 1 : 0, ['id' => $cm->instance]);
        $DB->set_field('aivideoactivity', 'voicelanguage', $voicelanguage, ['id' => $cm->instance]);
        $DB->set_field('aivideoactivity', 'voicegender', $voicegender, ['id' => $cm->instance]);
        $DB->set_field('aivideoactivity', 'voicestyle', $voicestyle, ['id' => $cm->instance]);
        $DB->set_field('aivideoactivity', 'timemodified', time(), ['id' => $cm->instance]);

        // If voiceover was disabled, strip audio data from all questions.
        if (!$voiceoverenabled) {
            $questions = $DB->get_records('aivideoactivity_questions', ['aivideoactivityid' => $cm->instance]);
            foreach ($questions as $q) {
                if (!empty($q->audiodata)) {
                    $DB->set_field('aivideoactivity_questions', 'audiodata', null, ['id' => $q->id]);
                }
            }
        }

        return (['ok' => true, 'message' => get_string('voicesettings_saved', 'mod_aivideoactivity')]);
    }

    /**
     * Action bulkregencount.
     *
     * @param array $p parameters
     * @param \stdClass|null $cm course module
     * @param \stdClass|null $videoactivity activity record
     * @param \context $context context
     * @return array
     */
    public static function bulkregencount(array $p, ?\stdClass $cm, ?\stdClass $videoactivity, \context $context): array {
        global $DB;
        // FEAT-VA-BULK-CARDSELECT-AUDIO-UPGRADE (v1.0.114): Site-admin only.
        // Counts every cardselect question across the whole site whose
        // audiodata column is missing, empty, or holds fewer than 2 base64
        // clips (legacy single-clip pre-v1.0.110 format). Used by the bulk
        // upgrade page to size its progress bar before processing.
        if (!is_siteadmin()) {
            return (['ok' => false, 'error' => get_string('bulkregen_admin_only', 'mod_aivideoactivity')]);
        }
        $bctotal = 0;
        $bclegacy = 0;
        $bcrecords = $DB->get_recordset_select(
            'aivideoactivity_questions',
            "questiontype = :qtype",
            ['qtype' => 'cardselect'],
            'id',
            'id, audiodata'
        );
        foreach ($bcrecords as $bcr) {
            $bctotal++;
            $bcaudio = !empty($bcr->audiodata) ? json_decode($bcr->audiodata, true) : null;
            if (!is_array($bcaudio) || count($bcaudio) < 2) {
                $bclegacy++;
            }
        }
        $bcrecords->close();
        return ([
            'ok' => true,
            'total_cardselect' => $bctotal,
            'legacy_cardselect' => $bclegacy,
        ]);
    }

    /**
     * Action bulkregenstep.
     *
     * @param array $p parameters
     * @param \stdClass|null $cm course module
     * @param \stdClass|null $videoactivity activity record
     * @param \context $context context
     * @return array
     */
    public static function bulkregenstep(array $p, ?\stdClass $cm, ?\stdClass $videoactivity, \context $context): array {
        global $DB;
        [$apibase, $siteid, $apikey] = self::credentials();
        // FEAT-VA-BULK-CARDSELECT-AUDIO-UPGRADE (v1.0.114): Site-admin only.
        // Processes ONE legacy cardselect question per HTTP call so the bulk
        // upgrade page never times out, even on large sites. The browser
        // page polls this endpoint in a loop (passing the last-processed
        // record id back in `lastid`) until `done` is true.
        // Pulls the next legacy cardselect question (audiodata length < 2),
        // calls /api/videoactivity-regenerate-audio (which already auto-
        // upgrades legacy single-clip questions to 4 per-card clips via
        // v1.0.112 logic), and persists the returned audiodata + per-card
        // explanations back to the DB. Returns next id, processed/total
        // counts, and a one-line status message for the progress UI.
        if (!is_siteadmin()) {
            return (['ok' => false, 'error' => get_string('bulkregen_admin_only', 'mod_aivideoactivity')]);
        }
        $bslastid = $p['lastid'];

        // Find the next legacy cardselect question with id > lastid.
        $bstarget = null;
        $bsrecords = $DB->get_recordset_select(
            'aivideoactivity_questions',
            "questiontype = :qtype AND id > :lastid",
            ['qtype' => 'cardselect', 'lastid' => $bslastid],
            'id ASC',
            'id, aivideoactivityid, questionnumber, questiondata, audiodata'
        );
        foreach ($bsrecords as $bsr) {
            $bsaudio = !empty($bsr->audiodata) ? json_decode($bsr->audiodata, true) : null;
            if (!is_array($bsaudio) || count($bsaudio) < 2) {
                $bstarget = $bsr;
                break;
            }
        }
        $bsrecords->close();

        if (!$bstarget) {
            return ([
                'ok' => true,
                'done' => true,
                'message' => get_string('bulkregen_done', 'mod_aivideoactivity'),
            ]);
        }

        // Decode questiondata (full question JSON), attach the legacy audiodata
        // so the regen route can detect single-clip cardselect and auto-upgrade.
        $bsqdata = json_decode($bstarget->questiondata, true);
        if (!is_array($bsqdata)) {
            // Corrupt row — skip it but keep walking.
            return ([
                'ok' => true,
                'done' => false,
                'lastid' => (int)$bstarget->id,
                'skipped' => true,
                'message' => get_string('bulkregen_skipped', 'mod_aivideoactivity', (int)$bstarget->id),
            ]);
        }
        $bsexistingaudio = !empty($bstarget->audiodata) ? json_decode($bstarget->audiodata, true) : [];
        if (is_array($bsexistingaudio)) {
            $bsqdata['audioData'] = $bsexistingaudio;
        }

        // Read voice config from the parent activity so the regenerated clips
        // match the activity's existing voice settings.
        $bsva = $DB->get_record('aivideoactivity', ['id' => $bstarget->aivideoactivityid], 'id, voicelanguage, voicestyle');
        $bsvoicelang = ($bsva && !empty($bsva->voicelanguage)) ? $bsva->voicelanguage : 'en-AU';
        $bsvoiceid = ($bsva && !empty($bsva->voicestyle)) ? $bsva->voicestyle : 'Aoede';

        // Call the SaaS regenerate-audio route with this single question.
        $bsurl = $apibase . '/api/videoactivity-regenerate-audio';
        $bspayload = json_encode([
            'siteId' => $siteid,
            'apiKey' => $apikey,
            'questions' => [$bsqdata],
            'voiceLanguage' => $bsvoicelang,
            'voiceId' => $bsvoiceid,
        ]);

        set_time_limit(180);
        if (\mod_aivideoactivity\byok::uses('voice')) {
            // Bring your own AI: the clips come from the site's own voice.
            $bsraw = json_encode(\mod_aivideoactivity\byok::audio(['siteId' => $siteid, 'apiKey' => $apikey,
                'questions' => [$bsqdata], 'voiceLanguage' => $bsvoicelang, 'voiceId' => $bsvoiceid]));
            $bserr = '';
            $bshttpcode = 200;
            $bsownvoice = true;
        } else {
            $bsch = new \curl();
            $bsraw = $bsch->post($bsurl, $bspayload, [
                'CURLOPT_TIMEOUT' => 110,
                'CURLOPT_CONNECTTIMEOUT' => 10,
                'CURLOPT_HTTPHEADER' => ['Content-Type: application/json'],
            ]);
            $bserr = $bsch->error;
            $bsinfo = $bsch->get_info();
            $bshttpcode = (int)$bsinfo['http_code'];
            $bsownvoice = false;
        }

        if ($bserr || $bshttpcode !== 200) {
            return ([
                'ok' => false,
                'done' => false,
                'lastid' => (int)$bstarget->id,
                'error' => $bserr ? get_string('error_connection', 'mod_aivideoactivity', $bserr)
                    : get_string('error_apihttp', 'mod_aivideoactivity', $bshttpcode),
            ]);
        }

        $bsresp = json_decode($bsraw, true);
        if ($bshttpcode === 200 && !$bsownvoice) {
            self::report_usage($context, $bsresp, 'Voiceover regenerated');
        }
        if (!is_array($bsresp) || empty($bsresp['ok']) || empty($bsresp['questions']) || empty($bsresp['questions'][0])) {
            return ([
                'ok' => false,
                'done' => false,
                'lastid' => (int)$bstarget->id,
                'error' => $bsresp['error'] ?? get_string('error_apiresponse', 'mod_aivideoactivity'),
            ]);
        }

        $bsnewq = $bsresp['questions'][0];
        $bsnewaudio = isset($bsnewq['audioData']) ? $bsnewq['audioData'] : null;

        // Sanity check: only persist if the API actually returned >= 2 clips,
        // otherwise we'd be no-op-overwriting and counting it as upgraded.
        if (!is_array($bsnewaudio) || count($bsnewaudio) < 2) {
            return ([
                'ok' => false,
                'done' => false,
                'lastid' => (int)$bstarget->id,
                'error' => get_string('bulkregen_fewclips', 'mod_aivideoactivity'),
            ]);
        }

        // Persist: refresh both columns. questiondata gets the full updated
        // question (which now includes explanations[4] from the regen route);
        // audiodata gets the new 4-clip array as a JSON string for the
        // dedicated column the get-questions reader uses.
        $bsupdate = new \stdClass();
        $bsupdate->id = $bstarget->id;
        $bsupdate->questiondata = json_encode($bsnewq);
        $bsupdate->audiodata = json_encode($bsnewaudio);
        $DB->update_record('aivideoactivity_questions', $bsupdate);

        return ([
            'ok' => true,
            'done' => false,
            'lastid' => (int)$bstarget->id,
            'aivideoactivityid' => (int)$bstarget->aivideoactivityid,
            'questionnumber' => (int)$bstarget->questionnumber,
            'clips' => count($bsnewaudio),
            'message' => get_string(
                'bulkregen_upgraded',
                'mod_aivideoactivity',
                ['id' => (int)$bstarget->id, 'clips' => count($bsnewaudio)]
            ),
        ]);
    }
}
