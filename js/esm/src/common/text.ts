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
 * Plain-text helpers.
 *
 * @module     mod_hiveforum/common/text
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const BLOCKS = 'p, div, li, blockquote, h1, h2, h3, h4, h5, h6, tr, td, th';

const collapse = (text: string): string => text
    .replace(/\s+/g, ' ')
    .replace(/(…\s*)+/g, '… ')
    .replace(/\s+([,.)])/g, '$1')
    .trim();

/**
 * One-line excerpt of formatted HTML, for previews. Code blocks become an ellipsis
 * (flattened on one line they are unreadable), unless the message is only code.
 *
 * @param html message already cleaned by the server (format_text)
 * @param max maximum length in characters
 */
export function htmlExcerpt(html: string, max = 180): string {
    const body = new DOMParser().parseFromString(html, 'text/html').body;
    const whole = collapse(body.textContent ?? '');
    body.querySelectorAll('br').forEach((br) => br.replaceWith(' '));
    body.querySelectorAll(BLOCKS).forEach((el) => el.append(' '));
    body.querySelectorAll('pre').forEach((pre) => pre.replaceWith(' … '));
    let text = collapse(body.textContent ?? '');
    if (text.replace(/…/g, '').trim() === '') {
        text = whole;
    }
    if (text.length <= max) {
        return text;
    }
    const cut = text.slice(0, max);
    const space = cut.lastIndexOf(' ');
    return (space > max * 0.6 ? cut.slice(0, space) : cut).replace(/[\s,.;:…]+$/, '') + '…';
}
