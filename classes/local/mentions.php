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
 * User mentions in posts.
 *
 * A mention is stored in the message as a token "@[Display name](user:123)" (inserted by the
 * composer's autocomplete). It is turned into a profile link when the post is displayed, and the
 * mentioned users are notified once (table hiveforum_mentions), provided they can see the post.
 *
 * @package    mod_hiveforum
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mentions {
    /** @var string Token pattern: name in group 1, user id in group 2. */
    public const PATTERN = '/@\[([^\]\r\n]{1,100})\]\(user:(\d{1,10})\)/u';

    /** @var int Maximum number of users notified for one post. */
    public const MAX_PER_POST = 20;

    /**
     * Mentioned user ids, in order of appearance.
     *
     * @param string $message
     * @return int[]
     */
    public static function extract_userids(string $message): array {
        preg_match_all(self::PATTERN, $message, $matches);
        return array_values(array_unique(array_map('intval', $matches[2])));
    }

    /**
     * Accepted display names of the users mentioned in some messages.
     *
     * @param string[] $messages
     * @param array $known user id => names, names already loaded, not fetched again
     * @return array<int, string[]> user id => names (empty when the user does not exist)
     */
    public static function get_names(array $messages, array $known = []): array {
        global $DB;
        $ids = array_diff(array_merge([], ...array_values(array_map(self::extract_userids(...), $messages))), array_keys($known));
        if (!$ids) {
            return [];
        }
        $names = array_fill_keys($ids, []);
        $fields = 'id, ' . implode(', ', \core_user\fields::get_name_fields());
        [$insql, $params] = $DB->get_in_or_equal(array_values(array_unique($ids)));
        foreach ($DB->get_records_select('user', "deleted = 0 AND id $insql", $params, '', $fields) as $user) {
            // What the author saw in the list depends on their right to view full names.
            $names[(int) $user->id] = [self::token_name(fullname($user)), self::token_name(fullname($user, true))];
        }
        return $names;
    }

    /**
     * Name as stored in a token: brackets, parentheses and line breaks removed (see Mentions.tsx).
     *
     * @param string $fullname
     * @return string
     */
    private static function token_name(string $fullname): string {
        return trim(preg_replace('/[\[\]()\r\n]/', '', $fullname));
    }

    /**
     * Format a message (format_text) and turn its mentions into profile links.
     *
     * Tokens are swapped for neutral words during the formatting, then replaced in the resulting HTML:
     * a mention written in a code block, a link or an attribute stays plain text.
     *
     * The name comes from the message, so it is only linked when it is really the name of that user:
     * nobody can show "@Head teacher" with a link to somebody else. Otherwise it stays plain text.
     *
     * @param string $message
     * @param int $format
     * @param int $courseid
     * @param array $options options of format_text()
     * @param array|null $names user id => names, result of get_names(), loaded when null
     * @return string HTML
     */
    public static function format(string $message, int $format, int $courseid, array $options, ?array $names = null): string {
        $names ??= self::get_names([$message]);
        $marker = 'hfmention' . bin2hex(random_bytes(8)) . 'n';
        $found = [];
        $message = preg_replace_callback(self::PATTERN, function (array $m) use (&$found, $marker): string {
            $found[] = [self::decode_name($m[1]), (int) $m[2]];
            return $marker . (count($found) - 1) . 'z';
        }, $message);
        $html = content::to_html($message, $format, $options);
        if ($html === null) {
            global $OUTPUT;
            return $OUTPUT->render_from_template('mod_hiveforum/unreadable_content', []);
        }
        if (!$found) {
            return $html;
        }

        $depth = 0; // Number of open elements in which a link is not wanted.
        $parts = preg_split('~(<[^>]*>)~', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $i => $part) {
            $istag = $i % 2 === 1;
            if ($istag && preg_match('~^<(/?)(?:a|code|pre)\b~i', $part, $tag)) {
                $depth = max(0, $depth + ($tag[1] === '' ? 1 : -1));
            }
            $parts[$i] = preg_replace_callback(
                "~{$marker}(\d+)z~",
                function (array $m) use ($found, $names, $courseid, $istag, $depth): string {
                    [$name, $userid] = $found[(int) $m[1]];
                    return $istag || $depth ? s('@' . $name) : self::link($name, $userid, $courseid, $names);
                },
                $part
            );
        }
        return implode('', $parts);
    }

    /**
     * Name of a token as plain text (the rich text editor encodes "&").
     *
     * @param string $name
     * @return string
     */
    private static function decode_name(string $name): string {
        return html_entity_decode(trim($name), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Link to the profile of a mentioned user, or only the name when it is not the name of that user.
     *
     * @param string $name plain text
     * @param int $userid
     * @param int $courseid
     * @param array $names user id => names
     * @return string HTML
     */
    private static function link(string $name, int $userid, int $courseid, array $names): string {
        global $OUTPUT;
        if (!in_array($name, $names[$userid] ?? [], true)) {
            return s('@' . $name);
        }
        $href = (new url('/user/view.php', ['id' => $userid, 'course' => $courseid]))->out(false);
        // Trimmed: the link sits in the middle of a sentence.
        return trim($OUTPUT->render_from_template('mod_hiveforum/mention', ['url' => $href, 'name' => $name]));
    }

    /**
     * Prepare an HTML message for the rich text editor: mentions are shown as links, not as tokens.
     *
     * @param string $message
     * @param int $courseid
     * @return string
     */
    public static function to_editor(string $message, int $courseid): string {
        $names = self::get_names([$message]);
        return preg_replace_callback(
            self::PATTERN,
            fn(array $m): string => self::link(self::decode_name($m[1]), (int) $m[2], $courseid, $names),
            $message
        );
    }

    /**
     * Change the user ids of the mentions (restored courses).
     *
     * @param string $message
     * @param callable $map old user id => new user id, 0 when the user is unknown
     * @return string
     */
    public static function map_userids(string $message, callable $map): string {
        return preg_replace_callback(
            self::PATTERN,
            fn(array $m): string => "@[{$m[1]}](user:" . (int) $map((int) $m[2]) . ')',
            $message
        );
    }

    /**
     * Turn the mention links of the rich text editor back into tokens (reverse of to_editor()).
     *
     * @param string $html
     * @return string
     */
    public static function from_editor(string $html): string {
        return preg_replace_callback('~<a\b([^>]*)>@([^<\[\]\r\n]{1,100})</a>~iu', function (array $m): string {
            $ismention = preg_match('~\bclass="[^"]*\bhf-mention\b[^"]*"~i', $m[1])
                && preg_match('~\bhref="[^"]*/user/view\.php\?(?:[^"]*?(?:&amp;|&))?id=(\d{1,10})\b[^"]*"~i', $m[1], $id);
            return $ismention ? "@[{$m[2]}](user:{$id[1]})" : $m[0];
        }, $html) ?? $html;
    }

    /**
     * Remove the names of some users from the mentions of a message (privacy requests).
     *
     * @param string $message
     * @param int[] $userids
     * @param string $label text written instead of the mention
     * @return string
     */
    public static function forget(string $message, array $userids, string $label): string {
        $userids = array_flip(array_map('intval', $userids));
        return preg_replace_callback(
            self::PATTERN,
            fn(array $m): string => isset($userids[(int) $m[2]]) ? $label : $m[0],
            $message
        );
    }

    /**
     * Replace mention tokens by "@Name" (plain text contexts: excerpts, e-mail subjects).
     *
     * @param string $message
     * @return string
     */
    public static function to_text(string $message): string {
        return preg_replace(self::PATTERN, '@$1', $message);
    }

    /**
     * Record the new mentions of a post and queue their notification.
     *
     * Users who cannot see the discussion (capability, enrolment, group) are ignored, so a mention
     * never leaks a post to someone who should not read it.
     *
     * @param forum $forum
     * @param stdClass $discussion
     * @param stdClass $post
     * @return int[] ids of the users newly mentioned
     */
    public static function process(forum $forum, stdClass $discussion, stdClass $post): array {
        global $DB;

        $ids = array_values(array_diff(self::extract_userids($post->message), [(int) $post->userid]));
        if (!$ids) {
            return [];
        }
        $already = $DB->get_fieldset_select('hiveforum_mentions', 'userid', 'postid = ?', [$post->id]);
        $ids = array_values(array_diff($ids, array_map('intval', $already)));
        // The limit applies to the post, whatever the number of edits.
        $remaining = self::MAX_PER_POST - count($already);
        if (!$ids || $remaining <= 0) {
            return [];
        }

        $allowed = array_flip(subscriptions::get_potential_subscribers($forum));
        $new = [];
        foreach ($ids as $userid) {
            if (isset($allowed[$userid]) && $forum->can_see_discussion($discussion, $userid)) {
                $DB->insert_record('hiveforum_mentions', ['postid' => $post->id, 'userid' => $userid, 'timecreated' => time()]);
                $new[] = $userid;
                if (count($new) >= $remaining) {
                    break;
                }
            }
        }

        if ($new && subscriptions::notifications_enabled($forum)) {
            $task = new \mod_hiveforum\task\notify_mentions();
            $task->set_custom_data(['postid' => (int) $post->id, 'userids' => $new]);
            \core\task\manager::queue_adhoc_task($task);
        }
        return $new;
    }

    /**
     * Users that can be mentioned in a discussion (or in a new one), matching a query.
     *
     * @param forum $forum
     * @param stdClass|null $discussion null for a new discussion (current active group applies)
     * @param string $query part of the name
     * @param int $limit
     * @return stdClass[] user records (picture fields)
     */
    public static function search(forum $forum, ?stdClass $discussion, string $query, int $limit = 8): array {
        global $DB, $USER;

        $query = trim($query);
        [$esql, $params] = get_enrolled_sql($forum->context, 'mod/hiveforum:view', 0, true);
        $fullname = $DB->sql_fullname('u.firstname', 'u.lastname');
        $where = 'u.deleted = 0 AND u.id <> :me';
        $params['me'] = $USER->id;
        if ($query !== '') {
            $where .= ' AND (' . $DB->sql_like($fullname, ':q1', false, false)
                . ' OR ' . $DB->sql_like('u.lastname', ':q2', false, false) . ')';
            $params['q1'] = '%' . $DB->sql_like_escape($query) . '%';
            $params['q2'] = $DB->sql_like_escape($query) . '%';
        }
        if ($forum->get_groupmode() === SEPARATEGROUPS && !$forum->can_access_all_groups()) {
            // A discussion open to all must not reveal who is in the other groups.
            [$groupsql, $groupparams] = self::known_people_sql($forum, $discussion);
            $where .= " AND $groupsql";
            $params += $groupparams;
        }
        $fields = implode(', ', array_map(fn($f) => "u.$f", \core_user\fields::get_picture_fields()));
        $sql = "SELECT $fields
                  FROM {user} u
                  JOIN ($esql) je ON je.id = u.id
                 WHERE $where
              ORDER BY u.firstname, u.lastname, u.id";
        // Fetch a few more than needed: some may be filtered out by the group rules.
        $candidates = $DB->get_records_sql($sql, $params, 0, $limit * 4);

        $target = $discussion ?? (object) ['groupid' => $forum->resolve_active_group()];
        $result = [];
        foreach ($candidates as $user) {
            if ($forum->can_see_discussion($target, (int) $user->id)) {
                $result[] = $user;
            }
            if (count($result) >= $limit) {
                break;
            }
        }
        return $result;
    }

    /**
     * SQL restricting users (alias u) to those the current user may know with separate groups:
     * members of their groups, staff, and people who already wrote in the discussion.
     *
     * @param forum $forum
     * @param stdClass|null $discussion
     * @return array{0: string, 1: array}
     */
    private static function known_people_sql(forum $forum, ?stdClass $discussion): array {
        global $DB, $USER;

        $staff = [];
        foreach (['mod/hiveforum:moderate', 'moodle/site:accessallgroups'] as $capability) {
            $staff += get_users_by_capability($forum->context, $capability, 'u.id');
        }
        $conditions = [];
        $params = [];
        if ($staff) {
            [$insql, $inparams] = $DB->get_in_or_equal(array_keys($staff), SQL_PARAMS_NAMED, 'staff');
            $conditions[] = "u.id $insql";
            $params += $inparams;
        }
        if ($groupids = $forum->get_user_groupids((int) $USER->id)) {
            [$insql, $inparams] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED, 'grp');
            $conditions[] = "u.id IN (SELECT gm.userid FROM {groups_members} gm WHERE gm.groupid $insql)";
            $params += $inparams;
        }
        if ($discussion) {
            $conditions[] = 'u.id IN (SELECT kp.userid FROM {hiveforum_posts} kp WHERE kp.discussion = :knowndiscussion)';
            $params['knowndiscussion'] = $discussion->id;
        }
        return [$conditions ? '(' . implode(' OR ', $conditions) . ')' : '1 = 0', $params];
    }
}
