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
use core\output\single_select;
use core\url;
use mod_hiveforum\local\report;

/**
 * Top of the engagement report: period selector, key figures and weekly activity chart.
 *
 * @package    mod_hiveforum
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_header implements \core\output\renderable, \core\output\templatable {
    /**
     * Constructor.
     *
     * @param report $report
     * @param array $rows rows of the report
     * @param url $url report page
     * @param int $days selected period
     * @param string $groupmenu HTML of the group selector, if any
     */
    public function __construct(
        /** @var report */
        private readonly report $report,
        /** @var array */
        private readonly array $rows,
        /** @var url */
        private readonly url $url,
        /** @var int */
        private readonly int $days,
        /** @var string */
        private readonly string $groupmenu = '',
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        global $OUTPUT;

        $periods = [];
        foreach (report::PERIODS as $period) {
            $periods[$period] = $period ? get_string('lastndays', 'hiveforum', $period) : get_string('alltime', 'hiveforum');
        }
        $select = new single_select(new url($this->url, ['period' => null]), 'period', $periods, $this->days, null);
        $select->set_label(get_string('period', 'hiveforum'));

        $summary = $this->report->get_summary($this->rows);
        $figures = [
            'report_discussions' => $summary['discussions'],
            'report_replies' => $summary['replies'],
            'report_active' => $summary['active'] . ' / ' . $summary['participants'],
            'report_resolved' => $summary['questions'] ? $summary['resolved'] . ' / ' . $summary['questions'] : '–',
            'report_reactionsgiven' => $summary['reactions'],
        ];
        $tiles = [];
        foreach ($figures as $label => $value) {
            $tiles[] = ['value' => $value, 'label' => get_string($label, 'hiveforum')];
        }

        $weekly = $this->report->get_weekly_activity(array_keys($this->rows));
        $chart = new \core\chart_bar();
        $chart->set_title(get_string('report_weekly', 'hiveforum'));
        $series = new \core\chart_series(get_string('report_posts', 'hiveforum'), array_values($weekly));
        $series->set_color('#e3a008');
        $chart->add_series($series);
        $chart->set_labels(array_map(fn($t) => userdate($t, get_string('strftimedateshort', 'langconfig')), array_keys($weekly)));
        $chart->set_legend_options(['display' => false]);

        return [
            'groupmenu' => $this->groupmenu,
            'periodselector' => $OUTPUT->render($select),
            'tiles' => $tiles,
            'chart' => $OUTPUT->render($chart),
        ];
    }
}
