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

use mod_hiveforum\local\api;
use mod_hiveforum\local\forum;

/**
 * Props sent to the React components.
 *
 * @package    mod_hiveforum
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(renderer::class)]
final class renderer_test extends \advanced_testcase {
    public function test_numeric_entities_cannot_break_the_props(): void {
        global $PAGE, $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_and_enrol($course, 'student');
        $forum = forum::from_cmid((int) $gen->create_module('hiveforum', ['course' => $course->id])->cmid);
        $this->setUser($student);
        $PAGE->set_url('/mod/hiveforum/view.php');

        // The entity &#34; is a double quote for the browser: it must not close the JSON string it is in.
        $raw = 'Hi &#34;,&#34;message&#34;:&#34;INJECTED';
        $visible = '&amp;#34;,&amp;#x22;name&amp;#34;:&amp;#34;INJECTED';
        $created = api::create_discussion($forum, (int) $student->id, $raw, "$raw $visible", FORMAT_MARKDOWN, false);
        $discussion = $DB->get_record('hiveforum_discussions', ['id' => $created->id], '*', MUST_EXIST);
        $renderer = $PAGE->get_renderer('mod_hiveforum');

        foreach ([new forum_page($forum, 'all', '&#34;'), new thread_page($forum, $discussion)] as $page) {
            // Read the attribute like the browser does.
            $dom = new \DOMDocument();
            @$dom->loadHTML('<?xml encoding="utf-8"?>' . $renderer->render($page));
            $mount = (new \DOMXPath($dom))->query('//*[@data-react-props]')->item(0);
            $props = json_decode($mount->getAttribute('data-react-props'), true);
            $this->assertEquals(json_decode(json_encode($page->get_props()), true), $props);
        }
    }
}
