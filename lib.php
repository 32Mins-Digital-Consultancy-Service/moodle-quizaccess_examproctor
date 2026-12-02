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
 * Library functions for the exam proctoring rule.
 *
 * @package    quizaccess_examproctor
 * @copyright  2026 32Mins Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Serve proctoring images to users who may view the proctoring report.
 *
 * @param stdClass $course
 * @param stdClass $cm
 * @param context $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 * @return bool false if the file was not found; otherwise sends the file and exits.
 */
function quizaccess_examproctor_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $DB;
    if ($context->contextlevel != CONTEXT_MODULE || $filearea !== 'snapshots') {
        return false;
    }

    require_login($course, false, $cm);
    require_capability('quizaccess/examproctor:viewreport', $context);

    $itemid = (int) array_shift($args);
    // The item id is the proctoring event; its learner must be in a group the viewer may see.
    $log = $DB->get_record('quizaccess_examproctor_log', ['id' => $itemid], 'id, quizid, userid');
    if (!$log || (int) $log->quizid !== (int) $cm->instance) {
        return false;
    }
    if (!\quizaccess_examproctor\local\group_access::can_view_user($cm, $context, (int) $log->userid)) {
        return false;
    }
    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';

    $file = get_file_storage()->get_file($context->id, 'quizaccess_examproctor', $filearea, $itemid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }

    // Personal data: never cache in shared caches.
    send_stored_file($file, 0, 0, $forcedownload, $options + ['cacheability' => 'private']);
}
