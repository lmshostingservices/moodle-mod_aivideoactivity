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

use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Check one item of a true/false or sorting question.
 *
 * @package    mod_aivideoactivity
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_step extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'attemptid' => new external_value(PARAM_INT, 'Attempt id, 0 for a preview', VALUE_DEFAULT, 0),
            'questionid' => new external_value(PARAM_INT, 'Question id'),
            'item' => new external_value(PARAM_INT, 'Item position as shown'),
            'choice' => new external_value(PARAM_ALPHANUMEXT, 'Choice'),
        ]);
    }

    /**
     * Check one item of a true/false or sorting question.
     *
     * @param int $cmid Course module id
     * @param int $attemptid Attempt id, 0 for a preview
     * @param int $questionid Question id
     * @param int $item Item position as shown
     * @param string $choice Choice
     * @return array
     */
    public static function execute(int $cmid, int $attemptid, int $questionid, int $item, string $choice): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'attemptid' => $attemptid,
            'questionid' => $questionid,
            'item' => $item,
            'choice' => $choice,
        ]);
        return self::run('checkstep', 'mod/aivideoactivity:view', $params);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return self::json_returns();
    }
}
