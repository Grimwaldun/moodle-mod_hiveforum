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

namespace mod_hiveforum\task;

use core\url;
use mod_hiveforum\local\forum;
use mod_hiveforum\local\notifier;
use mod_hiveforum\local\subscriptions;

/**
 * Daily digest: one message per user summarising the new posts in the discussions they follow,
 * for the users who chose "daily digest" in a forum.
 *
 * The window covers everything posted since the previous run, whatever the schedule configured by
 * the administrator. The end of the window is saved only once the digests are sent, so a run that
 * dies half-way loses nothing (the next run covers the same period again). Each digest is written
 * in the recipient's language.
 *
 * @package    mod_hiveforum
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_digests extends \core\task\scheduled_task {
    /** @var int Maximum number of posts listed per discussion. */
    private const MAX_POSTS_PER_DISCUSSION = 5;

    /** @var array<int, string> Excerpts of the posts of this run: the same for every recipient. */
    private array $excerpts = [];

    /** @var array<int, \stdClass|false> Users loaded during this run. */
    private array $users = [];

    /**
     * Name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('taskdigests', 'hiveforum');
    }

    /**
     * Execute.
     */
    public function execute() {
        global $DB;

        $this->excerpts = $this->users = [];
        $now = \core\di::get(\core\clock::class)->time();
        $since = (int) get_config('mod_hiveforum', 'digestlastrun') ?: $now - DAYSECS;

        if (!get_config('mod_hiveforum', 'enablenotifications')) {
            set_config('digestlastrun', $now, 'mod_hiveforum');
            return;
        }

        $prefs = $DB->get_records('hiveforum_digests', ['digest' => 1], 'hiveforum, userid', 'id, hiveforum, userid');
        $byforum = [];
        foreach ($prefs as $pref) {
            $byforum[(int) $pref->hiveforum][] = (int) $pref->userid;
        }

        // First collect what each user should receive, then write each digest in the user's language.
        $pending = []; // User id => list of [forum, discussion, posts].
        foreach ($byforum as $forumid => $userids) {
            try {
                $forum = forum::from_instance_id($forumid);
            } catch (\moodle_exception $e) {
                continue;
            }
            if (!subscriptions::notifications_enabled($forum)) {
                continue;
            }
            $posts = $DB->get_records_sql(
                "SELECT p.*
                   FROM {hiveforum_posts} p
                   JOIN {hiveforum_discussions} d ON d.id = p.discussion
                  WHERE d.hiveforum = :forumid AND p.timecreated > :since AND p.timecreated <= :now
               ORDER BY p.discussion, p.timecreated",
                ['forumid' => $forumid, 'since' => $since, 'now' => $now]
            );
            if (!$posts) {
                continue;
            }
            $bydiscussion = [];
            foreach ($posts as $post) {
                $bydiscussion[(int) $post->discussion][] = $post;
            }
            $discussions = $DB->get_records_list('hiveforum_discussions', 'id', array_keys($bydiscussion));
            $followed = subscriptions::get_followed($forum, array_map('intval', array_keys($discussions)), $userids);

            foreach ($userids as $userid) {
                if (!$followed[$userid] || !notifier::can_receive_from_forum($forum, $this->get_user($userid))) {
                    continue;
                }
                foreach ($followed[$userid] as $discussionid) {
                    if (!$forum->can_see_discussion($discussions[$discussionid], $userid)) {
                        continue;
                    }
                    $others = array_filter($bydiscussion[$discussionid], fn($p) => (int) $p->userid !== $userid);
                    if ($others) {
                        $pending[$userid][] = [$forum, $discussions[$discussionid], array_values($others)];
                    }
                }
            }
        }

        foreach ($pending as $userid => $items) {
            try {
                $this->send_digest($this->get_user($userid), $items);
            } catch (\Throwable $e) {
                // One failing recipient must not block the others.
                mtrace("  Digest for user {$userid} failed: " . $e->getMessage());
            }
        }

        // Only now: if the task dies before this point, the next run covers the same period again.
        set_config('digestlastrun', $now, 'mod_hiveforum');
    }

    /**
     * User record, loaded once per run.
     *
     * @param int $userid
     * @return \stdClass|false
     */
    private function get_user(int $userid) {
        return $this->users[$userid] ??= \core_user::get_user($userid);
    }

    /**
     * Write and send the digest of one user, in that user's language.
     *
     * @param \stdClass $user
     * @param array $items list of [forum, discussion, posts]
     */
    private function send_digest(\stdClass $user, array $items): void {
        global $CFG, $OUTPUT;

        \core\cron::setup_user($user);
        $previouslang = force_current_language($user->lang ?: $CFG->lang);
        try {
            $byforum = [];
            foreach ($items as [$forum, $discussion, $posts]) {
                $byforum[$forum->get_cmid()]['forum'] = $forum;
                $byforum[$forum->get_cmid()]['sections'][] = $this->discussion_section($forum, $discussion, $posts);
            }
            $html = $text = [];
            $count = 0;
            foreach ($byforum as ['forum' => $forum, 'sections' => $sections]) {
                $name = format_string($forum->instance->name, true, ['context' => $forum->context, 'escape' => false]);
                $html[] = ['name' => $name, 'discussions' => array_column($sections, 'html')];
                $text[] = "== $name ==\n\n" . implode("\n", array_column($sections, 'text'));
                $count += array_sum(array_column($sections, 'count'));
            }

            $msg = new \core\message\message();
            $msg->component = 'mod_hiveforum';
            $msg->name = 'digest';
            $msg->userfrom = \core_user::get_noreply_user();
            $msg->userto = $user;
            $msg->subject = get_string('digestsubject', 'hiveforum', $count);
            $msg->fullmessage = implode("\n\n", $text);
            $msg->fullmessageformat = FORMAT_PLAIN;
            $msg->fullmessagehtml = $OUTPUT->render_from_template('mod_hiveforum/email_digest', ['forums' => $html]);
            $msg->smallmessage = $msg->subject;
            $msg->notification = 1;
            message_send($msg);
            mtrace("  Digest sent to user {$user->id} ({$count} posts).");
        } finally {
            force_current_language($previouslang);
            \core\cron::setup_user();
        }
    }

    /**
     * Digest section of one discussion.
     *
     * @param forum $forum
     * @param \stdClass $discussion
     * @param \stdClass[] $posts
     * @return array{html: array, text: string, count: int} "html" is the template context of the section
     */
    private function discussion_section(forum $forum, \stdClass $discussion, array $posts): array {
        $name = format_string($discussion->name, true, ['context' => $forum->context, 'escape' => false]);
        $url = (new url('/mod/hiveforum/discuss.php', ['d' => $discussion->id]))->out(false);
        $html = ['name' => $name, 'url' => $url, 'posts' => [], 'more' => null];
        $text = "* $name ($url)\n";
        foreach (array_slice($posts, 0, self::MAX_POSTS_PER_DISCUSSION) as $post) {
            $author = $this->get_user((int) $post->userid);
            $excerpt = $this->excerpts[$post->id] ??= \mod_hiveforum\local\exporter::excerpt(
                $post->message,
                (int) $post->messageformat,
                160,
                $forum->context
            );
            $who = $author ? fullname($author) : '';
            $html['posts'][] = ['author' => $who, 'excerpt' => $excerpt];
            $text .= "  - $who : $excerpt\n";
        }
        if (count($posts) > self::MAX_POSTS_PER_DISCUSSION) {
            $more = get_string('digestmore', 'hiveforum', count($posts) - self::MAX_POSTS_PER_DISCUSSION);
            $html['more'] = $more;
            $text .= "  $more\n";
        }
        return ['html' => $html, 'text' => $text, 'count' => count($posts)];
    }
}
