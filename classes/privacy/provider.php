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
 * Privacy Subsystem implementation for mod_aivideoactivity.
 *
 * @package    mod_aivideoactivity
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aivideoactivity\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider: learner attempts and extra-attempt overrides, and the AI services that write the questions.
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var string[] Tables keyed by user, with the activity id in aivideoactivityid. */
    private const USERTABLES = ['aivideoactivity_attempts', 'aivideoactivity_overrides'];

    /**
     * Describe the data stored and sent.
     *
     * @param collection $collection The collection to add to.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('aivideoactivity_attempts', [
            'userid' => 'privacy:metadata:attempts:userid',
            'answers' => 'privacy:metadata:attempts:answers',
            'correctcount' => 'privacy:metadata:attempts:correctcount',
            'totalcount' => 'privacy:metadata:attempts:totalcount',
            'status' => 'privacy:metadata:attempts:status',
            'timestarted' => 'privacy:metadata:attempts:timestarted',
            'timeended' => 'privacy:metadata:attempts:timeended',
        ], 'privacy:metadata:attempts');
        $collection->add_database_table('aivideoactivity_overrides', [
            'userid' => 'privacy:metadata:overrides:userid',
            'extraattempts' => 'privacy:metadata:overrides:extraattempts',
        ], 'privacy:metadata:overrides');
        $collection->add_external_location_link('lmslabs', [
            'transcript' => 'privacy:metadata:lmslabs:transcript',
            'siteid' => 'privacy:metadata:lmslabs:siteid',
        ], 'privacy:metadata:lmslabs');
        $collection->add_external_location_link('byok_aiprovider', [
            'transcript' => 'privacy:metadata:byok_aiprovider:transcript',
        ], 'privacy:metadata:byok_aiprovider');
        return $collection;
    }

    /**
     * SQL joining module contexts to the activity.
     *
     * @return string
     */
    private static function ctx_sql(): string {
        return "FROM {context} ctx
                JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
                JOIN {modules} m ON m.id = cm.module AND m.name = :modname";
    }

    /**
     * Contexts holding data for a user.
     *
     * @param int $userid The user ID.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        foreach (self::USERTABLES as $table) {
            $contextlist->add_from_sql("SELECT ctx.id " . self::ctx_sql() . "
                    JOIN {{$table}} t ON t.aivideoactivityid = cm.instance
                   WHERE t.userid = :userid", [
                'contextlevel' => CONTEXT_MODULE,
                'modname' => 'aivideoactivity',
                'userid' => $userid,
            ]);
        }
        return $contextlist;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist The user list.
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }
        foreach (self::USERTABLES as $table) {
            $userlist->add_from_sql('userid', "SELECT t.userid " . self::ctx_sql() . "
                    JOIN {{$table}} t ON t.aivideoactivityid = cm.instance
                   WHERE ctx.id = :ctxid", [
                'contextlevel' => CONTEXT_MODULE,
                'modname' => 'aivideoactivity',
                'ctxid' => $context->id,
            ]);
        }
    }

    /**
     * Export a user's attempts and overrides.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $user = $contextlist->get_user();
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_module || !($id = self::instance_id($context))) {
                continue;
            }
            $attempts = $DB->get_records(
                'aivideoactivity_attempts',
                ['aivideoactivityid' => $id, 'userid' => $user->id],
                'timecreated ASC'
            );
            $override = $DB->get_record('aivideoactivity_overrides', ['aivideoactivityid' => $id, 'userid' => $user->id]);
            if (!$attempts && !$override) {
                continue;
            }
            $data = (object) [
                'attempts' => array_values(array_map(fn($a) => (object) [
                    'status' => get_string(
                        (int) $a->status === 1 ? 'privacy:statusfinished' : 'privacy:statusinprogress',
                        'mod_aivideoactivity'
                    ),
                    'correct' => $a->correctcount,
                    'total' => $a->totalcount,
                    'answers' => $a->answers,
                    'timestarted' => $a->timestarted ? transform::datetime($a->timestarted) : null,
                    'timeended' => $a->timeended ? transform::datetime($a->timeended) : null,
                ], $attempts)),
                'extraattempts' => $override ? (int) $override->extraattempts : 0,
            ];
            writer::with_context($context)->export_data([], helper::get_context_data($context, $user))
                ->export_data([get_string('privacy:attemptspath', 'mod_aivideoactivity')], $data);
        }
    }

    /**
     * Delete all users' data in a context.
     *
     * @param \context $context The context.
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context instanceof \context_module && ($id = self::instance_id($context))) {
            foreach (self::USERTABLES as $table) {
                $DB->delete_records($table, ['aivideoactivityid' => $id]);
            }
        }
    }

    /**
     * Delete one user's data in the approved contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_module && ($id = self::instance_id($context))) {
                foreach (self::USERTABLES as $table) {
                    $DB->delete_records($table, ['aivideoactivityid' => $id, 'userid' => $userid]);
                }
            }
        }
    }

    /**
     * Delete several users' data in a context.
     *
     * @param approved_userlist $userlist The approved users.
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        $context = $userlist->get_context();
        if (!$context instanceof \context_module || !($id = self::instance_id($context)) || !$userlist->get_userids()) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);
        $params['id'] = $id;
        foreach (self::USERTABLES as $table) {
            $DB->delete_records_select($table, "aivideoactivityid = :id AND userid $insql", $params);
        }
    }

    /**
     * Activity instance id for a module context.
     *
     * @param \context_module $context The context.
     * @return int
     */
    private static function instance_id(\context_module $context): int {
        $cm = get_coursemodule_from_id('aivideoactivity', $context->instanceid);
        return $cm ? (int) $cm->instance : 0;
    }
}
