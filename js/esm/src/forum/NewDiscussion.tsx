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
 * Inline "new discussion" panel.
 *
 * @module     mod_hiveforum/forum/NewDiscussion
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useEffect, useId, useRef, useState, type KeyboardEvent, type MouseEvent} from 'react';
import config from '@moodle/lms/core/config';
import Composer, {clearDraft, drafts, headingKey} from '@moodle/lms/mod_hiveforum/common/Composer';
import Icon from '@moodle/lms/mod_hiveforum/common/Icon';
import {useStrings} from '@moodle/lms/mod_hiveforum/common/i18n';
import {unexpected} from '@moodle/lms/mod_hiveforum/common/notify';
import {createDiscussion} from '@moodle/lms/mod_hiveforum/common/repository';
import TagInput from '@moodle/lms/mod_hiveforum/common/TagInput';
import type {GroupTarget, User} from '@moodle/lms/mod_hiveforum/common/types';

interface NewDiscussionProps {
    cmid: number;
    allowtags: boolean;
    suggestions: string[];
    fulleditorurl: string;
    user: User | null;
    /** Types the user may start. */
    posttypes: Array<'discussion' | 'question'>;
    /** Groups the discussion can be addressed to (empty when the forum has no groups). */
    targets: GroupTarget[];
    /** Active group of the list, used as default target. */
    activegroup: number;
    onClose: () => void;
}

