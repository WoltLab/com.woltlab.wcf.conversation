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

import { prepareRequest } from "WoltLabSuite/Core/Ajax/Backend";
import { listenToCkeditor } from "WoltLabSuite/Core/Component/Ckeditor/Event";
import { setupInlineForm } from "WoltLabSuite/Core/Component/FormBuilder/Inline";
import { showDefaultSuccessSnackbar } from "WoltLabSuite/Core/Component/Snackbar";
import * as DomUtil from "WoltLabSuite/Core/Dom/Util";
import { element as scrollToElement } from "WoltLabSuite/Core/Ui/Scroll";

type ResponseGetForm = {
  form: string;
  formId: string;
};

const editingClassName = "messageListView__item--editing";

// Tracks the items with a pending or active editor to prevent the editor from
// being requested multiple times.
const activeItems = new WeakSet<HTMLElement>();

/**
 * Reloads the item through the list view and resolves once the item has been
 * replaced, the editor remains visible until then.
 */
function refreshItem(item: HTMLElement): Promise<void> {
  return new Promise((resolve) => {
    const observer = new MutationObserver(() => {
      if (!item.isConnected) {
        observer.disconnect();
        resolve();
      }
    });
    observer.observe(item.parentElement!, { childList: true });

    item.dispatchEvent(new CustomEvent("interaction:invalidate", { bubbles: true }));
  });
}

async function beginEdit(item: HTMLElement, endpoint: string): Promise<void> {
  const message = item.querySelector<HTMLElement>(".messageListView__item__message");
  if (message === null || activeItems.has(item)) {
    return;
  }

  activeItems.add(item);

  let response: ResponseGetForm;
  try {
    response = (await prepareRequest(endpoint).get().fetchAsJson()) as ResponseGetForm;
  } catch (error) {
    activeItems.delete(item);

    throw error;
  }

  const { form, formId } = response;

  const editor = document.createElement("div");
  editor.classList.add("messageListView__item__editor");
  message.before(editor);
  DomUtil.setInnerHtml(editor, form);
  item.classList.add(editingClassName);

  const handle = setupInlineForm(editor, formId, endpoint, async () => {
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
      scrollToElement(conversationMessage);
    }

    showDefaultSuccessSnackbar();
  });

  // The cancel button is replaced whenever the form is rendered again.
  editor.addEventListener("click", (event) => {
    const button = (event.target as HTMLElement).closest("button");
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
    listenToCkeditor(textarea).ready(({ ckeditor }) => {
      ckeditor.focus();
    });
  }
}

export function setup(identifier: string, container: HTMLElement): void {
  container.addEventListener("interaction:execute", (event: CustomEvent<Record<string, string>>) => {
    if (event.detail.interaction === identifier) {
      void beginEdit(event.target as HTMLElement, event.detail.endpoint);
    }
  });
}
