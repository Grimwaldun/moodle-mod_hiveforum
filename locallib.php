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
 * Legacy helper functions for mod_hiveforum.
 *
 * @package    mod_hiveforum
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Fetch discussion summaries for the list view, with unread state,
 * reaction counts and tags attached - shaped for the mustache template.
 *
 * @param int $hiveforumid
 * @param int $userid
 * @param string $filter all|unread|following
 * @param string $search
 * @return array of stdClass ready for template context
 */
function hiveforum_get_discussion_summaries($hiveforumid, $userid, $filter = 'all', $search = '') {
    global $DB;

    $params = ['hiveforumid' => $hiveforumid];
    $where = 'd.hiveforum = :hiveforumid';

    if ($search !== '') {
        $where .= ' AND ' . $DB->sql_like('d.name', ':search', false);
        $params['search'] = '%' . $DB->sql_like_escape($search) . '%';
    }

    $sql = "SELECT d.*, u.firstname, u.lastname,
                   (SELECT COUNT(*) FROM {hiveforum_posts} p WHERE p.discussion = d.id) AS replycount,
                   (SELECT MAX(p2.timecreated) FROM {hiveforum_posts} p2 WHERE p2.discussion = d.id) AS lastpost
              FROM {hiveforum_discussions} d
              JOIN {user} u ON u.id = d.userid
             WHERE $where
          ORDER BY d.pinned DESC, lastpost DESC, d.timecreated DESC";

    $records = $DB->get_records_sql($sql, $params);

    $summaries = [];
    foreach ($records as $d) {
        $isread = $DB->record_exists_select(
            'hiveforum_reads',
            'discussion = :discussion AND userid = :userid AND timeread >= :lastpost',
            ['discussion' => $d->id, 'userid' => $userid, 'lastpost' => $d->lastpost ?: $d->timecreated]
        );

        if ($filter === 'unread' && $isread) {
            continue;
        }

        $tags = $DB->get_fieldset_select('hiveforum_tags', 'tag', 'discussion = ?', [$d->id]);

        $reactioncounts = $DB->get_records_sql(
            "SELECT r.reactiontype, COUNT(*) AS cnt
               FROM {hiveforum_reactions} r
               JOIN {hiveforum_posts} p ON p.id = r.postid
              WHERE p.discussion = ?
           GROUP BY r.reactiontype",
            [$d->id]
        );

        $summary = new stdClass();
        $summary->id = $d->id;
        $summary->name = format_string($d->name);
        $summary->authorname = fullname($d);
        $summary->initials = hiveforum_initials($d->firstname, $d->lastname);
        $summary->pinned = (bool) $d->pinned;
        $summary->resolved = (bool) $d->resolved;
        $summary->isquestion = ($d->posttype === 'question');
        $summary->replycount = (int) $d->replycount;
        $summary->timeago = format_time(time() - $d->timecreated);
        $summary->unread = !$isread;
        $summary->tags = array_values($tags);
        $summary->reactions = array_map(function ($type, $cnt) {
            return ['type' => $type, 'count' => $cnt];
        }, array_keys((array) $reactioncounts), array_column((array) $reactioncounts, 'cnt'));

        $summaries[] = $summary;
    }

    return $summaries;
}

/**
 * Build the initials shown in a user's avatar.
 *
 * @param string $firstname
 * @param string $lastname
 * @return string upper-cased initials
 */
function hiveforum_initials($firstname, $lastname) {
    $a = mb_substr($firstname, 0, 1);
    $b = mb_substr($lastname, 0, 1);
    return mb_strtoupper($a . $b);
}

/**
 * Updates the weekly contribution streak for a user after they post.
 * Called from post-creation logic (external API / classes/local/posts.php).
 *
 * @param int $hiveforumid
 * @param int $userid
 */
function hiveforum_bump_streak($hiveforumid, $userid) {
    global $DB;

    $week = (int) floor(time() / WEEKSECS);
    $streak = $DB->get_record('hiveforum_streaks', ['hiveforum' => $hiveforumid, 'userid' => $userid]);

    if (!$streak) {
        $streak = new stdClass();
        $streak->hiveforum = $hiveforumid;
        $streak->userid = $userid;
        $streak->currentstreak = 1;
        $streak->lastactiveweek = $week;
        $DB->insert_record('hiveforum_streaks', $streak);
        return;
    }

    if ($streak->lastactiveweek === $week) {
        return; // Already counted this week.
    }

    if ($streak->lastactiveweek === $week - 1) {
        $streak->currentstreak++;
    } else {
        $streak->currentstreak = 1;
    }
    $streak->lastactiveweek = $week;
    $DB->update_record('hiveforum_streaks', $streak);
}
