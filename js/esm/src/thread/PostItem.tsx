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
 * A post and, recursively, its replies.
 *
 * @module     mod_hiveforum/thread/PostItem
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {memo, useEffect, useRef, useState, type CSSProperties} from 'react';
import Composer from '@moodle/lms/mod_hiveforum/common/Composer';
import Icon from '@moodle/lms/mod_hiveforum/common/Icon';
import {useReturnFocus} from '@moodle/lms/mod_hiveforum/common/focus';
import {useStrings} from '@moodle/lms/mod_hiveforum/common/i18n';
import {filterContentUpdated, toast} from '@moodle/lms/mod_hiveforum/common/notify';
import ReactionBar from '@moodle/lms/mod_hiveforum/common/ReactionBar';
import {RelativeTime} from '@moodle/lms/mod_hiveforum/common/time';
import UserAvatar, {StreakChip} from '@moodle/lms/mod_hiveforum/common/UserAvatar';
import {FORMAT_MARKDOWN, type Post} from '@moodle/lms/mod_hiveforum/common/types';
import {useThread, useThreadUi} from '@moodle/lms/mod_hiveforum/thread/context';
import type {PostNode} from '@moodle/lms/mod_hiveforum/thread/tree';

/** Deeper replies are not indented further, to keep posts readable on small screens. */
const MAX_DEPTH = 3;

/**
 * The HTML of a post (already cleaned by format_text on the server).
 */
function Message({html}: {html: string}) {
    const ref = useRef<HTMLDivElement>(null);
    useEffect(() => filterContentUpdated(ref.current), [html]);
    return <div ref={ref} className="hf-post__message" dangerouslySetInnerHTML={{__html: html}} />;
}

/**
 * Whether the author's editing window is still open; re-renders when it closes.
 *
 * @param until end of the window (0: no limit)
 */
function useEditingWindow(until: number): boolean {
    const [open, setOpen] = useState(() => !until || Date.now() < until * 1000);
    useEffect(() => {
        const left = until * 1000 - Date.now();
        setOpen(!until || left > 0);
        if (!until || left <= 0 || left > 2 ** 31 - 1) {
            return undefined;
        }
        const timer = window.setTimeout(() => setOpen(false), left);
        return () => window.clearTimeout(timer);
    }, [until]);
    return open;
}

interface PostItemProps {
    post: Post;
    node?: PostNode;
    depth?: number;
    parentAuthor?: string;
    variant?: 'opening' | 'reply';
}

