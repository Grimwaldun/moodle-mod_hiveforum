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
use core\url;
use mod_hiveforum\local\exporter;
use mod_hiveforum\local\forum;
use mod_hiveforum\local\mentions;
use mod_hiveforum\local\report;
use mod_hiveforum\local\subscriptions;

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
    public function test_subscribers_page_bulk_controls_follow_the_subscription_mode(): void {
        global $PAGE;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_and_enrol($course, 'student', ['firstname' => 'Ada', 'lastname' => '<Byron>']);
        $this->setAdminUser();
        $PAGE->set_url('/mod/hiveforum/subscribers.php');
        $renderer = $PAGE->get_renderer('mod_hiveforum');

        foreach ([subscriptions::OPTIONAL => true, subscriptions::FORCED => false] as $mode => $editable) {
            $module = $gen->create_module('hiveforum', ['course' => $course->id, 'subscriptionmode' => $mode]);
            $forum = forum::from_cmid((int) $module->cmid);
            $html = $renderer->render(new subscribers_page($forum, [(int) $student->id]));

            $this->assertStringContainsString('hf-subscribers', $html);
            $this->assertStringNotContainsString('<Byron>', $html);
            $this->assertStringContainsString('<strong>', $html);
            $this->assertStringNotContainsString('&lt;strong&gt;', $html);
            $this->assertSame($editable, str_contains($html, 'id="hf-select-all"'));
            $this->assertSame($editable, str_contains($html, 'name="userids[]"'));
            $this->assertSame($editable, str_contains($html, 'name="sesskey"'));
        }
    }

    public function test_report_header_shows_the_key_figures(): void {
        global $PAGE;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_and_enrol($course, 'student');
        $module = $gen->create_module('hiveforum', ['course' => $course->id]);
        $forum = forum::from_cmid((int) $module->cmid);
        $this->setUser($student);
        api::create_discussion($forum, (int) $student->id, 'Hello', 'World', FORMAT_MARKDOWN, false);
        $this->setAdminUser();
        $url = new url('/mod/hiveforum/report.php', ['id' => $module->cmid]);
        $PAGE->set_url($url);

        $report = new report($forum, 0, 30);
        $html = $PAGE->get_renderer('mod_hiveforum')->render(new report_header($report, $report->get_rows(), $url, 30));

        $this->assertStringContainsString('<span class="hf-report-tile__value">1 / 1</span>', $html);
        $this->assertStringContainsString('name="period"', $html);
        $this->assertStringContainsString('hf-report-chart', $html);
    }

    public function test_index_page_lists_forums_with_their_unread_count(): void {
        global $PAGE;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $author = $gen->create_and_enrol($course, 'student');
        $reader = $gen->create_and_enrol($course, 'student');
        $module = $gen->create_module('hiveforum', ['course' => $course->id, 'name' => 'General']);
        $forum = forum::from_cmid((int) $module->cmid);
        $this->setUser($author);
        api::create_discussion($forum, (int) $author->id, 'Hello', 'World', FORMAT_MARKDOWN, false);
        $this->setUser($reader);
        $PAGE->set_url('/mod/hiveforum/index.php');

        $instances = get_all_instances_in_course('hiveforum', $course);
        $html = $PAGE->get_renderer('mod_hiveforum')->render(new index_page($instances));

        $this->assertStringContainsString('General</a>', $html);
        $this->assertStringContainsString('<span class="badge text-bg-primary">1</span>', $html);
    }

    public function test_html_fragments_are_rendered_from_templates(): void {
        global $PAGE, $DB, $CFG;
        require_once($CFG->dirroot . '/mod/hiveforum/lib.php');
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $author = $gen->create_and_enrol($course, 'student', ['firstname' => 'Ada', 'lastname' => 'Byron']);
        $reader = $gen->create_and_enrol($course, 'student');
        $module = $gen->create_module('hiveforum', ['course' => $course->id]);
        $forum = forum::from_cmid((int) $module->cmid);
        $this->setUser($author);
        $created = api::create_discussion($forum, (int) $author->id, 'Hello', 'World', FORMAT_MARKDOWN, false);
        $PAGE->set_url('/course/view.php', ['id' => $course->id]);
        $PAGE->set_course($course);

        // Mention link, with nothing added around it.
        $mention = mentions::to_editor("Hi @[Ada Byron](user:{$author->id}), ok", (int) $course->id);
        $this->assertMatchesRegularExpression('~^Hi <a class="hf-mention" href="[^"]+">@Ada Byron</a>, ok$~', $mention);

        // Unread badge on the course page.
        $this->setUser($reader);
        $badge = get_fast_modinfo($course)->get_cm($module->cmid)->afterlink;
        $this->assertStringContainsString(get_string('unreadcount', 'hiveforum', 1), $badge);

        // Placeholder of a removed message.
        $DB->set_field('hiveforum_posts', 'message', '', ['id' => $created->firstpost]);
        $post = (new exporter($forum))->post(
            $DB->get_record('hiveforum_discussions', ['id' => $created->id]),
            $DB->get_record('hiveforum_posts', ['id' => $created->firstpost])
        );
        $this->assertStringContainsString('<p class="hf-wiped">' . get_string('deletedcontent', 'hiveforum'), $post['message']);
    }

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
