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

use core_text;

/**
 * Limits set by the administrator: posts per minute and length of a message.
 *
 * They apply to what people write (web services and forms). Moderators are not limited.
 *
 * @package    mod_hiveforum
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class antispam {
    /** @var int Default number of posts per minute. */
    public const DEFAULT_POSTS = 5;

    /** @var int Default length of a message, in characters. */
    public const DEFAULT_LENGTH = 20000;

    /**
     * Value of a limit.
     *
     * @param string $name setting name
     * @param int $default used until the setting is saved
     * @return int 0 for no limit
     */
    private static function get_limit(string $name, int $default): int {
        $value = get_config('mod_hiveforum', $name);
        return $value === false ? $default : max(0, (int) $value);
    }

    /**
     * Has the user reached the number of posts per minute (all Hiveforum activities of the site)?
     *
     * @param forum $forum
     * @param int $userid
     * @return string error message, empty when the user can post
     */
    public static function get_rate_error(forum $forum, int $userid): string {
        global $DB;
        $max = self::get_limit('maxpostsperminute', self::DEFAULT_POSTS);
        if (!$max || has_capability('mod/hiveforum:moderate', $forum->context, $userid)) {
            return '';
        }
        $count = $DB->count_records_select(
            'hiveforum_posts',
            'userid = :userid AND timecreated > :since',
            ['userid' => $userid, 'since' => time() - MINSECS]
        );
        $count = max($count, count(self::get_recent_posts($userid)));
        return $count >= $max ? get_string('errortoomanyposts', 'hiveforum', $max) : '';
    }

    /**
     * Remember a publication: deleting the post afterwards does not give the right to publish another one.
     *
     * @param int $userid
     */
    public static function record_post(int $userid): void {
        $times = self::get_recent_posts($userid);
        $times[] = time();
        \cache::make('mod_hiveforum', 'recentposts')->set($userid, $times);
    }

    /**
     * Publication times of a user during the last minute.
     *
     * @param int $userid
     * @return int[]
     */
    private static function get_recent_posts(int $userid): array {
        $since = time() - MINSECS;
        $times = \cache::make('mod_hiveforum', 'recentposts')->get($userid) ?: [];
        return array_values(array_filter($times, fn($time) => $time > $since));
    }

    /**
     * Is a message too long?
     *
     * @param forum $forum
     * @param int $userid
     * @param string $message
     * @param string $previous current message when it is being edited: it can always be shortened
     * @return string error message, empty when the length is accepted
     */
    public static function get_length_error(forum $forum, int $userid, string $message, string $previous = ''): string {
        $max = self::get_limit('maxmessagelength', self::DEFAULT_LENGTH);
        $length = core_text::strlen($message);
        if (
            !$max || $length <= max($max, core_text::strlen($previous))
                || has_capability('mod/hiveforum:moderate', $forum->context, $userid)
        ) {
            return '';
        }
        return get_string('errormessagetoolong', 'hiveforum', (object) ['length' => $length, 'max' => $max]);
    }

    /**
     * Throw an error when the user cannot send a new message now.
     *
     * @param forum $forum
     * @param int $userid
     * @param string $message
     */
    public static function require_new_post(forum $forum, int $userid, string $message): void {
        self::require_length($forum, $userid, $message);
        if (self::get_rate_error($forum, $userid) !== '') {
            throw new \moodle_exception(
                'errortoomanyposts',
                'hiveforum',
                '',
                self::get_limit('maxpostsperminute', self::DEFAULT_POSTS)
            );
        }
    }

    /**
     * Throw an error when a message is too long.
     *
     * @param forum $forum
     * @param int $userid
     * @param string $message
     * @param string $previous current message when it is being edited
     */
    public static function require_length(forum $forum, int $userid, string $message, string $previous = ''): void {
        if (self::get_length_error($forum, $userid, $message, $previous) !== '') {
            throw new \moodle_exception('errormessagetoolong', 'hiveforum', '', (object) [
                'length' => core_text::strlen($message),
                'max' => self::get_limit('maxmessagelength', self::DEFAULT_LENGTH),
            ]);
        }
    }
}
