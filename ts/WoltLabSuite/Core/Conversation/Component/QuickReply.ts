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

import { getCkeditorById } from "WoltLabSuite/Core/Component/Ckeditor";
import { confirmationFactory } from "WoltLabSuite/Core/Component/Confirmation";
import { InlineFormHandle, setupInlineForm } from "WoltLabSuite/Core/Component/FormBuilder/Inline";
import { showDefaultSuccessSnackbar } from "WoltLabSuite/Core/Component/Snackbar";
import { wheneverFirstSeen } from "WoltLabSuite/Core/Helper/Selector";
import { getPhrase } from "WoltLabSuite/Core/Language";
import { element as scrollToElement } from "WoltLabSuite/Core/Ui/Scroll";
import { loadNewMessages } from "./NewMessages";
import { reloadParticipantList } from "./ParticipantList";

type QuickReplyResult = {
  messageID: number;
  pageNo: number;
};

function getCurrentPageNo(listViewId: string): number {
  const pagination = document.getElementById(`${listViewId}_pagination`) as WoltlabCorePaginationElement | null;

  return pagination?.page ?? 1;
}

async function switchPage(listViewId: string, pageNo: number): Promise<void> {
  const items = document.getElementById(`${listViewId}_items`)!;
  const loaded = new Promise<void>((resolve) => {
    items.addEventListener("list-view:items-loaded", () => resolve(), { once: true });
  });
  items.dispatchEvent(new CustomEvent("interaction:switch-page", { detail: { pageNo } }));

  await loaded;
}

async function insertMessage(listViewId: string, conversationId: number, result: QuickReplyResult): Promise<void> {
  // The author of the reply is no longer an invisible participant, which is
  // also reflected by the list of participants.
  const invisibleParticipantWarnings = document.querySelectorAll(
    ".conversationQuickReply__invisibleParticipantWarning",
  );
  if (invisibleParticipantWarnings.length > 0) {
    invisibleParticipantWarnings.forEach((warning) => {
      warning.remove();
    });

    void reloadParticipantList(conversationId);
  }

  if (result.pageNo !== getCurrentPageNo(listViewId)) {
    await switchPage(listViewId, result.pageNo);
  } else {
    // Messages by other participants may have been written in the meantime,
    // loading all new messages keeps the list free of gaps.
    await loadNewMessages(listViewId, conversationId);
  }

  const message = document.getElementById(`message${result.messageID}`);
  if (message !== null) {
    window.history.replaceState(undefined, "", `#${message.id}`);
    scrollToElement(message);
  }

  showDefaultSuccessSnackbar();
}

function focusEditor(formId: string): void {
  const container = document.getElementById(formId);
  if (container === null) {
    return;
  }

  scrollToElement(container, () => {
    getCkeditorById(`${formId}_message`, false)?.focus(false);
  });
}

function hasInput(formId: string): boolean {
  const ckeditor = getCkeditorById(`${formId}_message`, false);
  if (ckeditor !== undefined && ckeditor.getHtml() !== "") {
    return true;
  }

  return document.querySelector(`#attachments_${formId}_message .fileList woltlab-core-file`) !== null;
}

async function discardReply(handle: InlineFormHandle, formId: string): Promise<void> {
  if (!hasInput(formId)) {
    return;
  }

  const result = await confirmationFactory()
    .custom(getPhrase("wcf.conversation.message.quickReply.discard.confirmMessage"))
    .message(getPhrase("wcf.conversation.message.quickReply.discard.confirmMessage.description"));
  if (result) {
    await handle.discard();
  }
}

export function setup(
  container: HTMLElement,
  formId: string,
  listViewId: string,
  endpoint: string,
  conversationId: number,
): void {
  const handle = setupInlineForm<QuickReplyResult>(container, formId, endpoint, (result) => {
    return insertMessage(listViewId, conversationId, result);
  });

  // The button is replaced whenever the form is rendered again.
  wheneverFirstSeen(`#${formId}_cancelButton`, (button) => {
    button.addEventListener("click", () => {
      void discardReply(handle, formId);
    });
  });

  document.querySelectorAll<HTMLButtonElement>(".conversationQuickReplyButton").forEach((button) => {
    button.addEventListener("click", () => {
      focusEditor(formId);
    });
  });
}
