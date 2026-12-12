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
 * Site administration: give older card select questions one narration clip per card.
 *
 * Questions made before per-card narration have a single clip. This page walks every card select question on the
 * site and narrates the missing cards, one question per request so it never times out. Already upgraded questions
 * are skipped, so it can be stopped and run again.
 *
 * @package    mod_aivideoactivity
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_login();
require_capability('moodle/site:config', context_system::instance());

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/mod/aivideoactivity/admin/bulkregen_cardselect.php'));
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('bulkregen_pagetitle', 'mod_aivideoactivity'));
$PAGE->set_heading(get_string('bulkregen_pagetitle', 'mod_aivideoactivity'));
$PAGE->requires->js_call_amd('mod_aivideoactivity/bulkregen', 'init');

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('bulkregen_heading', 'mod_aivideoactivity'));
echo $OUTPUT->render_from_template('mod_aivideoactivity/bulkregen', []);
echo $OUTPUT->footer();
