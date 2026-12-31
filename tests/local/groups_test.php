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

namespace mod_hiveforum\local;

use mod_hiveforum\external\add_post;
use mod_hiveforum\external\get_discussion;
use mod_hiveforum\external\get_discussions;
use mod_hiveforum\external\search_users;
use mod_hiveforum\external\toggle_reaction;

/**
 * Group modes: users only see (and post in) what they are supposed to.
 *
 * Users: a teacher (access all groups), alice in group A, bob in group B, carol in no group.
 *
 * @package    mod_hiveforum
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(forum::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(api::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(mentions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(report::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(subscriptions::class)]
final class groups_test extends \core_external\tests\externallib_testcase {
    /** @var \stdClass */
    private \stdClass $course;
    /** @var \stdClass */
    private \stdClass $teacher;
    /** @var \stdClass */
    private \stdClass $alice;
    /** @var \stdClass */
    private \stdClass $bob;
    /** @var \stdClass */
    private \stdClass $carol;
    /** @var \stdClass */
    private \stdClass $groupa;
    /** @var \stdClass */
    private \stdClass $groupb;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course();
        $this->teacher = $gen->create_and_enrol($this->course, 'editingteacher');
        $this->alice = $gen->create_and_enrol($this->course, 'student');
        $this->bob = $gen->create_and_enrol($this->course, 'student');
        $this->carol = $gen->create_and_enrol($this->course, 'student');
        $this->groupa = $gen->create_group(['courseid' => $this->course->id, 'name' => 'A']);
        $this->groupb = $gen->create_group(['courseid' => $this->course->id, 'name' => 'B']);
        $gen->create_group_member(['groupid' => $this->groupa->id, 'userid' => $this->alice->id]);
        $gen->create_group_member(['groupid' => $this->groupb->id, 'userid' => $this->bob->id]);
    }

    /**
     * Create a forum in a group mode.
     *
     * @param int $groupmode
     * @param array $settings
     * @return forum
     */
    private function forum(int $groupmode, array $settings = []): forum {
        $instance = $this->getDataGenerator()->create_module('hiveforum', ['course' => $this->course->id, 'groupmode' => $groupmode]
            + $settings);
        return forum::from_cmid((int) $instance->cmid);
    }

    /**
     * Start a discussion as a user in a group.
     *
     * @param forum $forum
     * @param \stdClass $user
     * @param int $groupid
     * @param string $name
     * @return \stdClass
     */
    private function start(forum $forum, \stdClass $user, int $groupid, string $name): \stdClass {
        $this->setUser($user);
        $forum = forum::from_cmid($forum->get_cmid()); // Fresh object: per-user caches.
        return api::create_discussion(
            $forum,
            (int) $user->id,
            $name,
            "Message of $name",
            FORMAT_MARKDOWN,
            false,
            [],
            null,
            [],
            $groupid
        );
    }

    /**
     * Names of the discussions listed for a user.
     *
     * @param forum $forum
     * @param \stdClass $user
     * @param int $activegroup
     * @return string[]
     */
    private function listed(forum $forum, \stdClass $user, int $activegroup = 0): array {
        $this->setUser($user);
        $forum = forum::from_cmid($forum->get_cmid());
        $names = array_map(fn($d) => $d->name, api::get_discussions(
            $forum,
            (int) $user->id,
            'all',
            '',
            '',
            'recent',
            0,
            50,
            $activegroup
        )['discussions']);
        sort($names);
        return $names;
    }

    public function test_separate_groups_lists_only_allowed_discussions(): void {
        $forum = $this->forum(SEPARATEGROUPS);
        $this->start($forum, $this->alice, (int) $this->groupa->id, 'In A');
        $this->start($forum, $this->bob, (int) $this->groupb->id, 'In B');
        $this->start($forum, $this->teacher, 0, 'For all');

        $this->assertEquals(['For all', 'In A'], $this->listed($forum, $this->alice));
        $this->assertEquals(['For all', 'In B'], $this->listed($forum, $this->bob));
        $this->assertEquals(['For all'], $this->listed($forum, $this->carol));
        $this->assertEquals(['For all', 'In A', 'In B'], $this->listed($forum, $this->teacher));
        $this->assertEquals(['For all', 'In B'], $this->listed($forum, $this->teacher, (int) $this->groupb->id));

        // Counters, stats and unread follow the same rules.
        $this->setUser($this->bob);
        $fresh = forum::from_cmid($forum->get_cmid());
        $this->assertEquals(2, api::get_filter_counts($fresh, (int) $this->bob->id)['all']);
        $this->assertEquals(2, api::get_stats($fresh, (int) $this->bob->id)['discussions']);
        $this->assertEquals(1, api::count_unread($fresh, (int) $this->bob->id));

        // The course index too.
        global $PAGE;
        $instances = get_all_instances_in_course('hiveforum', $this->course);
        $index = (new \mod_hiveforum\output\index_page($instances))->export_for_template($PAGE->get_renderer('core'));
        $this->assertEquals(2, $index['forums'][0]['discussions']);
    }

    public function test_separate_groups_web_services_refuse_other_groups(): void {
        global $DB;
        $forum = $this->forum(SEPARATEGROUPS);
        $ina = $this->start($forum, $this->alice, (int) $this->groupa->id, 'In A');

        $this->setUser($this->bob);
        foreach (
            [
            fn() => get_discussion::execute((int) $ina->id, false),
            fn() => add_post::execute((int) $ina->id, 0, 'Sneaky reply'),
            fn() => toggle_reaction::execute((int) $ina->firstpost, 'like'),
            fn() => search_users::execute($forum->get_cmid(), (int) $ina->id, ''),
            ] as $call
        ) {
            try {
                $call();
                $this->fail('Exception expected');
            } catch (\moodle_exception $e) {
                $this->assertEquals('discussionnotvisible', $e->errorcode);
            }
        }
        $this->assertEquals(1, $DB->count_records('hiveforum_posts', ['discussion' => $ina->id]));

        // The active group asked by a web service cannot widen what the user sees.
        $result = get_discussions::execute($forum->get_cmid(), 'all', '', '', 'recent', 0, (int) $this->groupa->id);
        $this->assertCount(0, $result['discussions']);
    }

    public function test_posting_targets(): void {
        $forum = $this->forum(SEPARATEGROUPS);

        $this->setUser($this->alice);
        $fresh = forum::from_cmid($forum->get_cmid());
        $this->assertEquals([(int) $this->groupa->id], array_keys($fresh->get_post_targets()));
        try {
            api::create_discussion(
                $fresh,
                (int) $this->alice->id,
                'x',
                'y',
                FORMAT_MARKDOWN,
                false,
                [],
                null,
                [],
                (int) $this->groupb->id
            );
            $this->fail('Exception expected');
        } catch (\moodle_exception $e) {
            $this->assertEquals('cannotpostingroup', $e->errorcode);
        }

        // Without a group, a student cannot start discussions in a group forum.
        $this->setUser($this->carol);
        $this->assertFalse(forum::from_cmid($forum->get_cmid())->can_start_discussion());

        // Teachers can address everybody or any group.
        $this->setUser($this->teacher);
        $targets = forum::from_cmid($forum->get_cmid())->get_post_targets();
        $this->assertEquals([0, (int) $this->groupa->id, (int) $this->groupb->id], array_keys($targets));
    }

    public function test_visible_groups_read_all_but_reply_in_own_group(): void {
        $forum = $this->forum(VISIBLEGROUPS);
        $ina = $this->start($forum, $this->alice, (int) $this->groupa->id, 'In A');
        $all = $this->start($forum, $this->teacher, 0, 'For all');

        $this->assertEquals(['For all', 'In A'], $this->listed($forum, $this->bob));
        $this->setUser($this->bob);
        $fresh = forum::from_cmid($forum->get_cmid());
        $this->assertTrue($fresh->can_see_discussion($ina));
        $this->assertFalse($fresh->can_reply_to($ina));
        $this->assertTrue($fresh->can_reply_to($all));
    }

    public function test_notifications_and_mentions_respect_groups(): void {
        global $DB;
        $forum = $this->forum(SEPARATEGROUPS, ['subscriptionmode' => subscriptions::AUTO]);
        $this->setUser($this->alice);
        $fresh = forum::from_cmid($forum->get_cmid());
        $ina = api::create_discussion(
            $fresh,
            (int) $this->alice->id,
            'In A',
            'Hello @[Bob](user:' . $this->bob->id . ') and @[Teacher](user:' . $this->teacher->id . ')',
            FORMAT_MARKDOWN,
            false,
            [],
            null,
            [],
            (int) $this->groupa->id
        );

        // Bob (other group) is neither a follower nor mentionable; the teacher is both.
        $followers = subscriptions::get_followers($fresh, $ina);
        $this->assertContains((int) $this->teacher->id, $followers);
        $this->assertContains((int) $this->alice->id, $followers);
        $this->assertNotContains((int) $this->bob->id, $followers);
        $this->assertNotContains((int) $this->carol->id, $followers);
        $this->assertEquals(
            [(int) $this->teacher->id],
            array_map('intval', $DB->get_fieldset_select('hiveforum_mentions', 'userid', 'postid = ?', [$ina->firstpost]))
        );

        // The autocomplete does not offer bob either.
        $ids = array_map(fn($u) => (int) $u->id, mentions::search($fresh, $ina, ''));
        $this->assertNotContains((int) $this->bob->id, $ids);
        $this->assertContains((int) $this->teacher->id, $ids);
    }

    public function test_files_follow_the_group_of_the_discussion(): void {
        global $CFG, $PAGE;
        require_once($CFG->dirroot . '/mod/hiveforum/lib.php');
        $forum = $this->forum(SEPARATEGROUPS);
        $d = $this->start($forum, $this->alice, (int) $this->groupa->id, 'Secret');
        get_file_storage()->create_file_from_string([
            'contextid' => $forum->context->id, 'component' => 'mod_hiveforum', 'filearea' => 'post',
            'itemid' => $d->firstpost, 'filepath' => '/', 'filename' => 'secret.txt',
        ], 'group A only');

        // Serving the file for real closes the output buffers, so only the refusals are tested here.
        $cm = get_coursemodule_from_id('hiveforum', $forum->get_cmid(), 0, false, MUST_EXIST);
        foreach ([$this->bob, $this->carol] as $user) {
            $this->setUser($user);
            // Sending emails (e.g. enrolment welcome messages) sets up the theme, which require_login() cannot change.
            $PAGE->reset_theme_and_output();
            $this->assertFalse(hiveforum_pluginfile(
                $this->course,
                $cm,
                $forum->context,
                'post',
                [$d->firstpost, 'secret.txt'],
                false,
                ['dontdie' => true]
            ));
        }
    }

    public function test_report_of_a_group_ignores_activity_of_other_groups(): void {
        global $DB;
        $this->getDataGenerator()->create_group_member(['groupid' => $this->groupb->id, 'userid' => $this->alice->id]);
        $forum = $this->forum(SEPARATEGROUPS);
        $all = $this->start($forum, $this->teacher, 0, 'For everybody');
        $this->start($forum, $this->alice, (int) $this->groupa->id, 'In A');
        $inb = $this->start($forum, $this->alice, (int) $this->groupb->id, 'In B');

        $this->setUser($this->alice);
        $fresh = forum::from_cmid($forum->get_cmid());
        api::add_post($fresh, $all, (int) $all->firstpost, (int) $this->alice->id, 'Reply', (int) FORMAT_MARKDOWN);
        $this->setUser($this->bob);
        $fresh = forum::from_cmid($forum->get_cmid());
        $reply = api::add_post($fresh, $inb, (int) $inb->firstpost, (int) $this->bob->id, 'Reply', (int) FORMAT_MARKDOWN);
        $first = $DB->get_record('hiveforum_posts', ['id' => $inb->firstpost], '*', MUST_EXIST);
        api::toggle_reaction($fresh, $first, (int) $this->bob->id, 'like');
        $this->setUser($this->alice);
        api::toggle_reaction(forum::from_cmid($forum->get_cmid()), $reply, (int) $this->alice->id, 'like');

        $this->setUser($this->teacher);
        $fresh = forum::from_cmid($forum->get_cmid());
        foreach ([[(int) $this->groupa->id, 1, 0], [0, 2, 1]] as [$groupid, $discussions, $reactions]) {
            $report = new report($fresh, $groupid, 30);
            $rows = $report->get_rows();
            $alice = $rows[$this->alice->id];
            $this->assertEquals($discussions, $alice['discussions']);
            $this->assertEquals(1, $alice['replies']);
            $this->assertEquals($reactions, $alice['reactionsgiven']);
            $this->assertEquals($reactions, $alice['reactionsreceived']);
            $weekly = $report->get_weekly_activity([(int) $this->alice->id]);
            $this->assertEquals($discussions + 1, array_sum($weekly));
        }
    }

    public function test_subscribers_page_counts_followed_discussions_of_the_group(): void {
        global $PAGE;
        $forum = $this->forum(SEPARATEGROUPS);
        $this->getDataGenerator()->create_group_member(['groupid' => $this->groupb->id, 'userid' => $this->alice->id]);
        // Starting a discussion follows it: alice follows one in A and two in B.
        $this->start($forum, $this->alice, (int) $this->groupa->id, 'In A');
        $this->start($forum, $this->alice, (int) $this->groupb->id, 'In B');
        $this->start($forum, $this->alice, (int) $this->groupb->id, 'Also in B');

        $this->setUser($this->teacher);
        $fresh = forum::from_cmid($forum->get_cmid());
        foreach ([(int) $this->groupa->id => 1, 0 => 3] as $groupid => $expected) {
            $page = new \mod_hiveforum\output\subscribers_page($fresh, [(int) $this->alice->id], '', $groupid);
            $data = $page->export_for_template($PAGE->get_renderer('core'));
            $this->assertEquals($expected, $data['users'][0]['followed']);
        }
    }

    public function test_discussion_of_a_lost_group_stays_hidden(): void {
        global $DB;
        $forum = $this->forum(SEPARATEGROUPS);
        $d = $this->start($forum, $this->alice, (int) $this->groupa->id, 'Restored');
        $DB->set_field('hiveforum_discussions', 'groupid', -1, ['id' => $d->id]); // See the restore step.
        $d->groupid = -1;
        foreach ([[$this->alice, false], [$this->carol, false], [$this->teacher, true]] as [$user, $visible]) {
            $this->setUser($user);
            $fresh = forum::from_cmid($forum->get_cmid());
            $this->assertEquals($visible, $fresh->can_see_discussion($d));
            $this->assertEquals((int) $visible, api::get_discussions($fresh, (int) $user->id)['total']);
        }
    }

    public function test_mark_all_read_respects_groups(): void {
        global $DB;
        $forum = $this->forum(SEPARATEGROUPS);
        $ina = $this->start($forum, $this->alice, (int) $this->groupa->id, 'In A');
        $inb = $this->start($forum, $this->bob, (int) $this->groupb->id, 'In B');
        $all = $this->start($forum, $this->teacher, 0, 'All');
        $alice = (int) $this->alice->id;

        $this->setUser($this->alice);
        $DB->delete_records('hiveforum_reads', ['userid' => $alice]);
        // One discussion already opened, long ago: updated and not duplicated.
        $DB->insert_record('hiveforum_reads', ['discussion' => $ina->id, 'userid' => $alice, 'timeread' => 1]);
        $before = time();
        api::mark_all_read(forum::from_cmid($forum->get_cmid()), $alice);

        $reads = $DB->get_records_menu('hiveforum_reads', ['userid' => $alice], '', 'discussion, timeread');
        $this->assertEqualsCanonicalizing([$ina->id, $all->id], array_keys($reads));
        $this->assertGreaterThanOrEqual($before, min($reads));
        $this->assertFalse($DB->record_exists('hiveforum_reads', ['discussion' => $inb->id, 'userid' => $alice]));
    }

    public function test_group_names_are_plain_text(): void {
        global $DB;
        $DB->set_field('groups', 'name', 'R & D', ['id' => $this->groupa->id]);
        \cache_helper::purge_by_definition('core', 'groupdata');
        $this->setUser($this->teacher);
        $forum = forum::from_cmid($this->forum(SEPARATEGROUPS)->get_cmid());
        $this->assertEquals('R &amp; D', $forum->get_all_groups()[$this->groupa->id]);
        $this->assertEquals('R & D', $forum->get_all_groups(false)[$this->groupa->id]);
        $this->assertEquals('R & D', $forum->get_post_targets(false)[$this->groupa->id]);
    }

    public function test_mention_search_hides_the_other_groups(): void {
        $forum = $this->forum(SEPARATEGROUPS);
        $this->setUser($this->teacher);
        $d = api::create_discussion($forum, (int) $this->teacher->id, 'All', 'text', FORMAT_MARKDOWN, false);
        $found = fn(): array => array_map(fn($u) => (int) $u->id, mentions::search($forum, $d, '', 20));

        $this->assertContains((int) $this->bob->id, $found());

        // Alice sees her group and the staff, not bob (group B) until he writes in the discussion.
        $this->setUser($this->alice);
        $this->assertContains((int) $this->teacher->id, $found());
        $this->assertNotContains((int) $this->bob->id, $found());
        $this->setUser($this->bob);
        api::add_post($forum, $d, 0, (int) $this->bob->id, 'Hello', FORMAT_MARKDOWN);
        $this->setUser($this->alice);
        $this->assertContains((int) $this->bob->id, $found());
    }
}
