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
 * Save the activity's voice settings.
 *
 * @package    mod_aivideoactivity
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_voice_settings extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'voiceoverenabled' => new external_value(PARAM_INT, 'Narrate the feedback'),
            'voicelanguage' => new external_value(PARAM_TEXT, 'Voice language', VALUE_DEFAULT, 'en-AU'),
            'voicegender' => new external_value(PARAM_ALPHA, 'Voice gender', VALUE_DEFAULT, 'female'),
            'voicestyle' => new external_value(PARAM_ALPHANUMEXT, 'Voice', VALUE_DEFAULT, 'Aoede'),
        ]);
    }

    /**
     * Save the activity's voice settings.
     *
     * @param int $cmid Course module id
     * @param int $voiceoverenabled Narrate the feedback
     * @param string $voicelanguage Voice language
     * @param string $voicegender Voice gender
     * @param string $voicestyle Voice
     * @return array
     */
    public static function execute(
        int $cmid,
        int $voiceoverenabled,
        string $voicelanguage,
        string $voicegender,
        string $voicestyle
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'voiceoverenabled' => $voiceoverenabled,
            'voicelanguage' => $voicelanguage,
            'voicegender' => $voicegender,
            'voicestyle' => $voicestyle,
        ]);
        return self::run('savevoicesettings', 'mod/aivideoactivity:create', $params);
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
