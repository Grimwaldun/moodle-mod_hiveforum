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
use mod_hiveforum\local\api;
use mod_hiveforum\local\forum;

/**
 * List of the hiveforums of a course, rendered by the template mod_hiveforum/index_page.
 *
 * @package    mod_hiveforum
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class index_page implements \core\output\renderable, \core\output\templatable {
    /**
     * Constructor.
     *
     * @param \stdClass[] $instances see get_all_instances_in_course()
     */
    public function __construct(
        /** @var \stdClass[] */
        private readonly array $instances,
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        global $DB, $USER;

        $forums = [];
        foreach ($this->instances as $instance) {
            $forums[] = [
                'url' => (new url('/mod/hiveforum/view.php', ['id' => $instance->coursemodule]))->out(false),
                'name' => format_string($instance->name),
                'visible' => (bool) $instance->visible,
                'discussions' => $DB->count_records('hiveforum_discussions', ['hiveforum' => $instance->id]),
                'unread' => isguestuser() ? 0 : api::count_unread(
                    forum::from_instance_id((int) $instance->id),
                    (int) $USER->id
                ),
            ];
        }
        return ['forums' => $forums];
    }
}
