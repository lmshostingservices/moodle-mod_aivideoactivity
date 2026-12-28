# Changelog

## 1.0.149 - 2026-12-28

Tidy-up suggested in the Moodle Marketplace review. Requires Moodle 4.4 or later (tested on 4.4 to 5.3).

- The page layouts of the player and the editor (every question type, the feedback, the results screen and the question editor) now come from Moodle templates instead of being built inside the JavaScript. Themes can override them, and they look and work as before.
- Fill in the Blank passages are always shown as plain text.
- Card Select fields in the question editor are now linked to their labels for screen readers.
- Nothing to do after upgrading.

## 1.0.148 - 2026-12-21

Changes for the Moodle Plugins directory review (MMRT-368). Requires Moodle 4.4 or later (tested on 4.4 to 5.3).

- Every text in the activity editor and player is now translatable. About 250 texts that were written in English inside the JavaScript (buttons, labels, placeholders, messages, results screen) now come from the language file and are loaded with core/str. The 320 industry and sector names in the scenario options are translatable too (the English name is still what is sent to the AI).
- The notices on the plugin settings page and the job progress messages now use language strings.
- Text placed in the editor's fields is now escaped for HTML attributes as well as text.
- Nothing to do after upgrading.

## 1.0.147 - 2026-12-12

Changes for the Moodle Plugins directory review. Requires Moodle 4.4 or later (tested on 4.4 to 5.3).

- Security: every answer is now checked on the server. Learners' browsers no longer receive the correct answers, explanations or answer narration until an answer is submitted, and the score and gradebook use only the server's result. In "Try again" mode a wrong answer no longer reveals the correct option. Flashcard decks count as correct once finished. Questions left unanswered now count as wrong when an attempt is finished.
- Security: learners can no longer send their own text to the voice service. A missing Card Select clip is now made on the server from the stored question, once, and kept.
- The old ajax.php endpoint and the diagnostics page are gone. The activity now uses Moodle web services (db/services.php) called through core/ajax.
- The teacher and learner pages and the bulk Card Select audio page now use Mustache templates and translatable strings.
- The attempts report and the extra attempts page now respect separate groups: a teacher without access to all groups sees and changes only learners in their own groups.
- Removed the "buy credits" link to lms-labs.com from the activity page.
- Moodle's styles.css is no longer loaded twice; source file headers completed.
- Nothing to do after upgrading.

## 1.0.146 (2026-12-09)

- Privacy: the plugin now reports the data it keeps to Moodle's privacy tools. Learners' attempts and extra attempts can be exported and deleted on request, and the privacy page lists the AI services that receive video transcripts (LMS Labs, or the site's own AI provider). No learner data is sent to either. Nothing to do after upgrading.
- README rewritten to describe the activity (it held only release notes).

## 1.0.145 (2026-12-07)

- Store release of the 1.0.144 fixes. 1.0.144 was tagged on GitHub but never reached the lms-labs.com store, so it is released again under a new number. Also tidies the code so it passes Moodle's own plugin checks (code style, documentation and build files only; no change to how it works). Nothing to do after upgrading.

## 1.0.144 (2026-12-07)

- Fixed: the diagnostics page gave a fatal error on Moodle 5.2 and 5.3 when opened without an id, because Moodle removed the old print_error() function. It now shows Moodle's normal "missing parameter" message.
- Supported Moodle versions now include 5.3. Nothing for site administrators to do.

## 1.0.143 (2026-11-26)

- Added: Bring your own AI. With a Bring your own AI licence in AI Grader Central Config (1.1.0 or later), an administrator can run question writing, narration or both on the site's own AI provider (set up in Moodle's AI settings) instead of LMS Labs credits. The plugin runs the same question-writing steps as the LMS Labs service (the same prompts, format mix, answer shuffling, timestamp matching and narration), so questions come out the same way. Work on the site's own AI goes straight from the site to the provider and uses no LMS Labs credits. Anything left on credits still goes to LMS Labs.
- The teacher page shows a "Your own AI" badge naming what runs on the site's own AI. The cost line drops the parts that use no credits, regenerations on the site's own AI are unlimited, and the credit balance is hidden when no LMS Labs credentials are set.
- Question generation on the site's own AI runs as a background task, so the site's scheduled tasks (cron) must be running.

## 1.0.142 (2026-11-24)

- Fixed: "All answers must be correct" never completed the activity on Moodle 4.x and 5.x, so learners stayed stuck after a perfect attempt. The rule is now a proper Moodle completion rule: it completes after a finished attempt with every question right, and it shows on the activity and in completion reports.
- Fixed: the activity settings page failed on Moodle 4.0 to 4.2 (it called a form method that only exists from 4.3).
- Added a test data generator, so the activity can be created by Moodle's automated tests and by demo and course-building tools. Tests cover creating, listing, deleting, backing up and restoring the activity.

