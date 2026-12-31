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
 * Lightweight AJAX reaction toggling.
 *
 * Calls the mod_hiveforum_toggle_reaction external function (see classes/external/toggle_reaction.php).
 *
 * @module     mod_hiveforum/reactions
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import Templates from 'core/templates';

const SELECTORS = {
    REACTION_BUTTON: '[data-action="hiveforum-react"]',
    REPLY_TRIGGER: '.hiveforum-reply-trigger',
    EDIT_TRIGGER: '.hiveforum-edit-trigger',
    DELETE_TRIGGER: '.hiveforum-delete-trigger',
};

const toggleReaction = (postid, reactiontype) => {
    return Ajax.call([{
        methodname: 'mod_hiveforum_toggle_reaction',
        args: {postid, reactiontype},
    }])[0];
};

/**
 * Render a template and insert it right after the reference element.
 *
 * @param {HTMLElement} reference Element after which the rendered template is inserted.
 * @param {String} template Template name.
 * @param {Object} context Template context.
 * @returns {Promise}
 */
const renderAfter = (reference, template, context) => {
    const placeholder = document.createElement('div');
    reference.after(placeholder);
    return Templates.renderForPromise(template, context)
        .then(({html, js}) => Templates.replaceNode(placeholder, html, js))
        .catch((error) => {
            placeholder.remove();
            return Notification.exception(error);
        });
};

const handleReply = (trigger) => {
    const postid = trigger.dataset.postid;
    const postContainer = trigger.closest('.hiveforum-post');
    const existingForm = postContainer.parentElement.querySelector(`.hiveforum-reply-form[data-parent="${postid}"]`);

    if (existingForm) {
        existingForm.remove();
        return;
    }

    const context = {
        actionurl: `${M.cfg.wwwroot}/mod/hiveforum/post.php`,
        discussionid: parseInt(new URLSearchParams(window.location.search).get('d'), 10) || 0,
        parentid: parseInt(postid, 10),
        sesskey: M.cfg.sesskey,
    };

    renderAfter(postContainer, 'mod_hiveforum/reply_form', context).then(() => {
        const form = postContainer.parentElement.querySelector(`.hiveforum-reply-form[data-parent="${context.parentid}"]`);
        form?.querySelector('textarea').focus();
        return form;
    }).catch(Notification.exception);
};

const handleEdit = (trigger) => {
    const postid = trigger.dataset.postid;
    const postBody = trigger.closest('.hiveforum-post-body');
    const messageContainer = postBody.querySelector('.hiveforum-post-message');
    const existingForm = postBody.querySelector('.hiveforum-edit-form');

    if (existingForm) {
        existingForm.remove();
        messageContainer.style.display = 'block';
        return;
    }

    const context = {
        actionurl: `${M.cfg.wwwroot}/mod/hiveforum/post.php`,
        postid: parseInt(postid, 10),
        sesskey: M.cfg.sesskey,
        message: messageContainer.dataset.rawmessage || messageContainer.innerText,
    };

    messageContainer.style.display = 'none';
    renderAfter(messageContainer, 'mod_hiveforum/edit_form', context).then(() => {
        const form = postBody.querySelector('.hiveforum-edit-form');
        if (!form) {
            messageContainer.style.display = 'block';
            return null;
        }
        form.querySelector('textarea').focus();
        form.querySelector('.hiveforum-edit-cancel').addEventListener('click', () => {
            form.remove();
            messageContainer.style.display = 'block';
        });
        return form;
    }).catch(Notification.exception);
};

const handleDelete = (trigger) => {
    const postid = trigger.dataset.postid;
    const confirmMessage = M.util.get_string('deleteconfirm', 'hiveforum');
    if (confirm(confirmMessage)) {
        const sesskey = M.cfg.sesskey;
        window.location.href = `${M.cfg.wwwroot}/mod/hiveforum/post.php?delete=${postid}&sesskey=${sesskey}`;
    }
};

export const init = () => {
    document.addEventListener('click', (e) => {
        const reactionBtn = e.target.closest(SELECTORS.REACTION_BUTTON);
        if (reactionBtn) {
            e.preventDefault();
            const postid = parseInt(reactionBtn.dataset.postid, 10);
            const reactiontype = reactionBtn.dataset.reactiontype;
            const countEl = reactionBtn.querySelector('.hiveforum-reaction-count');

            reactionBtn.classList.toggle('is-active');

            toggleReaction(postid, reactiontype).then((result) => {
                if (countEl) {
                    countEl.textContent = result.count;
                }
                return result;
            }).catch((error) => {
                reactionBtn.classList.toggle('is-active'); // Revert optimistic UI on failure.
                Notification.exception(error);
            });
            return;
        }

        const replyTrigger = e.target.closest(SELECTORS.REPLY_TRIGGER);
        if (replyTrigger) {
            e.preventDefault();
            handleReply(replyTrigger);
            return;
        }

        const editTrigger = e.target.closest(SELECTORS.EDIT_TRIGGER);
        if (editTrigger) {
            e.preventDefault();
            handleEdit(editTrigger);
            return;
        }

        const deleteTrigger = e.target.closest(SELECTORS.DELETE_TRIGGER);
        if (deleteTrigger) {
            e.preventDefault();
            handleDelete(deleteTrigger);
            return;
        }
    });
};
