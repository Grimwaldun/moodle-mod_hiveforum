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

use mod_hiveforum\completion\custom_completion;
use mod_hiveforum\external\set_preferences;

/**
 * Subscriptions, mentions, digests, completion rules, report and posting restrictions.
 *
 * @package    mod_hiveforum
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(subscriptions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(mentions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(report::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(custom_completion::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_hiveforum\task\send_digests::class)]
final class features_test extends \core_external\tests\externallib_testcase {
    /** @var \stdClass */
    private \stdClass $course;
    /** @var \stdClass */
    private \stdClass $teacher;
    /** @var \stdClass */
    private \stdClass $alice;
    /** @var \stdClass */
    private \stdClass $bob;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['enablecompletion' => 1]);
        $this->teacher = $gen->create_and_enrol($this->course, 'editingteacher');
        $this->alice = $gen->create_and_enrol($this->course, 'student');
        $this->bob = $gen->create_and_enrol($this->course, 'student');
    }

    /**
     * Create a forum.
     *
     * @param array $settings
     * @return forum
     */
    private function forum(array $settings = []): forum {
        $instance = $this->getDataGenerator()->create_module('hiveforum', ['course' => $this->course->id] + $settings);
        return forum::from_cmid((int) $instance->cmid);
    }

    /**
     * Start a discussion as a user.
     *
     * @param forum $forum
     * @param \stdClass $user
     * @param string $message
     * @param bool $question
     * @return \stdClass
     */
    private function start(forum $forum, \stdClass $user, string $message = 'Hello', bool $question = false): \stdClass {
        $this->setUser($user);
        return api::create_discussion(
            forum::from_cmid($forum->get_cmid()),
            (int) $user->id,
            'Topic',
            $message,
            FORMAT_MARKDOWN,
            $question
        );
    }

    public function test_subscription_modes(): void {
        $optional = $this->forum(['subscriptionmode' => subscriptions::OPTIONAL]);
        $auto = $this->forum(['subscriptionmode' => subscriptions::AUTO]);
        $forced = $this->forum(['subscriptionmode' => subscriptions::FORCED]);
        $disabled = $this->forum(['subscriptionmode' => subscriptions::DISABLED]);
        $uid = (int) $this->alice->id;

        $this->assertFalse(subscriptions::is_forum_subscribed($optional, $uid));
        $this->assertTrue(subscriptions::is_forum_subscribed($auto, $uid));
        $this->assertTrue(subscriptions::is_forum_subscribed($forced, $uid));
        $this->assertFalse(subscriptions::is_forum_subscribed($disabled, $uid));

        // Auto: users may opt out; optional: opt in.
        subscriptions::set_forum_subscription($auto, $uid, false);
        $this->assertFalse(subscriptions::is_forum_subscribed($auto, $uid));
        subscriptions::set_forum_subscription($optional, $uid, true);
        $this->assertTrue(subscriptions::is_forum_subscribed($optional, $uid));

        foreach ([$forced, $disabled] as $locked) {
            try {
                subscriptions::set_forum_subscription($locked, $uid, true);
                $this->fail('Exception expected');
            } catch (\moodle_exception $e) {
                $this->assertEquals('subscriptionlocked', $e->errorcode);
            }
        }
    }

    public function test_discussion_override_and_followers(): void {
        $forum = $this->forum(['subscriptionmode' => subscriptions::AUTO]);
        $d = $this->start($forum, $this->teacher);
        $alice = (int) $this->alice->id;
        $bob = (int) $this->bob->id;

        $this->assertTrue(subscriptions::is_following($forum, (int) $d->id, $alice));
        subscriptions::set_following($forum, (int) $d->id, $alice, false);
        $this->assertFalse(subscriptions::is_following($forum, (int) $d->id, $alice));

        $followers = subscriptions::get_followers($forum, $d);
        $this->assertNotContains($alice, $followers);
        $this->assertContains($bob, $followers);

        // The "following" filter of the list uses the same rules.
        $this->setUser($this->alice);
        $this->assertCount(0, api::get_discussions($forum, $alice, 'following')['discussions']);
        $this->setUser($this->bob);
        $this->assertCount(1, api::get_discussions($forum, $bob, 'following')['discussions']);

        // Unsubscribing from the forum forgets the discussion-level choices.
        subscriptions::set_following($forum, (int) $d->id, $bob, true);
        subscriptions::set_forum_subscription($forum, $bob, false);
        $this->assertFalse(subscriptions::is_following($forum, (int) $d->id, $bob));
    }

    public function test_set_preferences_web_service(): void {
        $forum = $this->forum(['subscriptionmode' => subscriptions::OPTIONAL]);
        $this->setUser($this->alice);
        $result = set_preferences::execute($forum->get_cmid(), 1, 1);
        $result = \core_external\external_api::clean_returnvalue(set_preferences::execute_returns(), $result);
        $this->assertTrue($result['preferences']['forumsubscribed']);
        $this->assertTrue($result['preferences']['digest']);
        $this->assertTrue(subscriptions::get_digest($forum, (int) $this->alice->id));
    }

    public function test_mentions(): void {
        global $DB;
        $this->assertEquals([12, 5], mentions::extract_userids('Hi @[A](user:12), @[B](user:5) and @[A](user:12)'));
        $this->assertEquals('Hi @Ann!', mentions::to_text('Hi @[Ann](user:3)!'));
        $ann = $this->getDataGenerator()->create_user(['firstname' => 'Ann (R&D)', 'lastname' => "O'Neil"]);
        $html = mentions::to_editor("Hi @[Ann R&amp;D O'Neil](user:{$ann->id})", 7);
        $this->assertStringContainsString('class="hf-mention"', $html);
        $this->assertStringContainsString('R&amp;D', $html);

        // The name is not the one of that user, or there is no such user: no link, and no markup.
        $html = mentions::to_editor("Hi @[<b>Head teacher</b>](user:{$ann->id}) @[Ann](user:0)", 7);
        $this->assertStringNotContainsString('hf-mention', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('Head teacher', $html);

        $forum = $this->forum(['subscriptionmode' => subscriptions::DISABLED]);
        $stranger = $this->getDataGenerator()->create_user();
        $d = $this->start(
            $forum,
            $this->alice,
            "Hey @[Bob](user:{$this->bob->id}), @[X](user:{$stranger->id}) and myself @[A](user:{$this->alice->id})"
        );

        // Only bob is recorded: strangers and the author are ignored.
        $this->assertEquals([(int) $this->bob->id], array_map(
            'intval',
            $DB->get_fieldset_select('hiveforum_mentions', 'userid', 'postid = ?', [$d->firstpost])
        ));
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(\mod_hiveforum\task\notify_mentions::class));

        // Editing the post does not notify bob twice.
        $post = $DB->get_record('hiveforum_posts', ['id' => $d->firstpost]);
        mentions::process($forum, $d, $post);
        $this->assertEquals(1, $DB->count_records('hiveforum_mentions', ['postid' => $d->firstpost]));

        // Mentions are sent even when subscriptions are disabled.
        $sink = $this->redirectMessages();
        $this->runAdhocTasks(\mod_hiveforum\task\notify_mentions::class);
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertEquals('mention', $messages[0]->eventtype);
        $this->assertEquals($this->bob->id, $messages[0]->useridto);
        $this->assertMatchesRegularExpression('~^<p><strong>.+</a> \(.+\):</p>~', $messages[0]->fullmessagehtml);

        // Autocomplete.
        $this->setUser($this->alice);
        $found = array_map(fn($u) => (int) $u->id, mentions::search($forum, $d, $this->bob->firstname));
        $this->assertContains((int) $this->bob->id, $found);
        $this->assertNotContains((int) $stranger->id, $found);
    }

    public function test_global_notification_switch(): void {
        $forum = $this->forum(['subscriptionmode' => subscriptions::FORCED]);
        $this->assertTrue(subscriptions::notifications_enabled($forum));
        set_config('enablenotifications', 0, 'mod_hiveforum');
        $this->assertFalse(subscriptions::notifications_enabled($forum));

        $d = $this->start($forum, $this->alice);
        $sink = $this->redirectMessages();
        $this->runAdhocTasks();
        $this->assertCount(0, $sink->get_messages());
        $this->assertNotEmpty($d->id);

        $off = $this->forum(['notifications' => 0]);
        set_config('enablenotifications', 1, 'mod_hiveforum');
        $this->assertFalse(subscriptions::notifications_enabled($off));
    }

    public function test_digest(): void {
        $forum = $this->forum(['subscriptionmode' => subscriptions::AUTO]);
        subscriptions::set_digest($forum, (int) $this->bob->id, true);
        set_config('digestlastrun', time() - HOURSECS, 'mod_hiveforum');
        $d = $this->start($forum, $this->alice, 'First');
        api::add_post($forum, $d, (int) $d->firstpost, (int) $this->alice->id, 'Second', (int) FORMAT_MARKDOWN);

        // Immediate notifications: the teacher, not bob (who chose the digest), nor alice (author).
        $sink = $this->redirectMessages();
        $this->runAdhocTasks();
        $recipients = array_unique(array_map(fn($m) => (int) $m->useridto, $sink->get_messages()));
        $this->assertEquals([(int) $this->teacher->id], array_values($recipients));
        $sink->clear();

        $this->waitForSecond();
        ob_start();
        (new \mod_hiveforum\task\send_digests())->execute();
        ob_end_clean();
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertEquals('digest', $messages[0]->eventtype);
        $this->assertEquals($this->bob->id, $messages[0]->useridto);
        $this->assertStringContainsString('Second', $messages[0]->fullmessagehtml);
    }

    public function test_digest_language_and_checkpoint(): void {
        global $CFG, $DB;
        // Minimal French language pack: the plugin brings its own French strings.
        make_writable_directory($CFG->dataroot . '/lang/fr');
        file_put_contents(
            $CFG->dataroot . '/lang/fr/langconfig.php',
            "<?php\n\$string['thislanguage'] = 'Français';\n\$string['parentlanguage'] = '';\n"
        );
        get_string_manager()->reset_caches();
        $DB->set_field('user', 'lang', 'fr', ['id' => $this->bob->id]);

        $forum = $this->forum(['subscriptionmode' => subscriptions::AUTO]);
        subscriptions::set_digest($forum, (int) $this->bob->id, true);
        set_config('digestlastrun', time() - HOURSECS, 'mod_hiveforum');
        $d = $this->start($forum, $this->alice, 'First');
        api::add_post($forum, $d, (int) $d->firstpost, (int) $this->alice->id, 'Second', (int) FORMAT_MARKDOWN);

        $this->waitForSecond();
        $sink = $this->redirectMessages();
        $before = time();
        ob_start();
        (new \mod_hiveforum\task\send_digests())->execute();
        ob_end_clean();
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $expected = get_string_manager()->get_string('digestsubject', 'hiveforum', 2, 'fr');
        $this->assertEquals($expected, $messages[0]->subject);
        $this->assertNotEquals(get_string('digestsubject', 'hiveforum', 2), $messages[0]->subject);
        // The cron language is back afterwards.
        $this->assertEquals('en', current_language());
        // The end of the window is saved once the digests are sent.
        $this->assertGreaterThanOrEqual($before, (int) get_config('mod_hiveforum', 'digestlastrun'));
    }

    public function test_completion_rules(): void {
        $forum = $this->forum([
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionposts' => 2,
            'completionaccepted' => 1,
        ]);
        $cm = get_fast_modinfo($this->course)->get_cm($forum->get_cmid());
        $completion = new custom_completion($cm, (int) $this->alice->id);
        $this->assertEquals(COMPLETION_INCOMPLETE, $completion->get_state('completionposts'));

        $q = $this->start($forum, $this->teacher, 'Question?', true);
        $this->setUser($this->alice);
        $reply = api::add_post($forum, $q, (int) $q->firstpost, (int) $this->alice->id, 'Answer', (int) FORMAT_MARKDOWN);
        api::add_post($forum, $q, (int) $q->firstpost, (int) $this->alice->id, 'More', (int) FORMAT_MARKDOWN);
        $this->assertEquals(COMPLETION_COMPLETE, $completion->get_state('completionposts'));
        $this->assertEquals(COMPLETION_INCOMPLETE, $completion->get_state('completionaccepted'));

        $this->setUser($this->teacher);
        global $DB;
        api::toggle_accepted($DB->get_record('hiveforum_discussions', ['id' => $q->id]), $reply);
        $this->assertEquals(COMPLETION_COMPLETE, $completion->get_state('completionaccepted'));
        $this->assertArrayHasKey('completionposts', $completion->get_custom_rule_descriptions());

        // The course completion API sees it too.
        $info = new \completion_info($this->course);
        $this->assertEquals(COMPLETION_COMPLETE, $info->get_data($cm, false, (int) $this->alice->id)->completionstate);
    }

    public function test_report(): void {
        $forum = $this->forum();
        $d = $this->start($forum, $this->alice);
        $this->setUser($this->bob);
        $reply = api::add_post($forum, $d, (int) $d->firstpost, (int) $this->bob->id, 'Reply', (int) FORMAT_MARKDOWN);
        $this->setUser($this->alice);
        api::toggle_reaction($forum, $reply, (int) $this->alice->id, 'like');

        $report = new report($forum, 0, 30);
        $rows = $report->get_rows();
        $this->assertCount(3, $rows);
        $this->assertEquals(1, $rows[$this->alice->id]['discussions']);
        $this->assertEquals(1, $rows[$this->alice->id]['reactionsgiven']);
        $this->assertEquals(1, $rows[$this->bob->id]['replies']);
        $this->assertEquals(1, $rows[$this->bob->id]['reactionsreceived']);
        $this->assertEquals(0, $rows[$this->teacher->id]['posts']);
        $summary = $report->get_summary($rows);
        $this->assertEquals(1, $summary['discussions']);
        $this->assertEquals(1, $summary['replies']);
        $this->assertEquals(1, $summary['reactions']);
        $this->assertEquals(2, $summary['active']);
    }

    public function test_student_posting_setting(): void {
        $forum = $this->forum(['studentposting' => 'questions']);
        $this->setUser($this->alice);
        $fresh = forum::from_cmid($forum->get_cmid());
        $this->assertEquals(['question'], $fresh->get_allowed_post_types());
        try {
            api::create_discussion($fresh, (int) $this->alice->id, 'T', 'M', (int) FORMAT_MARKDOWN, false);
            $this->fail('Exception expected');
        } catch (\moodle_exception $e) {
            $this->assertEquals('posttypenotallowed', $e->errorcode);
        }
        $this->assertNotEmpty(api::create_discussion($fresh, (int) $this->alice->id, 'T', 'M', (int) FORMAT_MARKDOWN, true));

        $none = $this->forum(['studentposting' => 'none']);
        $this->assertFalse(forum::from_cmid($none->get_cmid())->can_start_discussion());
        $this->setUser($this->teacher);
        $this->assertTrue(forum::from_cmid($none->get_cmid())->can_start_discussion());
    }

    public function test_sorts_and_unanswered_filter(): void {
        global $DB;
        $forum = $this->forum();
        $busy = $this->start($forum, $this->alice, 'Busy', true);
        $this->waitForSecond();
        $quiet = $this->start($forum, $this->alice, 'Quiet', true);
        $this->setUser($this->bob);
        $reply = api::add_post($forum, $busy, (int) $busy->firstpost, (int) $this->bob->id, 'R', (int) FORMAT_MARKDOWN);
        $this->setUser($this->alice);
        api::toggle_reaction($forum, $reply, (int) $this->alice->id, 'like');
        $this->setUser($this->teacher);
        api::toggle_reaction(
            $forum,
            $DB->get_record('hiveforum_posts', ['id' => $quiet->firstpost]),
            (int) $this->teacher->id,
            'love'
        );

        $order = fn(string $sort) => array_map(
            fn($d) => (int) $d->id,
            api::get_discussions($forum, (int) $this->teacher->id, 'all', '', '', $sort)['discussions']
        );
        $this->assertEquals([(int) $busy->id, (int) $quiet->id], $order('replies'));
        $this->assertEquals([(int) $busy->id, (int) $quiet->id], $order('likes'));
        $this->assertEquals([(int) $quiet->id, (int) $busy->id], $order('newest'));

        $unanswered = api::get_discussions($forum, (int) $this->teacher->id, 'unanswered')['discussions'];
        $this->assertEquals([(int) $quiet->id], array_map(fn($d) => (int) $d->id, $unanswered));
        $this->assertEquals(1, api::get_filter_counts($forum, (int) $this->teacher->id)['unanswered']);
    }

    public function test_notification_content(): void {
        global $CFG, $DB;
        make_writable_directory($CFG->dataroot . '/lang/fr');
        file_put_contents(
            $CFG->dataroot . '/lang/fr/langconfig.php',
            "<?php\n\$string['thislanguage'] = 'Français';\n\$string['parentlanguage'] = '';\n"
        );
        get_string_manager()->reset_caches();
        $DB->set_field('user', 'lang', 'fr', ['id' => $this->bob->id]);

        $forum = $this->forum(['name' => 'Q & A', 'subscriptionmode' => subscriptions::FORCED]);
        $this->setUser($this->alice);
        $d = api::create_discussion(
            forum::from_cmid($forum->get_cmid()),
            (int) $this->alice->id,
            'Rock & Roll',
            '<p><img src="@@PLUGINFILE@@/a.png" alt="a"></p>',
            FORMAT_HTML,
            false
        );
        $sink = $this->redirectMessages();
        $this->runAdhocTasks();
        $message = null;
        foreach ($sink->get_messages() as $candidate) {
            if ((int) $candidate->useridto === (int) $this->bob->id) {
                $message = $candidate;
            }
        }
        $this->assertNotNull($message);

        // Written in the language of bob, and the language of the task is restored.
        $a = (object) ['author' => fullname($this->alice), 'discussion' => 'Rock & Roll', 'forum' => 'Q & A'];
        $manager = get_string_manager();
        $expected = $manager->get_string('notifynewdiscussionsubject', 'hiveforum', $a, 'fr');
        $this->assertNotEquals($manager->get_string('notifynewdiscussionsubject', 'hiveforum', $a, 'en'), $expected);
        $this->assertEquals($expected, $message->subject);
        $this->assertEquals('en', current_language());

        // Plain text in the subject, escaped in the HTML version.
        $this->assertStringContainsString('Rock & Roll', $message->subject);
        $this->assertStringContainsString('Rock &amp; Roll', $message->fullmessagehtml);
        $this->assertStringNotContainsString('&amp;amp;', $message->fullmessagehtml);

        // Images open without a session, with the key of the recipient.
        $key = get_user_key('core_files', $this->bob->id);
        $this->assertStringContainsString(
            "/tokenpluginfile.php/$key/{$forum->context->id}/mod_hiveforum/post/{$d->firstpost}/a.png",
            $message->fullmessagehtml
        );
        $this->assertStringNotContainsString('@@PLUGINFILE@@', $message->fullmessagehtml);
    }

    public function test_mentions_in_full_editor(): void {
        $id = (int) $this->bob->id;
        $name = s(fullname($this->bob));
        $message = "<p>Hi @[$name](user:$id)!</p>";

        $shown = mentions::to_editor($message, (int) $this->course->id);
        $this->assertStringNotContainsString("(user:$id)", $shown);
        $this->assertStringContainsString('hf-mention', $shown);
        $this->assertEquals($message, mentions::from_editor($shown));

        // The editor may reorder the attributes. Other links are left alone.
        $url = "https://example.com/user/view.php?course=2&amp;id=$id";
        $this->assertEquals("@[Bob](user:$id)", mentions::from_editor("<a href=\"$url\" class=\"hf-mention\">@Bob</a>"));
        $link = "<a href=\"$url\">@Bob</a>";
        $this->assertEquals($link, mentions::from_editor($link));
    }

    public function test_mentions_in_code_and_links_are_plain_text(): void {
        $id = (int) $this->bob->id;
        $name = fullname($this->bob);
        $token = "@[$name](user:$id)";
        $format = fn(string $message, int $format): string => mentions::format(
            $message,
            $format,
            (int) $this->course->id,
            ['context' => \context_course::instance($this->course->id)]
        );

        $html = $format("Hi $token and `$token`\n\n```\n$token\n```\n\n**$token**", (int) FORMAT_MARKDOWN);
        $this->assertEquals(2, substr_count($html, '<a class="hf-mention"'));
        $this->assertMatchesRegularExpression('~<code>@' . preg_quote(s($name), '~') . '</code>~', $html);
        $this->assertStringNotContainsString('&lt;a', $html);
        $this->assertStringNotContainsString('hfmention', $html);
        $this->assertStringNotContainsString('(user:', $html);

        // Neither in an attribute, nor inside another link.
        $html = $format("<p title=\"$token\"><a href=\"https://example.com\">$token</a></p>", (int) FORMAT_HTML);
        $this->assertStringNotContainsString('hf-mention', $html);
        $this->assertStringContainsString('>@' . s($name) . '</a>', $html);

        // The name of somebody else is not linked, and cannot inject anything.
        $html = $format("@[Head teacher](user:$id) @[<img src=x onerror=alert(1)>](user:$id)", (int) FORMAT_MARKDOWN);
        $this->assertStringNotContainsString('hf-mention', $html);
        $this->assertStringNotContainsString('<img', $html);
    }

    public function test_unreadable_messages_are_refused_and_never_break_a_page(): void {
        global $DB;
        $forum = $this->forum();
        $this->setUser($this->alice);
        $d = $this->start($forum, $this->alice);
        $quotes = str_repeat('> ', 2500);

        $refused = [
            'errormessageformat' => ['hello', 99],
            'errormessagenesting' => [$quotes, (int) FORMAT_MARKDOWN],
        ];
        foreach ($refused as $errorcode => [$message, $format]) {
            try {
                api::add_post($forum, $d, 0, (int) $this->alice->id, $message, $format);
                $this->fail("Accepted: $errorcode");
            } catch (\moodle_exception $e) {
                $this->assertEquals($errorcode, $e->errorcode);
            }
        }
        foreach (['mot ' . str_repeat('<a', 51), str_repeat('<div>', 51), '`' . str_repeat('<div></p>', 51) . '`'] as $message) {
            $this->assertTrue(content::is_too_nested($message, (int) FORMAT_MARKDOWN), $message);
        }
        $indented = fn(int $levels): string => implode("\n", array_map(
            fn($i) => str_repeat('  ', $i) . '- a',
            range(0, $levels - 1)
        ));
        $this->assertTrue(content::is_too_nested($indented(52), (int) FORMAT_MARKDOWN));
        $accepted = [
            $indented(50),
            str_repeat("- a\n  - b\n", 100),
            str_repeat('> ', 50) . 'quote',
            str_repeat('<p>a<br>b<img src="x"></p>', 60),
            str_repeat('<https://example.com> List<String>', 30),
            "```\n" . str_repeat('<div>', 60) . "\n```",
        ];
        foreach ($accepted as $message) {
            $this->assertFalse(content::is_too_nested($message, (int) FORMAT_MARKDOWN), $message);
        }

        // Messages saved before these checks: replaced by a placeholder, and still removable.
        foreach ([['hello', 99], [$quotes, FORMAT_MARKDOWN]] as [$message, $format]) {
            $DB->set_field('hiveforum_posts', 'message', $message, ['id' => $d->firstpost]);
            $DB->set_field('hiveforum_posts', 'messageformat', $format, ['id' => $d->firstpost]);
            $exporter = new exporter($forum);
            $posts = $exporter->posts($d, api::get_posts($d, (int) $this->alice->id));
            $this->assertStringContainsString('[Unreadable message]', $posts[0]['message']);
            $this->assertEquals('[Unreadable message]', exporter::excerpt($message, (int) $format));
        }
    }

    public function test_limits_count_edits_and_deleted_posts(): void {
        global $DB;
        set_config('maxpostsperminute', 2, 'mod_hiveforum');
        $forum = $this->forum();
        $this->setUser($this->alice);
        $d = $this->start($forum, $this->teacher);

        foreach (['one', 'two'] as $message) {
            $post = api::add_post($forum, $d, 0, (int) $this->alice->id, $message, FORMAT_MARKDOWN);
            api::delete_post($forum, $d, $post);
        }
        $this->assertNotEquals('', antispam::get_rate_error($forum, (int) $this->alice->id));

        // Mentions added by successive edits share the limit of the post.
        $mentions = [];
        for ($i = 0; $i <= mentions::MAX_PER_POST; $i++) {
            $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
            $mentions[] = "@[x](user:{$user->id})";
        }
        $post = api::add_post($forum, $d, 0, (int) $this->alice->id, $mentions[0], FORMAT_MARKDOWN);
        api::update_post($forum, $d, $post, implode(' ', array_slice($mentions, 1)));
        api::update_post($forum, $d, $post, implode(' ', $mentions));
        $this->assertEquals(mentions::MAX_PER_POST, $DB->count_records('hiveforum_mentions', ['postid' => $post->id]));
    }

    public function test_get_followed_matches_is_following(): void {
        foreach ([subscriptions::OPTIONAL, subscriptions::FORCED, subscriptions::AUTO, subscriptions::DISABLED] as $mode) {
            $forum = $this->forum(['subscriptionmode' => $mode]);
            $ids = [];
            foreach ([$this->alice, $this->bob, $this->teacher] as $author) {
                $ids[] = (int) $this->start($forum, $author)->id;
            }
            $userids = array_map(fn($u) => (int) $u->id, [$this->alice, $this->bob, $this->teacher]);
            if (in_array($mode, [subscriptions::OPTIONAL, subscriptions::AUTO], true)) {
                subscriptions::set_forum_subscription($forum, $userids[0], $mode === subscriptions::OPTIONAL);
            }
            subscriptions::set_following($forum, $ids[1], $userids[0], false);
            subscriptions::set_following($forum, $ids[0], $userids[1], false);

            $followed = subscriptions::get_followed($forum, $ids, $userids);
            foreach ($userids as $userid) {
                $expected = array_filter($ids, fn($id) => subscriptions::is_following($forum, $id, $userid));
                $this->assertEquals(array_values($expected), $followed[$userid], "Mode $mode");
            }
        }
    }
}
