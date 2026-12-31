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

use core\url;
use stdClass;

/**
 * Builds and sends the notifications of the forum.
 *
 * Every recipient is re-checked at send time (account active, activity visible to them,
 * view capability, group), so a notification never reveals a post to someone who could not read it.
 *
 * @package    mod_hiveforum
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class notifier {
    /**
     * Can this user receive a notification about this discussion?
     *
     * @param forum $forum
     * @param stdClass $discussion
     * @param stdClass|false $user
     * @return bool
     */
    public static function can_receive(forum $forum, stdClass $discussion, $user): bool {
        return self::can_receive_from_forum($forum, $user) && $forum->can_see_discussion($discussion, (int) $user->id);
    }

    /**
     * Part of can_receive() that does not depend on the discussion.
     *
     * @param forum $forum
     * @param stdClass|false|null $user full user record
     * @return bool
     */
    public static function can_receive_from_forum(forum $forum, $user): bool {
        if (!$user || !empty($user->deleted) || !empty($user->suspended) || isguestuser($user)) {
            return false;
        }
        $cm = get_fast_modinfo($forum->course, $user->id)->get_cm($forum->get_cmid());
        return $cm->uservisible && has_capability('mod/hiveforum:view', $forum->context, $user);
    }

    /**
     * Send one notification about a post, written in the language of the recipient.
     *
     * @param forum $forum
     * @param stdClass $discussion
     * @param stdClass $post
     * @param stdClass $author
     * @param stdClass $user recipient
     * @param string $kind 'reply', 'discussion' or 'mention'
     */
    public static function send_post(
        forum $forum,
        stdClass $discussion,
        stdClass $post,
        stdClass $author,
        stdClass $user,
        string $kind
    ): void {
        global $CFG;

        $previouslang = force_current_language($user->lang ?: $CFG->lang);
        try {
            message_send(self::build_message($forum, $discussion, $post, $author, $user, $kind));
        } finally {
            force_current_language($previouslang);
        }
    }

    /**
     * Write the notification, in the current language.
     *
     * @param forum $forum
     * @param stdClass $discussion
     * @param stdClass $post
     * @param stdClass $author
     * @param stdClass $user recipient
     * @param string $kind 'reply', 'discussion' or 'mention'
     * @return \core\message\message
     */
    private static function build_message(
        forum $forum,
        stdClass $discussion,
        stdClass $post,
        stdClass $author,
        stdClass $user,
        string $kind
    ): \core\message\message {
        global $OUTPUT;

        $url = new url('/mod/hiveforum/discuss.php', ['d' => $discussion->id], 'p' . $post->id);
        // Like in mod_forum, the images carry a token of the recipient: mail clients are not logged in.
        $message = file_rewrite_pluginfile_urls(
            $post->message,
            'pluginfile.php',
            $forum->context->id,
            'mod_hiveforum',
            'post',
            $post->id,
            ['includetoken' => (int) $user->id]
        );
        $html = mentions::format(
            $message,
            (int) $post->messageformat,
            (int) $forum->course->id,
            ['context' => $forum->context]
        );
        // Names are escaped in the HTML version only: subjects and texts are not HTML.
        $strings = fn(bool $escape): stdClass => (object) [
            'author' => $escape ? s(fullname($author)) : fullname($author),
            'discussion' => format_string($discussion->name, true, ['context' => $forum->context, 'escape' => $escape]),
            'forum' => format_string($forum->instance->name, true, ['context' => $forum->context, 'escape' => $escape]),
            'url' => $url->out(false),
        ];
        $a = $strings(false);
        $prefix = match ($kind) {
            'mention' => 'notifymention',
            'discussion' => 'notifynewdiscussion',
            default => 'notifynewreply',
        };

        $msg = new \core\message\message();
        $msg->component = 'mod_hiveforum';
        $msg->name = $kind === 'mention' ? 'mention' : 'newreply';
        $msg->userfrom = $author;
        $msg->userto = $user;
        $msg->courseid = $forum->course->id;
        $msg->subject = get_string($prefix . 'subject', 'hiveforum', $a);
        $msg->fullmessage = get_string($prefix . 'text', 'hiveforum', $a) . "\n\n" . html_to_text($html);
        $msg->fullmessageformat = FORMAT_PLAIN;
        $msg->fullmessagehtml = $OUTPUT->render_from_template('mod_hiveforum/email_post', [
            'intro' => get_string($prefix . 'html', 'hiveforum', $strings(true)),
            'content' => $html,
        ]);
        $msg->smallmessage = get_string($prefix . 'small', 'hiveforum', $a);
        $msg->notification = 1;
        $msg->contexturl = $url->out(false);
        $msg->contexturlname = $a->discussion;
        return $msg;
    }
}