function PostItemView({post, node, depth = 0, parentAuthor, variant = 'reply'}: PostItemProps) {
    const t = useStrings();
    const thread = useThread();
    const {discussionid, canreply, capabilities: caps, currentuser} = thread;
    const [collapsed, setCollapsed] = useState(false);
    const replyRef = useRef<HTMLButtonElement>(null);
    const editRef = useRef<HTMLButtonElement>(null);

    const isReplying = useThreadUi((ui) => ui.replyingTo === post.id);
    const isEditing = useThreadUi((ui) => ui.editing === post.id);
    const isHighlighted = useThreadUi((ui) => ui.highlighted === post.id);
    useReturnFocus(isReplying, replyRef);
    useReturnFocus(isEditing, editRef);
    const inlineEditable = post.messageformat === FORMAT_MARKDOWN;
    const isOwn = currentuser?.id === post.author.id;
    const windowOpen = useEditingWindow(post.editableuntil);
    const canEdit = post.canedit && (windowOpen || isEditing);
    const canDelete = post.candelete && windowOpen;

    const copyLink = () => {
        const url = new URL(window.location.href);
        url.hash = `p${post.id}`;
        navigator.clipboard?.writeText(url.toString())
            .then(() => toast(t('linkcopied')))
            .catch(() => undefined);
    };

    // Below the thread title for the opening post, below the "replies" heading for the others.
    const Heading = variant === 'opening' ? 'h3' : 'h4';
    const classes = [
        'hf-post',
        `hf-post--${variant}`,
        post.isaccepted ? 'is-accepted' : '',
        isHighlighted ? 'is-highlighted' : '',
        post.author.isstaff ? 'is-staff' : '',
        isOwn ? 'is-own' : '',
    ].filter(Boolean).join(' ');

    return (
        <li className="hf-thread__item" style={{'--hf-depth': Math.min(depth, MAX_DEPTH)} as CSSProperties}>
            <article className={classes} id={`p${post.id}`} aria-labelledby={`hf-p-${post.id}-author`} tabIndex={-1}>
                {/* Lets screen reader users jump from one message to the next. */}
                <Heading className="visually-hidden">{t('postby', post.author.fullname)}</Heading>
                <div className="hf-post__head">
                    <UserAvatar user={post.author} size={variant === 'opening' ? 'lg' : 'md'} decorative />
                    <div className="hf-post__who">
                        <span className="hf-post__line">
                            <a className="hf-post__author" id={`hf-p-${post.id}-author`} href={post.author.profileurl}>
                                {post.author.fullname}
                            </a>
                            {post.author.isstaff && <span className="hf-badge hf-badge--staff">{t('staff')}</span>}
                            <StreakChip weeks={post.author.streak} />
                            {post.isaccepted && (
                                <span className="hf-badge hf-badge--resolved"><Icon name="check" size={12} />{t('acceptedanswer')}</span>
                            )}
                        </span>
                        <span className="hf-post__time">
                            {depth > MAX_DEPTH && parentAuthor && (
                                <span className="hf-post__inreply"><Icon name="reply" size={12} /> {parentAuthor}</span>
                            )}
                            <a href={`#p${post.id}`} className="hf-post__permalink"><RelativeTime timestamp={post.timecreated} /></a>
                            {post.edited && <span className="hf-post__edited">{t('edited')}</span>}
                        </span>
                    </div>
                </div>

                {isEditing ? (
                    <div className="hf-post__edit">
                        <Composer
                            label={t('editpost')}
                            initialValue={post.rawmessage}
                            submitLabel={t('savechanges')}
                            autoFocus
                            onSubmit={(message) => thread.update(post, message)}
                            mentions={{cmid: thread.cmid, discussionid}}
                            onDirtyChange={thread.setEditDirty}
                            onCancel={() => thread.setEditing(null)}
                        />
                    </div>
                ) : (
                    <Message html={post.message} />
                )}

                <div className="hf-post__foot">
                    {caps.allowreactions && (
                        <ReactionBar
                            postid={post.id}
                            reactions={post.reactions}
                            canreact={caps.canreact}
                            onChange={(reactions) => thread.replacePost({...post, reactions})}
                        />
                    )}
                    <div className="hf-post__actions">
                        {canreply && (
                            <button type="button" ref={replyRef} className={`hf-action ${isReplying ? 'is-active' : ''}`}
                                onClick={() => thread.setReplyingTo(isReplying ? null : post.id)} aria-expanded={isReplying}>
                                <Icon name="reply" size={15} /> {t('reply')}
                            </button>
                        )}
                        {post.canaccept && (
                            <button type="button" className={`hf-action hf-action--accept ${post.isaccepted ? 'is-active' : ''}`}
                                onClick={() => thread.accept(post)}>
                                <Icon name="checkcircle" size={15} /> {post.isaccepted ? t('unaccept') : t('accept')}
                            </button>
                        )}
                        <span className="hf-post__tools">
                            <button type="button" className="hf-iconbtn hf-iconbtn--sm" onClick={copyLink}
                                title={t('copylink')} aria-label={t('copylink')}>
                                <Icon name="link" size={15} />
                            </button>
                            {canEdit && (inlineEditable ? (
                                <button type="button" ref={editRef} className="hf-iconbtn hf-iconbtn--sm"
                                    onClick={() => thread.setEditing(isEditing ? null : post.id)}
                                    title={t('edit')} aria-label={t('edit')}>
                                    <Icon name="edit" size={15} />
                                </button>
                            ) : (
                                <a className="hf-iconbtn hf-iconbtn--sm" href={post.editurl} title={t('edit')} aria-label={t('edit')}>
                                    <Icon name="edit" size={15} />
                                </a>
                            ))}
                            {canDelete && (
                                <button type="button" className="hf-iconbtn hf-iconbtn--sm hf-iconbtn--danger"
                                    onClick={() => thread.remove(post)} title={t('delete')} aria-label={t('delete')}>
                                    <Icon name="trash" size={15} />
                                </button>
                            )}
                        </span>
                    </div>
                </div>

                {isReplying && (
                    <div className="hf-post__reply">
                        <Composer
                            draftKey={`reply/${discussionid}/${post.id}`}
                            label={t('replyto', post.author.fullname)}
                            placeholder={t('replyto', post.author.fullname)}
                            submitLabel={t('reply')}
                            autoFocus
                            user={currentuser}
                            onSubmit={(message) => thread.reply(post.id, message)}
                            mentions={{cmid: thread.cmid, discussionid}}
                            onCancel={() => thread.setReplyingTo(null)}
                        />
                    </div>
                )}
            </article>

            {node && node.children.length > 0 && (
                <>
                    <button type="button" className="hf-collapse" onClick={() => setCollapsed(!collapsed)} aria-expanded={!collapsed}>
                        <Icon name={collapsed ? 'chevronright' : 'chevrondown'} size={14} />
                        {collapsed
                            ? t.plural(node.descendants, 'showonereply', 'showreplies')
                            : t.plural(node.descendants, 'hideonereply', 'hidereplies')}
                    </button>
                    {!collapsed && (
                        <ol className={`hf-thread__children ${depth >= MAX_DEPTH ? 'is-flat' : ''}`}>
                            {node.children.map((child) => (
                                <PostItem
                                    key={child.post.id}
                                    post={child.post}
                                    node={child}
                                    depth={depth + 1}
                                    parentAuthor={post.author.fullname}
                                />
                            ))}
                        </ol>
                    )}
                </>
            )}
        </li>
    );
}

/** On a long thread, only the posts that change are rendered again. */
const PostItem = memo(PostItemView);

export default PostItem;
