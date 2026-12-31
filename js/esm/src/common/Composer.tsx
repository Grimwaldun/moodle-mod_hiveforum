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
 * Lightweight markdown composer: toolbar, auto-growing textarea, Ctrl/⌘+Enter to send,
 * Escape to cancel, and an unsent draft kept in the browser.
 *
 * @module     mod_hiveforum/common/Composer
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useCallback, useEffect, useId, useLayoutEffect, useRef, useState, type KeyboardEvent, type ReactNode} from 'react';
import config from '@moodle/lms/core/config';
import Icon, {type IconName} from '@moodle/lms/mod_hiveforum/common/Icon';
import {focusLost} from '@moodle/lms/mod_hiveforum/common/focus';
import {useStrings} from '@moodle/lms/mod_hiveforum/common/i18n';
import {
    addPerson, displayToTokens, tokensToDisplay, useMentions, type MentionMap, type MentionSource,
} from '@moodle/lms/mod_hiveforum/common/Mentions';
import {expectedMessage} from '@moodle/lms/mod_hiveforum/common/notify';
import UserAvatar from '@moodle/lms/mod_hiveforum/common/UserAvatar';
import type {User} from '@moodle/lms/mod_hiveforum/common/types';

/** Storage key of a draft. It includes the user id: on a shared computer, drafts must not be shown to the next user. */
const storageKey = (key: string): string => `mod_hiveforum/draft/user${config.userId}/${key}`;

/** Per-user draft storage; browser storage may be unavailable, so every access is guarded. */
export const drafts = {
    get(key: string): string {
        try {
            // Drafts saved before 0.3.5 have no owner: drop them.
            window.localStorage.removeItem(`mod_hiveforum/draft/${key}`);
            return window.localStorage.getItem(storageKey(key)) ?? '';
        } catch {
            return '';
        }
    },
    set(key: string, value: string): void {
        try {
            if (value.trim()) {
                window.localStorage.setItem(storageKey(key), value);
            } else {
                window.localStorage.removeItem(storageKey(key));
            }
        } catch {
            // Ignore: drafts are a convenience only.
        }
    },
};

/** Key of what goes with the message of a new discussion: title, type, group and tags. */
export const headingKey = (draftKey: string): string => `${draftKey}/heading`;

/** Forget a draft that was published in another way. */
export const clearDraft = (key: string): void => {
    drafts.set(key, '');
    drafts.set(headingKey(key), '');
};

interface Format {
    icon: IconName;
    label: string;
    before: string;
    after?: string;
    linePrefix?: boolean;
    placeholder?: string;
}

interface ComposerProps {
    /** Key under which the unsent draft is kept (omit to disable drafts). */
    draftKey?: string;
    initialValue?: string;
    placeholder?: string;
    submitLabel: string;
    onSubmit: (message: string) => Promise<unknown>;
    onCancel?: () => void;
    autoFocus?: boolean;
    user?: User | null;
    compact?: boolean;
    /** Extra controls rendered left of the submit button; they can read the current message. */
    extra?: (getMessage: () => string) => ReactNode;
    /** Told whether the text differs from the initial one (false again when the composer closes). */
    onDirtyChange?: (dirty: boolean) => void;
    /** Accessible label of the textarea. */
    label: string;
    /** Enables @mentions (people who can see this discussion). */
    mentions?: MentionSource;
}

