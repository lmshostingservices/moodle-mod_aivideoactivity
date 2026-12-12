# AI Video Activity

## Summary

AI Video Activity turns a YouTube video or an audio recording into a self-marking quiz. AI writes the questions from the transcript, and learners get instant feedback on every answer.

## Description

Add an **AI Video Activity** to a course, paste a YouTube link (or upload an audio file such as a podcast, a speaking piece or an evacuation siren) and generate the quiz. The questions come from the media's transcript, so they test what the video actually says.

For teachers:

- Generate a set of questions from the transcript, then review and edit every question, answer and explanation before learners see it. Remove questions, add extra AI instructions and regenerate (the first three regenerations are free).
- Question formats: multiple choice, true/false swipe cards, matching, ordering, sorting into columns or categories, fill in the blanks and flashcards.
- Choose when the quiz unlocks: straight away, after a minimum number of seconds, or only after the whole video or recording has been played.
- Optional spoken explanations after each answer, in the language and voice you choose.
- Optional timestamp links on each question that jump the video to where the topic is covered.
- Scoring: "retry until correct" or "first attempt only", a passing grade, a maximum number of attempts, and extra attempts for individual learners.
- Gradebook grade, and completion when the learner reaches the passing grade or gets every answer right.
- Attempts report for every learner, and an email when a learner runs out of attempts (to the teacher, plus any addresses you add).

For learners: watch or listen, answer one question at a time, see straight away whether the answer was right and why, and try again.

Backup and restore and Moodle's privacy tools (export and delete of learners' attempts) are supported.

## Requirements

- Moodle 4.4 to 5.3.
- An LMS Labs account (Site ID and API key from [lms-labs.com](https://lms-labs.com)). Writing questions and spoken explanations uses LMS Labs credits.
- Or, with an LMS Labs Bring your own AI licence and AI Grader Central Config (`local_aiconfig` 1.1.0 or later), question writing, narration or both run on the AI provider set up in Moodle's AI settings, with no credits used. Cron must run for this.

## Installation

1. Site administration > Plugins > Install plugins, and upload the ZIP. Or copy the folder to `mod/aivideoactivity`.
2. Finish the upgrade.
3. Enter the Site ID and API key once in AI Grader Central Config (Site administration > Plugins > Local plugins), or, if that is not installed, in Site administration > Plugins > Activity modules > AI Video Activity.
4. In a course, add an AI Video Activity, paste the YouTube link or upload the audio, and press **Generate Quiz**.

## Privacy

The plugin stores each learner's attempts (answers, score, start and end times) and any extra attempts a teacher grants. Both can be exported and deleted with Moodle's privacy tools. To write questions, the video transcript (never learner data) is sent to the LMS Labs AI service at lms-labs.com, with the site's Site ID, or to the site's own AI provider when Bring your own AI is on.

## Documentation and support

- Documentation: https://lms-labs.com/docs/ai-video-activity
- Issues: https://github.com/lmshostingservices/moodle-mod_aivideoactivity/issues
- Email: support@lmshostingservices.com

## Licence

GNU GPL v3 or later. See LICENSE.

LMS Labs is the plugin division of LMS Hosting Services. Moodle™ is a registered trademark of Moodle Pty Ltd. YouTube is a trademark of Google LLC.