## 1.0.141 (2026-11-13)

### Added
- Works with Client Portal 2.0.1 and later: each LMS Labs AI call made in a client's course, or by a client's people, is reported to the portal with the credits it used, so the site owner can see and invoice each client's usage. The service's own figure is used when its reply gives one; otherwise the plugin's published price. Calls that fail and polled jobs are never counted twice. Nothing changes on sites without Client Portal.

## 1.0.140 (2026-11-06)

- Fixed: true or false questions ignored the "Retry until correct" scoring mode. After a wrong answer, students saw the correct answer and a Next button, so they moved on without the point, could not reach 100%, and the next level stayed locked unless they retook the whole section. A wrong answer now shows "Not quite. Try again." with a Try again button, without revealing the answer. The student moves on only after answering correctly. "First attempt only" works as before.

## 1.0.139 (2026-11-05)

- Fixed: audio-mode activities lost their uploaded recording on backup, restore and course import. The backup now includes the `audiofile` and `intro` file areas.
- Fixed: adding a new AI Video Activity failed on PostgreSQL sites with "invalid input syntax for type bigint" because the settings form looked up an empty instance id. The audio file and pass-grade lookups now run only when editing an existing activity.

## 1.0.137 (2026-10-15)

- Restore release evidence with version-aligned archive metadata and an immutable new release identity.
- Preserve all runtime code from the previously distributed 1.0.136 archive.

## Historical archive notes

# Changelog - AI Video Activity Module

All notable changes to this plugin will be documented in this file.

## [1.0.70] - 2026-04-23

### Fixed
- **FIX-VA-AUDIO-NODECOUNT** — Web Audio API oscillator and gainNode pairs were never disconnected from the AudioContext after stopping. Chrome enforces a limit of ~100 AudioNodes and silently drops all subsequent audio once it is reached. This caused voiceover/sound effects to stop playing after question 3 or 4. Fixed by adding `oscillator.onended` disconnect handlers in `playCorrectSound`, `playIncorrectSound`, `playLevelCompleteSound`, and `playTryAgainSound` so each node is cleanly disconnected from the context immediately after playback ends.
- **FIX-VA-EDIT-ICON-PICKER** — Card Select question type in edit mode was missing icon editing: icon SVGs disappeared from the edit form and there was no control to change them. The `buildEditForms()` function for `cardselect` now renders a `<select>` dropdown listing all 15 supported icon names with a live SVG preview. `saveEdits()` reads the chosen value and persists it to the card data so the teacher-selected icon survives Save and re-edit cycles.

### Added
- **Scoring mode setting** — New activity-level option in Grade Settings: "Retry until correct" (default, preserves existing behavior) vs "First attempt only" (score reflects genuine accuracy). In first-attempt mode MCQ, Card Select, Ordering, Matching, and Fill-in-the-Blank questions all move the student forward after a wrong answer without resetting the question for retry. Score is calculated from the answers given on the first attempt only — wrong answers count as 0 points — so teachers get a true assessment result instead of everyone finishing at 100%. DB migration adds `scoringmode INT(1) DEFAULT 0` column. JS config passes `scoringMode` integer from `view.php` to both teacher-preview and student AMD call.

## [1.0.53] - 2026-04-09

### Added
- **Matching question redesign** — Replaced the plain dropdown-per-row layout with a polished two-column click-to-pair card UI. Terms appear in the left column, shuffled definitions in the right column. Selecting a term highlights it (blue); clicking a definition pairs them with a numbered colour-coded badge (each pair gets a unique accent colour from an 8-colour palette). Mis-paired items can be re-selected at any time before submitting. A "Check Matches" button appears only once all pairs are formed. On submit: correct pairs turn green with a tick SVG, incorrect pairs turn red with an X SVG, incorrect pairs clear after 1.8 s for retry. A progress counter ("2 of 4 matched") shows while pairing. The instruction text updates contextually ("Click a term…" → "Now click the matching definition…"). No DB changes.
- **Results screen redesign** — End-of-quiz screen now matches the Knowledge Check polish. `showResults()` dynamically builds a full `va-results-card` with: gradient header badge, animated SVG score ring with percentage counter (eased animation, tier-coloured), performance-tier title + message (Perfect / Well Done / Excellent / Good Progress / Keep Practicing), stats row (Correct / Incorrect / Questions), optional passing-grade pill (green ✓ / red ✗), and context-aware action buttons (Retake Quiz with remaining-attempts label + Back to Course). CSS adds `.va-score-percent.excellent` and `.va-score-percent.needs-work` colour variants. `courseUrl` added to both teacher and student JS configs so the Back to Course button is always correct. No DB changes.

