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
 * Discussion page: opening post, accepted answer, threaded replies, inline reply / edit,
 * and a live check for new replies while the tab is visible.
 *
 * Mounted by core/react_autoinit from data-react-component="@moodle/lms/mod_hiveforum/Thread".
 *
 * @module     mod_hiveforum/Thread
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useCallback, useEffect, useMemo, useRef, useState} from 'react';
import Composer, {clearDraft} from '@moodle/lms/mod_hiveforum/common/Composer';
import ConfirmDialog from '@moodle/lms/mod_hiveforum/common/ConfirmDialog';
import Icon from '@moodle/lms/mod_hiveforum/common/Icon';
import {StringsProvider, useStrings} from '@moodle/lms/mod_hiveforum/common/i18n';
import {exception, toast, unexpected} from '@moodle/lms/mod_hiveforum/common/notify';
import {htmlExcerpt} from '@moodle/lms/mod_hiveforum/common/text';
import {
    addPost, countNewPosts, deletePost, getDiscussion, toggleAccepted, updatePost,
} from '@moodle/lms/mod_hiveforum/common/repository';
import type {Discussion, Post, ThreadProps, User} from '@moodle/lms/mod_hiveforum/common/types';
import {createUiStore, ThreadContext, type ThreadActions} from '@moodle/lms/mod_hiveforum/thread/context';
import PostItem from '@moodle/lms/mod_hiveforum/thread/PostItem';
import ThreadHeader from '@moodle/lms/mod_hiveforum/thread/ThreadHeader';
import {buildTree, type PostNode} from '@moodle/lms/mod_hiveforum/thread/tree';

const lastId = (posts: Post[]): number => Math.max(0, ...posts.map((p) => p.id));

/** Scroll to a post, give it the focus and flash it. */
const focusPost = (postid: number, setHighlighted: (id: number | null) => void) => {
    window.requestAnimationFrame(() => {
        const el = document.getElementById(`p${postid}`);
        if (el) {
            const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            el.scrollIntoView({behavior: reduce ? 'auto' : 'smooth', block: 'center'});
            el.focus({preventScroll: true});
        }
        setHighlighted(postid);
        window.setTimeout(() => setHighlighted(null), 2400);
    });
};

/** The post to go to once this one and its replies are deleted: the next one, else the previous one. */
const neighbourOf = (postid: number): HTMLElement | undefined => {
    const article = document.getElementById(`p${postid}`);
    const item = article?.closest('li');
    if (!article || !item) {
        return undefined;
    }
    const others = Array.from(document.querySelectorAll<HTMLElement>('.hf-thread article.hf-post'))
        .filter((other) => !item.contains(other));
    // eslint-disable-next-line no-bitwise
    const after = (other: HTMLElement) => !!(article.compareDocumentPosition(other) & Node.DOCUMENT_POSITION_FOLLOWING);
    return others.find(after) ?? others[others.length - 1];
};

