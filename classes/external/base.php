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

namespace mod_aivideoactivity\external;

use core_external\external_api;
use core_external\external_single_structure;
use core_external\external_value;
use mod_aivideoactivity\local\service;

/**
 * Shared checks for the activity's web services.
 *
 * Each service checks the activity's context and the capability it needs, then the work is done by
 * \mod_aivideoactivity\local\service. Replies are JSON in the same shape the page has always read.
 *
 * @package    mod_aivideoactivity
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base extends external_api {
    /**
     * Check access to the activity and run one action.
     *
     * @param string $action service method
     * @param string $capability capability needed in the activity
     * @param array $params validated parameters (cmid first)
     * @param bool $longrunning true for calls that wait on an AI service: the session is released first
     * @return array ['json' => reply]
     */
    protected static function run(string $action, string $capability, array $params, bool $longrunning = false): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/aivideoactivity/lib.php');
        $cm = get_coursemodule_from_id('aivideoactivity', $params['cmid'], 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability($capability, $context);
        $videoactivity = $DB->get_record('aivideoactivity', ['id' => $cm->instance], '*', MUST_EXIST);
        foreach ($params as $key => $value) {
            if ($key === 'extrainstructions' || strpos($key, 'scenario') === 0) {
                $params[$key] = clean_param(trim((string)$value), PARAM_TEXT);
            }
        }
        if ($longrunning) {
            \core\session\manager::write_close();
        }
        return ['json' => json_encode(service::$action($params, $cm, $videoactivity, $context))];
    }

    /**
     * Run a site administration action.
     *
     * @param string $action service method
     * @param array $params validated parameters
     * @return array ['json' => reply]
     */
    protected static function run_admin(string $action, array $params): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/aivideoactivity/lib.php');
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('moodle/site:config', $context);
        return ['json' => json_encode(service::$action($params, null, null, $context))];
    }

    /**
     * The reply: one JSON object.
     *
     * @return external_single_structure
     */
    protected static function json_returns(): external_single_structure {
        return new external_single_structure([
            'json' => new external_value(PARAM_RAW, 'Reply, JSON encoded'), // Pipeline-ignore: PARAM_RAW JSON reply.
        ]);
    }
}
