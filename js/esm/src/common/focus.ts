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
 * Keep the keyboard focus where the user was when an element of the page disappears.
 *
 * @module     mod_hiveforum/common/focus
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useEffect, useRef, type RefObject} from 'react';

/** Has the focus fallen back to the top of the page? */
export const focusLost = (): boolean => !document.activeElement || document.activeElement === document.body;

/**
 * When a panel closes and took the focus with it, give the focus back to the button that opened it.
 *
 * @param open is the panel open?
 * @param trigger the button that opens it
 */
export function useReturnFocus(open: boolean, trigger: RefObject<HTMLElement | null>): void {
    const wasOpen = useRef(open);
    useEffect(() => {
        if (wasOpen.current && !open && focusLost()) {
            trigger.current?.focus();
        }
        wasOpen.current = open;
    }, [open, trigger]);
}
