/**
 * Handles the interaction that edits a conversation message with an inline
 * editor that temporarily replaces the message.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle tiny
 */
define(["require", "exports", "tslib", "WoltLabSuite/Core/Ajax/Backend", "WoltLabSuite/Core/Component/Ckeditor/Event", "WoltLabSuite/Core/Component/FormBuilder/Inline", "WoltLabSuite/Core/Component/Snackbar", "WoltLabSuite/Core/Dom/Util", "WoltLabSuite/Core/Ui/Scroll"], function (require, exports, tslib_1, Backend_1, Event_1, Inline_1, Snackbar_1, DomUtil, Scroll_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.setup = setup;
    DomUtil = tslib_1.__importStar(DomUtil);
    const editingClassName = "messageListView__item--editing";
    // Tracks the items with a pending or active editor to prevent the editor from
    // being requested multiple times.
    const activeItems = new WeakSet();
    /**
     * Reloads the item through the list view and resolves once the item has been
     * replaced, the editor remains visible until then.
     */
    function refreshItem(item) {
        return new Promise((resolve) => {
            const observer = new MutationObserver(() => {
                if (!item.isConnected) {
                    observer.disconnect();
                    resolve();
                }
            });
            observer.observe(item.parentElement, { childList: true });
            item.dispatchEvent(new CustomEvent("interaction:invalidate", { bubbles: true }));
        });
    }
    async function beginEdit(item, endpoint) {
        const message = item.querySelector(".messageListView__item__message");
        if (message === null || activeItems.has(item)) {
            return;
        }
        activeItems.add(item);
        let response;
        try {
            response = (await (0, Backend_1.prepareRequest)(endpoint).get().fetchAsJson());
        }
        catch (error) {
            activeItems.delete(item);
            throw error;
        }
        const { form, formId } = response;
        const editor = document.createElement("div");
        editor.classList.add("messageListView__item__editor");
        message.before(editor);
        DomUtil.setInnerHtml(editor, form);
        item.classList.add(editingClassName);
        const handle = (0, Inline_1.setupInlineForm)(editor, formId, endpoint, async () => {
            // The form must be destroyed while it is still part of the document,
            // because unregistering the form looks up its element. The inline form
            // destroys it again after this callback, which does nothing then.
            await handle.destroy();
            editor.append(document.createElement("woltlab-core-loading-indicator"));
            // The editor is replaced together with the message, which also reflects
            // changes of the edit note and the attachments.
            await refreshItem(item);
            const conversationMessage = document.getElementById(item.id);
            if (conversationMessage !== null) {
                (0, Scroll_1.element)(conversationMessage);
            }
            (0, Snackbar_1.showDefaultSuccessSnackbar)();
        });
        // The cancel button is replaced whenever the form is rendered again.
        editor.addEventListener("click", (event) => {
            const button = event.target.closest("button");
            if (button?.id !== `${formId}_cancelButton`) {
                return;
            }
            void handle.destroy().then(() => {
                editor.remove();
                item.classList.remove(editingClassName);
                activeItems.delete(item);
            });
        });
        const textarea = document.getElementById(`${formId}_message`);
        if (textarea !== null) {
            (0, Event_1.listenToCkeditor)(textarea).ready(({ ckeditor }) => {
                ckeditor.focus();
            });
        }
    }
    function setup(identifier, container) {
        container.addEventListener("interaction:execute", (event) => {
            if (event.detail.interaction === identifier) {
                void beginEdit(event.target, event.detail.endpoint);
            }
        });
    }
});
