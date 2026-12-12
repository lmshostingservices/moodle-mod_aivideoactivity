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
 * Start writing questions from the transcript.
 *
 * @package    mod_aivideoactivity
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class generate_questions extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'transcript' => new external_value(
                PARAM_RAW, // Pipeline-ignore: PARAM_RAW JSON or transcript, checked in service.
                'Video transcript'
            ),
            'numquestions' => new external_value(PARAM_INT, 'Number of questions', VALUE_DEFAULT, 5),
            'voiceoverenabled' => new external_value(PARAM_INT, 'Narrate the feedback', VALUE_DEFAULT, 0),
            'voicelanguage' => new external_value(PARAM_TEXT, 'Voice language', VALUE_DEFAULT, 'en-AU'),
            'voicegender' => new external_value(PARAM_ALPHA, 'Voice gender', VALUE_DEFAULT, 'female'),
            'voiceid' => new external_value(PARAM_ALPHANUMEXT, 'Voice', VALUE_DEFAULT, 'Aoede'),
            'questiontype' => new external_value(PARAM_ALPHA, 'Question style', VALUE_DEFAULT, 'application'),
            'bloomlevel' => new external_value(PARAM_INT, 'Bloom\'s level', VALUE_DEFAULT, 3),
            'extrainstructions' => new external_value(
                PARAM_RAW, // Pipeline-ignore: PARAM_RAW cleaned as text in base::run().
                'Extra instructions',
                VALUE_DEFAULT,
                ''
            ),
            'scenariocountry' => new external_value(
                PARAM_RAW, // Pipeline-ignore: PARAM_RAW cleaned as text in base::run().
                'Scenario country',
                VALUE_DEFAULT,
                ''
            ),
            'scenarioindustry' => new external_value(
                PARAM_RAW, // Pipeline-ignore: PARAM_RAW cleaned as text in base::run().
                'Scenario industry',
                VALUE_DEFAULT,
                ''
            ),
            'scenariosubindustry' => new external_value(
                PARAM_RAW, // Pipeline-ignore: PARAM_RAW cleaned as text in base::run().
                'Scenario sub-industry',
                VALUE_DEFAULT,
                ''
            ),
            'scenariojoblevel' => new external_value(
                PARAM_RAW, // Pipeline-ignore: PARAM_RAW cleaned as text in base::run().
                'Scenario job level',
                VALUE_DEFAULT,
                ''
            ),
            'scenariojobroles' => new external_value(
                PARAM_RAW, // Pipeline-ignore: PARAM_RAW cleaned as text in base::run().
                'Scenario job roles',
                VALUE_DEFAULT,
                ''
            ),
            'selectedformats' => new external_value(PARAM_TEXT, 'Question formats (JSON list)', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Start writing questions from the transcript.
     *
     * @param int $cmid Course module id
     * @param string $transcript Video transcript
     * @param int $numquestions Number of questions
     * @param int $voiceoverenabled Narrate the feedback
     * @param string $voicelanguage Voice language
     * @param string $voicegender Voice gender
     * @param string $voiceid Voice
     * @param string $questiontype Question style
     * @param int $bloomlevel Bloom's level
     * @param string $extrainstructions Extra instructions
     * @param string $scenariocountry Scenario country
     * @param string $scenarioindustry Scenario industry
     * @param string $scenariosubindustry Scenario sub-industry
     * @param string $scenariojoblevel Scenario job level
     * @param string $scenariojobroles Scenario job roles
     * @param string $selectedformats Question formats (JSON list)
     * @return array
     */
    public static function execute(
        int $cmid,
        string $transcript,
        int $numquestions,
        int $voiceoverenabled,
        string $voicelanguage,
        string $voicegender,
        string $voiceid,
        string $questiontype,
        int $bloomlevel,
        string $extrainstructions,
        string $scenariocountry,
        string $scenarioindustry,
        string $scenariosubindustry,
        string $scenariojoblevel,
        string $scenariojobroles,
        string $selectedformats
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'transcript' => $transcript,
            'numquestions' => $numquestions,
            'voiceoverenabled' => $voiceoverenabled,
            'voicelanguage' => $voicelanguage,
            'voicegender' => $voicegender,
            'voiceid' => $voiceid,
            'questiontype' => $questiontype,
            'bloomlevel' => $bloomlevel,
            'extrainstructions' => $extrainstructions,
            'scenariocountry' => $scenariocountry,
            'scenarioindustry' => $scenarioindustry,
            'scenariosubindustry' => $scenariosubindustry,
            'scenariojoblevel' => $scenariojoblevel,
            'scenariojobroles' => $scenariojobroles,
            'selectedformats' => $selectedformats,
        ]);
        return self::run('generate', 'mod/aivideoactivity:create', $params, true);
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