export default function NewDiscussion({
    cmid, allowtags, suggestions, fulleditorurl, user, posttypes, targets, activegroup, onClose,
}: NewDiscussionProps) {
    const t = useStrings();
    const titleId = useId();
    const titleErrorId = useId();
    const titleRef = useRef<HTMLInputElement>(null);
    const draftKey = `new/${cmid}`;
    const defaults = {
        name: '',
        isquestion: posttypes.length === 1 && posttypes[0] === 'question',
        groupid: targets.some((g) => g.id === activegroup) ? activegroup : (targets[0]?.id ?? 0),
        tags: [] as string[],
    };
    const [saved] = useState((): typeof defaults => {
        try {
            const draft = {...defaults, ...JSON.parse(drafts.get(headingKey(draftKey)) || '{}')};
            // The choices offered may have changed since the draft was saved.
            return {
                ...draft,
                isquestion: posttypes.length > 1 ? draft.isquestion : defaults.isquestion,
                groupid: targets.some((g) => g.id === draft.groupid) ? draft.groupid : defaults.groupid,
            };
        } catch {
            return defaults;
        }
    });
    const [name, setName] = useState(saved.name);
    const [isquestion, setIsquestion] = useState(saved.isquestion);
    const [groupid, setGroupid] = useState(saved.groupid);
    const [tags, setTags] = useState<string[]>(saved.tags);
    const [titleError, setTitleError] = useState(false);

    const typesRef = useRef<HTMLDivElement>(null);

    useEffect(() => titleRef.current?.focus(), []);

    const changed = name !== '' || tags.length > 0 || isquestion !== defaults.isquestion || groupid !== defaults.groupid;
    useEffect(() => {
        drafts.set(headingKey(draftKey), changed ? JSON.stringify({name, isquestion, groupid, tags}) : '');
    }, [draftKey, changed, name, isquestion, groupid, tags]);

    /** Radio group keyboard pattern: arrows move the selection and the focus. */
    const onTypeKeyDown = (e: KeyboardEvent<HTMLDivElement>) => {
        if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(e.key)) {
            return;
        }
        e.preventDefault();
        const question = !isquestion;
        setIsquestion(question);
        typesRef.current?.querySelectorAll<HTMLButtonElement>('[role="radio"]')[question ? 1 : 0]?.focus();
    };

    /** Send what is already typed to the full editor (as a form: a message can be too long for a URL). */
    const openFullEditor = (e: MouseEvent<HTMLAnchorElement>, message: string) => {
        const typed = message.trim() || name.trim() || tags.length > 0 || (isquestion && posttypes.length > 1);
        if (!typed || e.ctrlKey || e.metaKey || e.shiftKey) {
            return;
        }
        e.preventDefault();
        const form = document.createElement('form');
        form.method = 'post';
        form.action = fulleditorurl;
        const fields = {
            sesskey: config.sesskey, prefill: '1', prefillname: name, prefillmessage: message, prefilltags: tags.join(','),
            prefillquestion: isquestion ? '1' : '0', prefillgroup: String(groupid),
        };
        for (const [key, value] of Object.entries(fields)) {
            // A textarea keeps the line breaks.
            const field = document.createElement('textarea');
            field.name = key;
            field.value = value;
            form.append(field);
        }
        form.hidden = true;
        document.body.append(form);
        form.submit();
    };

    const submit = async(message: string) => {
        if (!name.trim()) {
            setTitleError(true);
            titleRef.current?.focus();
            throw new Error('Title required');
        }
        try {
            const result = await createDiscussion({cmid, name: name.trim(), message, isquestion, tags, groupid});
            clearDraft(draftKey);
            window.location.href = result.url;
        } catch (error) {
            unexpected(error);
            throw error;
        }
    };

    return (
        <section className="hf-newdiscussion" aria-labelledby={`${titleId}-heading`}>
            <div className="hf-newdiscussion__head">
                <h2 id={`${titleId}-heading`} className="hf-newdiscussion__heading">
                    <Icon name="sparkles" size={18} /> {t('newdiscussion')}
                </h2>
                <button type="button" className="hf-iconbtn" onClick={onClose} aria-label={t('close')}>
                    <Icon name="x" />
                </button>
            </div>

            {posttypes.length > 1 && (
            <div className="hf-segmented" role="radiogroup" aria-label={t('discussiontype')}
                ref={typesRef} onKeyDown={onTypeKeyDown}>
                <button type="button" role="radio" aria-checked={!isquestion} tabIndex={isquestion ? -1 : 0}
                    className={!isquestion ? 'is-active' : ''} onClick={() => setIsquestion(false)}>
                    <Icon name="chat" size={16} /> {t('typediscussion')}
                </button>
                <button type="button" role="radio" aria-checked={isquestion} tabIndex={isquestion ? 0 : -1}
                    className={isquestion ? 'is-active' : ''} onClick={() => setIsquestion(true)}>
                    <Icon name="question" size={16} /> {t('typequestion')}
                </button>
            </div>
            )}
            <p className="hf-newdiscussion__help">{isquestion ? t('typequestion_help') : t('typediscussion_help')}</p>

            <label htmlFor={titleId} className="visually-hidden">{t('discussiontitle')}</label>
            <input
                id={titleId}
                ref={titleRef}
                className={`hf-newdiscussion__title ${titleError ? 'is-invalid' : ''}`}
                value={name}
                maxLength={255}
                placeholder={isquestion ? t('questiontitleplaceholder') : t('discussiontitleplaceholder')}
                aria-invalid={titleError}
                aria-describedby={titleError ? titleErrorId : undefined}
                onChange={(e) => {
                    setName(e.target.value);
                    setTitleError(false);
                }}
            />
            {titleError && <p id={titleErrorId} className="hf-field-error">{t('errornameempty')}</p>}

            {targets.length > 0 && (
                <label className="hf-target">
                    <Icon name="users2" size={15} />
                    <span>{t('postto')}</span>
                    <select value={groupid} onChange={(e) => setGroupid(Number(e.target.value))} disabled={targets.length === 1}>
                        {targets.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
                    </select>
                </label>
            )}

            {allowtags && <TagInput tags={tags} onChange={setTags} suggestions={suggestions} />}

            <Composer
                draftKey={draftKey}
                label={t('message')}
                placeholder={t('messageplaceholder')}
                submitLabel={t('publishdiscussion')}
                onSubmit={submit}
                onCancel={onClose}
                user={user}
                mentions={{cmid, discussionid: 0}}
                extra={(getMessage) => (
                    <a className="hf-fulleditor" href={fulleditorurl} onClick={(e) => openFullEditor(e, getMessage())}>
                        <Icon name="expand" size={14} /> {t('fulleditor')}
                    </a>
                )}
            />
        </section>
    );
}
