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
 * Manage the subscriptions of the participants (teachers and managers).
 *
 * @package    mod_hiveforum
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use mod_hiveforum\local\forum;
use mod_hiveforum\local\subscriptions;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$forum = forum::from_cmid($id);
require_login($forum->course, false, $forum->cm);
require_capability('mod/hiveforum:managesubscriptions', $forum->context);

$url = new moodle_url('/mod/hiveforum/subscribers.php', ['id' => $forum->get_cmid()]);
$PAGE->set_url($url);
$PAGE->set_title(get_string('managesubscriptions', 'hiveforum') . ' | ' . format_string($forum->instance->name));
$PAGE->set_heading(format_string($forum->course->fullname));
$PAGE->add_body_class('mod-hiveforum');
$PAGE->activityheader->disable();

$groupmenu = $forum->get_groupmode() !== NOGROUPS ? groups_print_activity_menu($forum->cm, $url, true) : '';
$groupid = $forum->resolve_active_group();
if ($groupid === 0 && $forum->get_groupmode() === SEPARATEGROUPS && !$forum->can_access_all_groups()) {
    throw new moodle_exception('nogroupsaccess', 'hiveforum');
}
$editable = subscriptions::is_forum_subscription_optional($forum);
$userids = subscriptions::get_potential_subscribers($forum, $groupid);

// Bulk actions.
if ($action && $editable) {
    require_sesskey();
    $selected = $action === 'subscribeall' || $action === 'unsubscribeall'
        ? $userids
        : array_intersect(optional_param_array('userids', [], PARAM_INT), $userids);
    $subscribe = in_array($action, ['subscribe', 'subscribeall'], true);
    foreach ($selected as $userid) {
        subscriptions::set_forum_subscription($forum, (int) $userid, $subscribe);
    }
    redirect(
        $url,
        get_string($subscribe ? 'subscribedcount' : 'unsubscribedcount', 'hiveforum', count($selected)),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

if ($editable && $userids) {
    $PAGE->requires->js_call_amd('mod_hiveforum/subscribers', 'init');
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('managesubscriptions', 'hiveforum'));
echo $PAGE->get_renderer('mod_hiveforum')->render(
    new \mod_hiveforum\output\subscribers_page($forum, $userids, $groupmenu, $groupid)
);
echo $OUTPUT->footer();