export default function Composer({
    draftKey, initialValue = '', placeholder, submitLabel, onSubmit, onCancel, autoFocus = false, user,
    compact = false, extra, label, mentions, onDirtyChange,
}: ComposerProps) {
    const t = useStrings();
    const id = useId();
    const textareaRef = useRef<HTMLTextAreaElement>(null);
    // The textarea shows mentions as "@Name"; tokens are restored when sending or saving the draft.
    const [initial] = useState(() => tokensToDisplay(initialValue || (draftKey ? drafts.get(draftKey) : '')));
    const [value, setValue] = useState(initial.text);
    const knownRef = useRef<MentionMap>(initial.known);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const errorId = useId();
    const failedRef = useRef(false);
    const [focused, setFocused] = useState(autoFocus);
    const onMention = useCallback((name: string, userid: number) => addPerson(knownRef.current, name, userid), []);
    const mention = useMentions({source: mentions, textareaRef, value, setValue, onMention});

    const formats: Format[] = [
        {icon: 'bold', label: t('format_bold'), before: '**', after: '**', placeholder: t('format_bold')},
        {icon: 'italic', label: t('format_italic'), before: '_', after: '_', placeholder: t('format_italic')},
        {icon: 'link', label: t('format_link'), before: '[', after: '](https://)', placeholder: t('format_linktext')},
        {icon: 'code', label: t('format_code'), before: '`', after: '`', placeholder: 'code'},
        {icon: 'quote', label: t('format_quote'), before: '> ', linePrefix: true},
        {icon: 'list', label: t('format_list'), before: '- ', linePrefix: true},
    ];

    // Grow with the content.
    useLayoutEffect(() => {
        const el = textareaRef.current;
        if (!el) {
            return;
        }
        el.style.height = 'auto';
        el.style.height = `${Math.min(el.scrollHeight, 480)}px`;
    }, [value]);

    useEffect(() => {
        if (autoFocus) {
            const el = textareaRef.current;
            el?.focus();
            el?.setSelectionRange(el.value.length, el.value.length);
        }
    }, [autoFocus]);

    useEffect(() => {
        if (draftKey) {
            drafts.set(draftKey, displayToTokens(value, knownRef.current));
        }
    }, [draftKey, value]);

    const dirty = value !== initial.text;
    useEffect(() => {
        onDirtyChange?.(dirty);
        return () => onDirtyChange?.(false);
    }, [dirty, onDirtyChange]);

    const applyFormat = useCallback((format: Format) => {
        const el = textareaRef.current;
        if (!el) {
            return;
        }
        const {selectionStart: start, selectionEnd: end} = el;
        const selected = value.slice(start, end);
        let next: string;
        let cursorStart: number;
        let cursorEnd: number;
        if (format.linePrefix) {
            const lineStart = value.lastIndexOf('\n', start - 1) + 1;
            const block = value.slice(lineStart, end);
            const prefixed = block.split('\n').map((line) => format.before + line).join('\n');
            next = value.slice(0, lineStart) + prefixed + value.slice(end);
            cursorStart = lineStart;
            cursorEnd = lineStart + prefixed.length;
        } else {
            const inner = selected || format.placeholder || '';
            next = value.slice(0, start) + format.before + inner + (format.after ?? '') + value.slice(end);
            cursorStart = start + format.before.length;
            cursorEnd = cursorStart + inner.length;
        }
        setValue(next);
        window.requestAnimationFrame(() => {
            el.focus();
            el.setSelectionRange(cursorStart, cursorEnd);
        });
    }, [value]);

    const submit = useCallback(async() => {
        if (!value.trim() || busy) {
            return;
        }
        setBusy(true);
        setError('');
        try {
            await onSubmit(displayToTokens(value, knownRef.current));
            setValue('');
            knownRef.current = new Map();
            if (draftKey) {
                drafts.set(draftKey, '');
            }
        } catch (e) {
            // The caller reports unexpected errors; keep the text so nothing is lost.
            setError(expectedMessage(e));
            failedRef.current = true;
        } finally {
            setBusy(false);
        }
    }, [value, busy, onSubmit, draftKey]);

    // The textarea is disabled while sending: give it the focus back once a failure has enabled it again.
    useEffect(() => {
        if (!busy && failedRef.current) {
            failedRef.current = false;
            if (focusLost()) {
                textareaRef.current?.focus();
            }
        }
    }, [busy]);

    const onKeyDown = (e: KeyboardEvent<HTMLTextAreaElement>) => {
        if (mention.onKeyDown(e)) {
            return;
        }
        if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
            e.preventDefault();
            submit();
        } else if (e.key === 'Escape' && onCancel) {
            e.preventDefault();
            onCancel();
        } else if ((e.ctrlKey || e.metaKey) && (e.key === 'b' || e.key === 'i')) {
            e.preventDefault();
            applyFormat(formats[e.key === 'b' ? 0 : 1]);
        }
    };

    const expanded = focused || value.length > 0 || !compact;

    return (
        <div className={`hf-composer ${expanded ? 'is-expanded' : ''} ${compact ? 'hf-composer--compact' : ''}`}>
            {user && <div className="hf-composer__avatar"><UserAvatar user={user} size="md" decorative /></div>}
            <div className="hf-composer__box">
                <label htmlFor={id} className="visually-hidden">{label}</label>
                {mention.list}
                <textarea
                    id={id}
                    ref={textareaRef}
                    className="hf-composer__input"
                    value={value}
                    placeholder={placeholder}
                    rows={compact && !expanded ? 1 : 3}
                    onChange={(e) => {
                        setValue(e.target.value);
                        setError('');
                    }}
                    onKeyDown={onKeyDown}
                    onSelect={mention.detect}
                    onFocus={() => setFocused(true)}
                    onBlur={() => setFocused(false)}
                    aria-describedby={error ? errorId : undefined}
                    aria-autocomplete={mention.enabled ? 'list' : undefined}
                    aria-controls={mention.open ? mention.listId : undefined}
                    aria-activedescendant={mention.activeId}
                    disabled={busy}
                />
                {error && <p id={errorId} className="hf-composer__error" role="alert">{error}</p>}
                {expanded && (
                    <div className="hf-composer__bar">
                        <div className="hf-composer__tools" role="toolbar" aria-label={t('formatting')}>
                            {formats.map((format) => (
                                <button
                                    key={format.icon}
                                    type="button"
                                    className="hf-iconbtn hf-iconbtn--sm"
                                    title={format.label}
                                    aria-label={format.label}
                                    onMouseDown={(e) => e.preventDefault()}
                                    onClick={() => applyFormat(format)}
                                >
                                    <Icon name={format.icon} size={15} />
                                </button>
                            ))}
                            {mention.enabled && (
                                <button
                                    type="button"
                                    className="hf-iconbtn hf-iconbtn--sm"
                                    title={t('mentionsomeone')}
                                    aria-label={t('mentionsomeone')}
                                    onMouseDown={(e) => e.preventDefault()}
                                    onClick={mention.startMention}
                                >
                                    <Icon name="at" size={15} />
                                </button>
                            )}
                            <span className="hf-composer__hint">{t('markdownhint')}</span>
                        </div>
                        <div className="hf-composer__actions">
                            {extra?.(() => displayToTokens(value, knownRef.current))}
                            {onCancel && (
                                <button type="button" className="btn btn-link btn-sm" onClick={onCancel} disabled={busy}>
                                    {t('cancel')}
                                </button>
                            )}
                            <button
                                type="button"
                                className="btn btn-primary btn-sm hf-btn-send"
                                onClick={submit}
                                disabled={busy || !value.trim()}
                                title={t('sendshortcut')}
                            >
                                {busy ? <span className="spinner-border spinner-border-sm" aria-hidden="true" /> : null}
                                <span>{submitLabel}</span>
                            </button>
                        </div>
                    </div>
                )}
            </div>
        </div>
    );
}
