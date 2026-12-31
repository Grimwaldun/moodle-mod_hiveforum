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
 * Shared state and actions of the thread view.
 *
 * @module     mod_hiveforum/thread/context
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {createContext, useContext, useSyncExternalStore} from 'react';
import type {Capabilities, Post, User} from '@moodle/lms/mod_hiveforum/common/types';

/** What is open in the thread. */
export interface ThreadUi {
    replyingTo: number | null;
    editing: number | null;
    highlighted: number | null;
}

/** Holds ThreadUi outside of the React state: a change only renders the posts concerned, not the whole thread. */
export interface UiStore {
    get: () => ThreadUi;
    set: (change: Partial<ThreadUi>) => void;
    subscribe: (listener: () => void) => () => void;
}

export const createUiStore = (): UiStore => {
    let ui: ThreadUi = {replyingTo: null, editing: null, highlighted: null};
    const listeners = new Set<() => void>();
    return {
        get: () => ui,
        set: (change) => {
            ui = {...ui, ...change};
            listeners.forEach((notify) => notify());
        },
        subscribe: (listener) => {
            listeners.add(listener);
            return () => {
                listeners.delete(listener);
            };
        },
    };
};

/** Shared by every post. Its value must stay the same between renders (see Thread.tsx). */
export interface ThreadActions {
    cmid: number;
    discussionid: number;
    canreply: boolean;
    capabilities: Capabilities;
    currentuser: User | null;
    ui: UiStore;
    setReplyingTo: (postid: number | null) => void;
    setEditing: (postid: number | null) => void;
    /** Told whether the post being edited has unsaved changes. */
    setEditDirty: (dirty: boolean) => void;
    reply: (parentid: number, message: string) => Promise<void>;
    update: (post: Post, message: string) => Promise<void>;
    remove: (post: Post) => void;
    accept: (post: Post) => void;
    replacePost: (post: Post) => void;
}

export const ThreadContext = createContext<ThreadActions | null>(null);

export const useThread = (): ThreadActions => {
    const value = useContext(ThreadContext);
    if (!value) {
        throw new Error('useThread() outside of <ThreadContext.Provider>');
    }
    return value;
};

/** Read something in ThreadUi; the component renders again only when the selected value changes. */
export const useThreadUi = <T extends string | number | boolean | null>(select: (ui: ThreadUi) => T): T => {
    const {ui} = useThread();
    return useSyncExternalStore(ui.subscribe, () => select(ui.get()));
};