### Fixed
- **FIX-VA-FLASHCARD-DOUBLE** — `advanceCard()` now has a `finished` guard flag that fires `score++` at most once per flashcard question, even if the student clicks "Got it!" or "Still learning" multiple times on the last card before the Next button appears. The options area is cleared immediately when the set completes, so the self-assessment buttons are no longer clickable after submission.
- **FIX-VA-FLASHCARD-WIDTH** — `.va-flashcards-container` now has explicit `display:block; width:100%; min-width:0; box-sizing:border-box` and `.va-flashcard-wrapper` gains `width:100%; min-width:0` to prevent Moodle theme flex contexts from shrinking the flashcard to content width instead of filling the quiz panel.

## [1.0.52] - 2026-04-09

### Added
- **Show video above questions** — New activity setting (`showvideoduringquiz`). When enabled, the YouTube player stays visible above the quiz panel while the student answers questions; only the watch-progress bar and action buttons are hidden. When disabled (default) the video section hides as before.
- **Show chapter timestamp links** — New activity setting (`showchapterstamps`). When enabled, a clickable "Jump to X:XX" button appears above each question. Clicking seeks the video to the AI-identified timestamp nearest to the chapter that question covers and resumes playback. The AI prompt now returns `timestamp_seconds` (int|null) per question.

All notable changes to this plugin will be documented in this file.

## [1.0.44] - 2026-04-02

### Fixed
- **BUG-VA-MCQ-LABEL** — MCQ answer checking now uses letter-label comparison (A/B/C/D) to eliminate type-coercion false-negatives. A `selectedLabel` variable stores the clicked option's letter via `data-label` attribute; `checkAnswer` compares `selectedLabel` against `letters[parseInt(correctAnswer)]` — completely sidestepping any `string === integer` mismatch. Falls back to index comparison when `selectedLabel` is `null`. Correct-answer highlighting also uses `parseInt(correctAnswer)`. `selectedLabel` is reset to `null` at the same points `selectedAnswer` is reset (module init, `startStudentQuiz`, `showQuestion`, cardselect try-again). `version.php` → `2026040200144`.

## [1.0.43] - 2026-04-02

### Fixed
- **BUG-VA-SHUFFLE-EDIT** — When shuffle was enabled, the MCQ edit modal rendered options in shuffled order. Any teacher save went back to the server in shuffled order with the shuffled `correctAnswer` index — so the next student received double-shuffled options with the wrong correct answer highlighted. Fix: before rendering the edit modal loop, de-shuffle `editOptions` and `editExplanations` using the `shuffledToOriginal` mapping already stored at shuffle time (`origIdx = shuffledToOriginal[shuffIdx]`). `editCorrect` uses `originalCorrectIndex` for the correct-radio pre-selection. Saves now go to the server in canonical option order. `version.php` → `2026040200143`.

## [1.0.40] - 2026-03-28

### Fixed
- **MCQ-GRADING**: `correctAnswer`/`correctIndex` returned from the DB as strings were compared with `===` against the integer `selectedIndex` — every MCQ question marked the student's answer Wrong unless they chose option 0. Fix: `parseInt()` applied to both values before comparison.
- **ORDERING-VOICEOVER-WRONG**: The wrong-answer branch in ordering questions called `q.audioData[0].play()` (praise voiceover) on every incorrect attempt. Removed the erroneous playback call.

## [1.0.39] - 2026-03-27

### Fixed
- **BUG-VA-REGEN-TIMEOUT** — `ajaxCall()` had no timeout parameter, so `regenerateinstructions` calls could silently hang indefinitely on slow AI responses. Added optional `timeout` argument to `ajaxCall()`; the regenerateinstructions call passes 180 000 ms (matching the PHP CURL timeout).
- **BUG-VA-REGEN-TYPES** — `handleRegenerate()` mapped `quizData` to a subset object containing only `question`, `options`, `explanations`, and `correctAnswer`, stripping the `type` field. The server then regenerated every question as MCQ regardless of original type. Fixed by passing the full `quizData` objects so the server receives the `type` field and preserves non-MCQ question structures.

## [1.0.38] - 2026-03-27

### Fixed
- **VOICEOVER-NON-MCQ** — Voiceover was silent for all non-MCQ question types (matching, ordering, column sort, category sort). The three audio regeneration routes only processed `q.explanations` (MCQ-only array); non-MCQ types use `q.explanation` (singular). All three routes now detect non-MCQ types and generate `audioData[0]` from `q.explanation`.
- **ORDERING-VOICEOVER-ON-WRONG** — When a student checked an ordering question and got it wrong, no voiceover played. The incorrect path now plays `audioData[0]` after showing the incorrect feedback message.
