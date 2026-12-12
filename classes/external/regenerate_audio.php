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
 * Narrate the questions again.
 *
 * @package    mod_aivideoactivity
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class regenerate_audio extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'questions' => new external_value(
                PARAM_RAW, // Pipeline-ignore: PARAM_RAW JSON or transcript, checked in service.
                'Questions (JSON)'
            ),
            'voicelanguage' => new external_value(PARAM_TEXT, 'Voice language', VALUE_DEFAULT, 'en-AU'),
            'voiceid' => new external_value(PARAM_ALPHANUMEXT, 'Voice', VALUE_DEFAULT, 'Aoede'),
        ]);
    }

    /**
     * Narrate the questions again.
     *
     * @param int $cmid Course module id
     * @param string $questions Questions (JSON)
     * @param string $voicelanguage Voice language
     * @param string $voiceid Voice
     * @return array
     */
    public static function execute(int $cmid, string $questions, string $voicelanguage, string $voiceid): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'questions' => $questions,
            'voicelanguage' => $voicelanguage,
            'voiceid' => $voiceid,
        ]);
        return self::run('regenerateaudio', 'mod/aivideoactivity:create', $params, true);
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
