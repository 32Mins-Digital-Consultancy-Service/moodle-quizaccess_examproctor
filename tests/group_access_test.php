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

namespace quizaccess_examproctor;

use quizaccess_examproctor\local\group_access;
use quizaccess_examproctor\local\report_data;

#[\PHPUnit\Framework\Attributes\CoversClass(\quizaccess_examproctor\local\group_access::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\quizaccess_examproctor\local\report_data::class)]
/**
 * Group access for the proctoring report and images (separate groups).
 *
 * @package    quizaccess_examproctor
 * @copyright  2026 32Mins Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_examproctor\local\group_access
 * @covers     \quizaccess_examproctor\local\report_data
 */
final class group_access_test extends \advanced_testcase {
    /** @var \stdClass course */
    protected $course;
    /** @var \cm_info quiz course module */
    protected $cm;
    /** @var \context_module */
    protected $context;
    /** @var \stdClass[] users by key */
    protected $users = [];

    /**
     * A quiz in separate groups mode with a learner in group A, a learner in group B, a non-editing teacher in
     * group A and an editing teacher in no group; one attempt by each learner.
     *
     * @param int $groupmode
     */
    protected function setup_course(int $groupmode = SEPARATEGROUPS): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['groupmode' => $groupmode, 'groupmodeforce' => 1]);
        $quiz = $gen->get_plugin_generator('mod_quiz')->create_instance(['course' => $this->course->id,
            'groupmode' => $groupmode]);
        $groupa = $gen->create_group(['courseid' => $this->course->id, 'name' => 'A']);
        $groupb = $gen->create_group(['courseid' => $this->course->id, 'name' => 'B']);
        $members = [
            'learnera' => ['student', $groupa],
            'learnerb' => ['student', $groupb],
            'teachera' => ['teacher', $groupa],
            'editor' => ['editingteacher', null],
        ];
        foreach ($members as $key => [$role, $group]) {
            $this->users[$key] = $gen->create_and_enrol($this->course, $role);
            if ($group) {
                $gen->create_group_member(['groupid' => $group->id, 'userid' => $this->users[$key]->id]);
            }
        }
        foreach (['learnera', 'learnerb'] as $i => $key) {
            $DB->insert_record('quiz_attempts', (object) ['quiz' => $quiz->id, 'userid' => $this->users[$key]->id,
                'attempt' => 1, 'uniqueid' => 900000 + $i, 'layout' => '1,0', 'currentpage' => 0, 'preview' => 0,
                'state' => 'finished', 'timestart' => time() - 600, 'timefinish' => time() - 60,
                'timemodified' => time(), 'timemodifiedoffline' => 0, 'timecheckstate' => null, 'sumgrades' => 1]);
        }
        [, $this->cm] = get_course_and_cm_from_instance($quiz->id, 'quiz');
        $this->context = \context_module::instance($this->cm->id);
    }

    /**
     * User ids in the report summary as the current user sees it.
     *
     * @return int[]
     */
    protected function summary_userids(): array {
        global $DB;
        $groupsql = group_access::where_sql($this->cm, $this->context, 'a.userid');
        [$sql, , $params] = report_data::summary_sql((int) $this->cm->instance, '', false, 'needs', $groupsql);
        $ids = array_map(fn($r) => (int) $r->userid, $DB->get_records_sql($sql, $params));
        sort($ids);
        return $ids;
    }

    public function test_non_editing_teacher_sees_only_own_group(): void {
        $this->setup_course();
        $this->setUser($this->users['teachera']);
        $this->assertTrue(has_capability('quizaccess/examproctor:viewreport', $this->context));
        $this->assertTrue(group_access::is_restricted($this->cm, $this->context));
        $this->assertSame([(int) $this->users['learnera']->id], $this->summary_userids());
        $this->assertTrue(group_access::can_view_user($this->cm, $this->context, $this->users['learnera']->id));
        $this->assertFalse(group_access::can_view_user($this->cm, $this->context, $this->users['learnerb']->id));
    }

    public function test_teacher_with_access_to_all_groups_sees_everyone(): void {
        $this->setup_course();
        $this->setUser($this->users['editor']);
        $this->assertFalse(group_access::is_restricted($this->cm, $this->context));
        $expected = [(int) $this->users['learnera']->id, (int) $this->users['learnerb']->id];
        sort($expected);
        $this->assertSame($expected, $this->summary_userids());
        $this->assertTrue(group_access::can_view_user($this->cm, $this->context, $this->users['learnerb']->id));
    }

    public function test_group_menu_narrows_for_teacher_with_access_to_all(): void {
        global $DB;
        $this->setup_course();
        $this->setUser($this->users['editor']);
        $groupb = $DB->get_field('groups', 'id', ['courseid' => $this->course->id, 'name' => 'B']);
        $groupsql = group_access::where_sql($this->cm, $this->context, 'a.userid', (int) $groupb);
        [$sql, , $params] = report_data::summary_sql((int) $this->cm->instance, '', false, 'needs', $groupsql);
        $ids = array_values(array_map(fn($r) => (int) $r->userid, $DB->get_records_sql($sql, $params)));
        $this->assertSame([(int) $this->users['learnerb']->id], $ids);
    }

    public function test_restricted_teacher_cannot_pick_another_group(): void {
        global $DB;
        $this->setup_course();
        $this->setUser($this->users['teachera']);
        $groupb = (int) $DB->get_field('groups', 'id', ['courseid' => $this->course->id, 'name' => 'B']);
        $this->assertSame([], group_access::visible_groupids($this->cm, $this->context, $groupb));
    }

    public function test_no_groups_no_limit(): void {
        $this->setup_course(NOGROUPS);
        $this->setUser($this->users['teachera']);
        $this->assertFalse(group_access::is_restricted($this->cm, $this->context));
        $this->assertCount(2, $this->summary_userids());
    }
}