function ThreadView(props: ThreadProps) {
    const t = useStrings();
    const {capabilities, currentuser, pollinterval} = props;

    const [discussion, setDiscussion] = useState<Discussion>(props.discussion);
    const [posts, setPosts] = useState<Post[]>(props.posts);
    const [ui] = useState(createUiStore);
    const setHighlighted = useCallback((highlighted: number | null) => ui.set({highlighted}), [ui]);
    const [incoming, setIncoming] = useState(0);
    const [refreshing, setRefreshing] = useState(false);
    const [toDelete, setToDelete] = useState<Post | null>(null);
    const [pendingLeave, setPendingLeave] = useState<(() => void) | null>(null);
    const editDirtyRef = useRef(false);
    // Last post received from the server in a full load: own replies added since do not count.
    const loadedRef = useRef(lastId(props.posts));

    const nodesRef = useRef(new Map<number, PostNode>());
    const {root, replies} = useMemo(() => buildTree(posts, nodesRef.current), [posts]);
    const accepted = discussion.isquestion ? posts.find((p) => p.isaccepted) : undefined;
    const acceptedExcerpt = useMemo(() => (accepted ? htmlExcerpt(accepted.message, 180) : ''), [accepted?.message]);
    const participants = useMemo(() => {
        const seen = new Map<number, User>();
        [...posts].reverse().forEach((p) => seen.has(p.author.id) || seen.set(p.author.id, p.author));
        return [...seen.values()];
    }, [posts]);

    // Deep link to a post (#p123).
    useEffect(() => {
        const match = window.location.hash.match(/^#p(\d+)$/);
        if (match) {
            focusPost(Number(match[1]), setHighlighted);
        }
    }, []);

    // Live check for new replies while the page is visible.
    useEffect(() => {
        if (!pollinterval) {
            return undefined;
        }
        const check = () => {
            if (document.visibilityState !== 'visible') {
                return;
            }
            const after = loadedRef.current;
            countNewPosts(discussion.id, after)
                .then(({count}) => {
                    if (after === loadedRef.current) {
                        setIncoming(count);
                    }
                })
                .catch(() => undefined); // Silent: a later check will retry.
        };
        const id = window.setInterval(check, pollinterval * 1000);
        document.addEventListener('visibilitychange', check);
        return () => {
            window.clearInterval(id);
            document.removeEventListener('visibilitychange', check);
        };
    }, [discussion.id, pollinterval]);

    useEffect(() => {
        if (props.cleardraft) {
            clearDraft(props.cleardraft);
        }
    }, [props.cleardraft]);

    /** Reload the thread (which also marks it as read) and go to the first new post. */
    const showIncoming = () => {
        const known = new Set(posts.map((p) => p.id));
        setRefreshing(true);
        getDiscussion(discussion.id, true)
            .then((result) => {
                const last = lastId(result.posts);
                loadedRef.current = last;
                setDiscussion(result.discussion);
                // Keep a reply sent while the thread was loading.
                setPosts((prev) => [...result.posts, ...prev.filter((p) => p.id > last)]);
                setIncoming(0);
                const first = result.posts.find((p) => !known.has(p.id));
                if (first) {
                    focusPost(first.id, setHighlighted);
                }
            })
            .catch(exception)
            .finally(() => setRefreshing(false));
    };

    const replacePost = useCallback((post: Post) => {
        setPosts((prev) => prev.map((p) => (p.id === post.id ? post : p)));
    }, []);

    const reply = useCallback(async(parentid: number, message: string) => {
        try {
            const result = await addPost(discussion.id, parentid, message);
            setPosts((prev) => [...prev, result.post]);
            ui.set({replyingTo: null});
            setDiscussion((prev) => (prev.following ? prev : {...prev, following: true}));
            focusPost(result.post.id, setHighlighted);
        } catch (error) {
            unexpected(error);
            throw error;
        }
    }, [discussion.id, ui, setHighlighted]);

    const update = useCallback(async(post: Post, message: string) => {
        try {
            const result = await updatePost(post.id, message);
            replacePost(result.post);
            ui.set({editing: null});
            window.requestAnimationFrame(() => document.getElementById(`p${post.id}`)?.focus({preventScroll: true}));
            toast(t('postupdated'));
        } catch (error) {
            unexpected(error);
            throw error;
        }
    }, [replacePost, t, ui]);

    const confirmDelete = (post: Post) => {
        deletePost(post.id)
            .then((result) => {
                if (result.discussiondeleted) {
                    window.location.href = result.forumurl;
                    return;
                }
                // Remove the post and its descendants.
                const neighbour = neighbourOf(post.id);
                window.requestAnimationFrame(() => neighbour?.focus());
                setPosts((prev) => {
                    const removed = new Set([post.id]);
                    let changed = true;
                    while (changed) {
                        changed = false;
                        for (const p of prev) {
                            if (!removed.has(p.id) && removed.has(p.parentid)) {
                                removed.add(p.id);
                                changed = true;
                            }
                        }
                    }
                    return prev.filter((p) => !removed.has(p.id));
                });
                if (post.isaccepted) {
                    setDiscussion((prev) => ({...prev, resolved: false}));
                }
                toast(t('postdeleted'));
            })
            .catch(exception);
    };

    const accept = useCallback((post: Post) => {
        toggleAccepted(post.id)
            .then((result) => {
                setPosts((prev) => prev.map((p) => {
                    const isaccepted = p.id === post.id && result.accepted;
                    return p.isaccepted === isaccepted ? p : {...p, isaccepted};
                }));
                setDiscussion((prev) => ({...prev, resolved: result.resolved}));
                toast(result.accepted ? t('answeraccepted') : t('answerunaccepted'));
            })
            .catch(exception);
    }, [t]);

    /** Close the post being edited, after a confirmation if its changes are not saved. */
    const leaveEditing = useCallback((next: () => void) => {
        if (ui.get().editing !== null && editDirtyRef.current) {
            setPendingLeave(() => next);
        } else {
            next();
        }
    }, [ui]);

    const {cmid} = props;
    const canreply = discussion.canreply;
    // Same object as long as nothing in it changes: otherwise every post would be rendered again.
    const actions = useMemo<ThreadActions>(() => ({
        cmid,
        discussionid: discussion.id,
        canreply,
        capabilities,
        currentuser,
        ui,
        setReplyingTo: (id) => leaveEditing(() => ui.set({replyingTo: id, editing: null})),
        setEditing: (id) => leaveEditing(() => ui.set({editing: id, replyingTo: null})),
        setEditDirty: (dirty) => {
            editDirtyRef.current = dirty;
        },
        reply,
        update,
        remove: setToDelete,
        accept,
        replacePost,
    }), [cmid, discussion.id, canreply, capabilities, currentuser, ui, leaveEditing, reply, update, accept, replacePost]);

    const replycount = Math.max(0, posts.length - 1);

    return (
        <ThreadContext.Provider value={actions}>
            <div className="hf hf-thread">
                <ThreadHeader
                    discussion={discussion}
                    forumurl={props.forumurl}
                    replycount={replycount}
                    participants={participants}
                    allowtags={capabilities.allowtags}
                    onChange={setDiscussion}
                />

                {root && (
                    <ol className="hf-thread__list hf-thread__list--opening">
                        <PostItem post={root} variant="opening" />
                    </ol>
                )}

                {accepted && (
                    <a className="hf-answer" href={`#p${accepted.id}`} onClick={(e) => {
                        e.preventDefault();
                        focusPost(accepted.id, setHighlighted);
                    }}>
                        <span className="hf-answer__icon"><Icon name="checkcircle" size={20} /></span>
                        <span className="hf-answer__body">
                            <strong>{t('acceptedanswerby', accepted.author.fullname)}</strong>
                            <span className="hf-answer__excerpt">
                                {acceptedExcerpt}
                            </span>
                        </span>
                        <Icon name="arrowdown" size={16} />
                    </a>
                )}

                <div className="hf-thread__repliesheading">
                    <h3>{t.plural(replycount, 'onereply', 'repliescount', 'noreplies')}</h3>
                </div>

                {replies.length > 0 ? (
                    <ol className="hf-thread__list">
                        {replies.map((node) => <PostItem key={node.post.id} post={node.post} node={node} />)}
                    </ol>
                ) : (
                    <p className="hf-thread__empty">{t('noreplies_help')}</p>
                )}

                {discussion.canreply && root && (
                    <section className="hf-thread__composer" aria-label={t('addreply')}>
                        <Composer
                            draftKey={`reply/${discussion.id}/0`}
                            label={t('addreply')}
                            placeholder={discussion.isquestion ? t('answerplaceholder') : t('replyplaceholder')}
                            submitLabel={t('reply')}
                            user={currentuser}
                            compact
                            onSubmit={(message) => reply(root.id, message)}
                            mentions={{cmid: props.cmid, discussionid: discussion.id}}
                        />
                    </section>
                )}

                {incoming > 0 && (
                    <div className="hf-incoming" role="status">
                        <button type="button" className="hf-incoming__btn" onClick={showIncoming} disabled={refreshing}>
                            <Icon name="arrowdown" size={16} />
                            {t.plural(incoming, 'newreplyone', 'newreplymany')}
                        </button>
                    </div>
                )}

                <ConfirmDialog
                    open={toDelete !== null}
                    title={toDelete?.isfirst ? t('deletediscussion') : t('deletepost')}
                    message={toDelete?.isfirst ? t('deletediscussionconfirm')
                        : t(posts.some((p) => p.parentid === toDelete?.id) ? 'deleteconfirm' : 'deleteconfirmsingle')}
                    confirmLabel={t('delete')}
                    danger
                    onConfirm={() => toDelete && confirmDelete(toDelete)}
                    onClose={() => setToDelete(null)}
                />
                <ConfirmDialog
                    open={pendingLeave !== null}
                    title={t('discardedit')}
                    message={t('discardeditconfirm')}
                    confirmLabel={t('discard')}
                    danger
                    onConfirm={() => pendingLeave?.()}
                    onClose={() => setPendingLeave(null)}
                />
            </div>
        </ThreadContext.Provider>
    );
}

export default function Thread(props: ThreadProps) {
    return (
        <StringsProvider strings={props.strings}>
            <ThreadView {...props} />
        </StringsProvider>
    );
}
