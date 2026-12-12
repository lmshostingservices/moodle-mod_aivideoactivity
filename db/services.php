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
 * Web services of AI Video Activity. The activity's pages call them through core/ajax.
 *
 * @package    mod_aivideoactivity
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'mod_aivideoactivity_get_credits' => [
        'classname' => \mod_aivideoactivity\external\get_credits::class,
        'description' => 'Get the LMS Labs credit balance shown to teachers.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/aivideoactivity:create',
    ],
    'mod_aivideoactivity_generate_questions' => [
        'classname' => \mod_aivideoactivity\external\generate_questions::class,
        'description' => 'Start writing questions from the transcript.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/aivideoactivity:create',
    ],
    'mod_aivideoactivity_get_job_status' => [
        'classname' => \mod_aivideoactivity\external\get_job_status::class,
        'description' => 'Check a question-writing job.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/aivideoactivity:create',
    ],
    'mod_aivideoactivity_save_questions' => [
        'classname' => \mod_aivideoactivity\external\save_questions::class,
        'description' => 'Save the activity\'s questions.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/aivideoactivity:create',
    ],
    'mod_aivideoactivity_regenerate_audio' => [
        'classname' => \mod_aivideoactivity\external\regenerate_audio::class,
        'description' => 'Narrate the questions again.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/aivideoactivity:create',
    ],
    'mod_aivideoactivity_regenerate_questions' => [
        'classname' => \mod_aivideoactivity\external\regenerate_questions::class,
        'description' => 'Rewrite questions with extra instructions.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/aivideoactivity:create',
    ],
    'mod_aivideoactivity_save_voice_settings' => [
        'classname' => \mod_aivideoactivity\external\save_voice_settings::class,
        'description' => 'Save the activity\'s voice settings.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/aivideoactivity:create',
    ],
    'mod_aivideoactivity_start_attempt' => [
        'classname' => \mod_aivideoactivity\external\start_attempt::class,
        'description' => 'Start or resume an attempt.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/aivideoactivity:view',
    ],
    'mod_aivideoactivity_get_questions' => [
        'classname' => \mod_aivideoactivity\external\get_questions::class,
        'description' => 'Get the questions for the player, without answers.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/aivideoactivity:view',
    ],
    'mod_aivideoactivity_submit_answer' => [
        'classname' => \mod_aivideoactivity\external\submit_answer::class,
        'description' => 'Check and record an answer.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/aivideoactivity:view',
    ],
    'mod_aivideoactivity_check_step' => [
        'classname' => \mod_aivideoactivity\external\check_step::class,
        'description' => 'Check one item of a true/false or sorting question.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/aivideoactivity:view',
    ],
    'mod_aivideoactivity_finish_attempt' => [
        'classname' => \mod_aivideoactivity\external\finish_attempt::class,
        'description' => 'Finish an attempt and grade it.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/aivideoactivity:view',
    ],
    'mod_aivideoactivity_bulk_audio_count' => [
        'classname' => \mod_aivideoactivity\external\bulk_audio_count::class,
        'description' => 'Count card select questions that still have one narration clip (site administrators).',
        'type' => 'read',
        'ajax' => true,
    ],
    'mod_aivideoactivity_bulk_audio_step' => [
        'classname' => \mod_aivideoactivity\external\bulk_audio_step::class,
        'description' => 'Narrate the next card select question card by card (site administrators).',
        'type' => 'write',
        'ajax' => true,
    ],
];
