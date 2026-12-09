/**
 * Handles the quick reply form of a conversation and inserts the created
 * message into the list of messages.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle tiny
 */
define(["require", "exports", "WoltLabSuite/Core/Component/Ckeditor", "WoltLabSuite/Core/Component/Confirmation", "WoltLabSuite/Core/Component/FormBuilder/Inline", "WoltLabSuite/Core/Component/Snackbar", "WoltLabSuite/Core/Helper/Selector", "WoltLabSuite/Core/Language", "WoltLabSuite/Core/Ui/Scroll", "./NewMessages", "./ParticipantList"], function (require, exports, Ckeditor_1, Confirmation_1, Inline_1, Snackbar_1, Selector_1, Language_1, Scroll_1, NewMessages_1, ParticipantList_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.setup = setup;
    function getCurrentPageNo(listViewId) {
        const pagination = document.getElementById(`${listViewId}_pagination`);
        return pagination?.page ?? 1;
    }
    async function switchPage(listViewId, pageNo) {
        const items = document.getElementById(`${listViewId}_items`);
        const loaded = new Promise((resolve) => {
            items.addEventListener("list-view:items-loaded", () => resolve(), { once: true });
        });
        items.dispatchEvent(new CustomEvent("interaction:switch-page", { detail: { pageNo } }));
        await loaded;
    }
    async function insertMessage(listViewId, conversationId, result) {
        // The author of the reply is no longer an invisible participant, which is
        // also reflected by the list of participants.
        const invisibleParticipantWarnings = document.querySelectorAll(".conversationQuickReply__invisibleParticipantWarning");
        if (invisibleParticipantWarnings.length > 0) {
            invisibleParticipantWarnings.forEach((warning) => {
                warning.remove();
            });
            void (0, ParticipantList_1.reloadParticipantList)(conversationId);
        }
        if (result.pageNo !== getCurrentPageNo(listViewId)) {
            await switchPage(listViewId, result.pageNo);
        }
        else {
            // Messages by other participants may have been written in the meantime,
            // loading all new messages keeps the list free of gaps.
            await (0, NewMessages_1.loadNewMessages)(listViewId, conversationId);
        }
        const message = document.getElementById(`message${result.messageID}`);
        if (message !== null) {
            window.history.replaceState(undefined, "", `#${message.id}`);
            (0, Scroll_1.element)(message);
        }
        (0, Snackbar_1.showDefaultSuccessSnackbar)();
    }
    function focusEditor(formId) {
        const container = document.getElementById(formId);
        if (container === null) {
            return;
        }
        (0, Scroll_1.element)(container, () => {
            (0, Ckeditor_1.getCkeditorById)(`${formId}_message`, false)?.focus(false);
        });
    }
    function hasInput(formId) {
        const ckeditor = (0, Ckeditor_1.getCkeditorById)(`${formId}_message`, false);
        if (ckeditor !== undefined && ckeditor.getHtml() !== "") {
            return true;
        }
        return document.querySelector(`#attachments_${formId}_message .fileList woltlab-core-file`) !== null;
    }
    async function discardReply(handle, formId) {
        if (!hasInput(formId)) {
            return;
        }
        const result = await (0, Confirmation_1.confirmationFactory)()
            .custom((0, Language_1.getPhrase)("wcf.conversation.message.quickReply.discard.confirmMessage"))
            .message((0, Language_1.getPhrase)("wcf.conversation.message.quickReply.discard.confirmMessage.description"));
        if (result) {
            await handle.discard();
        }
    }
    function setup(container, formId, listViewId, endpoint, conversationId) {
        const handle = (0, Inline_1.setupInlineForm)(container, formId, endpoint, (result) => {
            return insertMessage(listViewId, conversationId, result);
        });
        // The button is replaced whenever the form is rendered again.
        (0, Selector_1.wheneverFirstSeen)(`#${formId}_cancelButton`, (button) => {
            button.addEventListener("click", () => {
                void discardReply(handle, formId);
            });
        });
        document.querySelectorAll(".conversationQuickReplyButton").forEach((button) => {
            button.addEventListener("click", () => {
                focusEditor(formId);
            });
        });
    }
});
