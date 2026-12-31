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

namespace mod_hiveforum\output;

use core\output\renderer_base;
use core\url;
use mod_hiveforum\local\forum;
use mod_hiveforum\local\subscriptions;

/**
 * Subscriptions of the participants, rendered by the template mod_hiveforum/subscribers_page.
 *
 * @package    mod_hiveforum
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class subscribers_page implements \core\output\renderable, \core\output\templatable {
    /**
     * Constructor.
     *
     * @param forum $forum
     * @param int[] $userids potential subscribers
     * @param string $groupmenu HTML of the group selector, if any
     * @param int $groupid selected group, 0 = all
     */
    public function __construct(
        /** @var forum */
        private readonly forum $forum,
        /** @var int[] */
        private readonly array $userids,
        /** @var string */
        private readonly string $groupmenu = '',
        /** @var int */
        private readonly int $groupid = 0,
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $forum = $this->forum;
        $cmid = $forum->get_cmid();
        $mode = subscriptions::get_mode($forum);
        $modes = [
            subscriptions::OPTIONAL => 'subscriptionoptional',
            subscriptions::FORCED => 'subscriptionforced',
            subscriptions::AUTO => 'subscriptionauto',
            subscriptions::DISABLED => 'subscriptiondisabled',
        ];
        $settingsurl = null;
        if (has_capability('moodle/course:manageactivities', $forum->context)) {
            $settingsurl = (new url('/course/modedit.php', ['update' => $cmid, 'return' => 1]))->out(false);
        }

        $data = [
            'groupmenu' => $this->groupmenu,
            'currentmode' => get_string('currentmode', 'hiveforum', get_string($modes[$mode], 'hiveforum')),
            'modeexplain' => get_string('modeexplain_' . $mode, 'hiveforum'),
            'settingsurl' => $settingsurl,
            'notificationsoff' => !subscriptions::notifications_enabled($forum),
            'hasusers' => !empty($this->userids),
        ];
        if (!$this->userids) {
            return $data;
        }

        $users = $this->export_users($output, $mode);
        return $data + [
            'summary' => get_string('subscriberssummary', 'hiveforum', (object) [
                'subscribed' => count(array_filter(array_column($users, 'subscribed'))),
                'total' => count($this->userids),
            ]),
            'editable' => subscriptions::is_forum_subscription_optional($forum),
            'actionurl' => (new url('/mod/hiveforum/subscribers.php', ['id' => $cmid]))->out(false),
            'sesskey' => sesskey(),
            'users' => $users,
            'actions' => array_map(fn(string $name, string $class) => [
                'name' => $name,
                'class' => $class,
                'label' => get_string('action_' . $name, 'hiveforum'),
            ], ['subscribe', 'unsubscribe', 'subscribeall', 'unsubscribeall'], [
                'btn-primary', 'btn-outline-secondary', 'btn-outline-primary', 'btn-outline-danger',
            ]),
        ];
    }

    /**
     * One table row per participant, sorted by name.
     *
     * @param renderer_base $output
     * @param int $mode subscription mode of the forum
     * @return array[]
     */
    private function export_users(renderer_base $output, int $mode): array {
        global $DB, $OUTPUT;

        $forum = $this->forum;
        $forumid = $forum->instance->id;
        $userfields = implode(',', \core_user\fields::get_picture_fields());
        $users = $DB->get_records_list('user', 'id', $this->userids, '', $userfields);
        uasort($users, fn($a, $b) => strcoll(fullname($a), fullname($b)));
        $states = subscriptions::get_forum_subscription_states($forum, $this->userids);
        $explicit = $DB->get_records_menu('hiveforum_forum_subs', ['hiveforum' => $forumid], '', 'userid, state');
        $digestusers = $DB->get_fieldset_select('hiveforum_digests', 'userid', 'hiveforum = ? AND digest = 1', [$forumid]);
        $digests = array_flip(array_map('intval', $digestusers));
        [$groupsql, $groupparams] = $this->groupid ? $forum->group_sql(0, $this->groupid) : ['1 = 1', []];
        $followed = $DB->get_records_sql_menu(
            "SELECT s.userid, COUNT(1)
               FROM {hiveforum_subscriptions} s
               JOIN {hiveforum_discussions} d ON d.id = s.discussion
              WHERE d.hiveforum = :forumid AND s.state = 1 AND $groupsql
           GROUP BY s.userid",
            $groupparams + ['forumid' => $forumid]
        );

        $rows = [];
        foreach ($users as $user) {
            $userid = (int) $user->id;
            $rows[] = [
                'id' => $userid,
                'fullname' => fullname($user),
                'picture' => $OUTPUT->user_picture(
                    $user,
                    ['courseid' => $forum->course->id, 'size' => 24, 'includefullname' => true]
                ),
                'subscribed' => (bool) $states[$userid],
                'bydefault' => $mode === subscriptions::AUTO && !isset($explicit[$userid]),
                'digest' => isset($digests[$userid]),
                'followed' => (int) ($followed[$userid] ?? 0),
            ];
        }
        return $rows;
    }
}
