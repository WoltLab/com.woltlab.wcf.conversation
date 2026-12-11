/**
 * Checks for new messages whenever the last message on the last page of a
 * conversation becomes visible, or the page becomes visible again while the
 * last message is shown, and offers to load them into the message list view.
 *
 * The active page is rendered again, the messages that are already shown are
 * kept and everything after the last of them is replaced with the freshly
 * rendered tail. Besides the messages, the list contains modification log
 * entries and the separator of the new messages. The entries of the log that
 * followed the last message are rendered again as part of the tail, which
 * keeps the message numbers and the log entries consistent without touching
 * the messages the user interacts with.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle tiny
 */

import { createFragmentFromHtml } from "WoltLabSuite/Core/Dom/Util";
import { trigger as triggerDomChange } from "WoltLabSuite/Core/Dom/Change/Listener";
import { promiseMutex } from "WoltLabSuite/Core/Helper/PromiseMutex";
import { getPhrase } from "WoltLabSuite/Core/Language";
import { poll as pollNotifications } from "WoltLabSuite/Core/Notification/Handler";
import { getNewMessages } from "../../Api/Conversations/GetNewMessages";
import { getNewMessagesCount } from "../../Api/Conversations/GetNewMessagesCount";

let notice: HTMLElement | null = null;
let observer: IntersectionObserver | undefined = undefined;
let isLastMessageVisible = false;
let nextPageNo: number | undefined = undefined;
let context: { listViewId: string; conversationId: number } | undefined = undefined;
let referenceTime = 0;

function getItemsElement(listViewId: string): HTMLElement {
  return document.getElementById(`${listViewId}_items`)!;
}

function getPagination(listViewId: string): WoltlabCorePaginationElement | null {
  return document.getElementById(`${listViewId}_pagination`) as WoltlabCorePaginationElement | null;
}

function isLastPage(listViewId: string): boolean {
  const pagination = getPagination(listViewId);
  if (pagination === null) {
    return true;
  }

  return pagination.page >= Math.max(1, pagination.count);
}

function getLastMessage(items: HTMLElement): HTMLElement | undefined {
  return Array.from(items.querySelectorAll<HTMLElement>(":scope > .listView__item")).pop();
}

/**
 * Returns the time after which messages are new, which is the time of the
 * last message that is shown. Without any messages, the reference time
 * provided by the page is used instead.
 */
function getLastMessageTime(items: HTMLElement): number {
  let lastMessageTime = referenceTime;
  items.querySelectorAll<HTMLElement>(":scope > .listView__item[data-time]").forEach((message) => {
    lastMessageTime = Math.max(lastMessageTime, parseInt(message.dataset.time!, 10));
  });

  return lastMessageTime;
}

function hideNotice(): void {
  if (notice !== null) {
    notice.hidden = true;
  }

  nextPageNo = undefined;
}

function showNotice(html: string): void {
  if (notice === null) {
    return;
  }

  notice.querySelector("button")!.innerHTML = html;
  notice.hidden = false;
}

/**
 * Replaces everything after the last message that is currently shown with
 * the nodes that follow the same message in the given template. Returns false
 * if no message is shown or if that message is no longer part of the template.
 */
function insertNewItems(items: HTMLElement, template: string): boolean {
  const lastMessage = getLastMessage(items);
  if (lastMessage === undefined) {
    return false;
  }

  const fragment = createFragmentFromHtml(template);
  const anchor = fragment.getElementById(lastMessage.id);
  if (anchor === null || anchor.parentNode !== fragment) {
    return false;
  }

  const newNodes: Node[] = [];
  for (let node = anchor.nextSibling; node !== null; node = node.nextSibling) {
    newNodes.push(node);
  }

  const hasSeparator = newNodes.some(
    (node) => node instanceof HTMLElement && node.classList.contains("messageListView__separator"),
  );
  if (hasSeparator) {
    items.querySelectorAll(":scope > .messageListView__separator").forEach((separator) => {
      separator.remove();
    });
  }

  // Removes the trailing modification log entries, they are part of the new
  // nodes again.
  while (lastMessage.nextSibling !== null) {
    lastMessage.nextSibling.remove();
  }
  items.append(...newNodes);
  items.dispatchEvent(new CustomEvent("interaction:refresh-selection"));

  return true;
}

/**
 * Loads the messages that have been written after the last message that is
 * shown and that fit on the active page.
 */
export async function loadNewMessages(listViewId: string, conversationId: number): Promise<void> {
  const items = getItemsElement(listViewId);
  const pageNo = getPagination(listViewId)?.page ?? 1;

  const result = await getNewMessages(conversationId, pageNo);

  hideNotice();

  if (!insertNewItems(items, result.template)) {
    // The list was empty or the messages on the active page have changed in
    // the meantime.
    const loaded = new Promise<void>((resolve) => {
      items.addEventListener("list-view:items-loaded", () => resolve(), { once: true });
    });
    items.dispatchEvent(new CustomEvent("interaction:invalidate-all"));
    await loaded;

    return;
  }

  // The appended messages may have pushed the remaining messages onto a new page.
  items.dispatchEvent(new CustomEvent("interaction:update-page-count", { detail: { count: result.pages } }));

  triggerDomChange();

  // Loading new messages implicitly marks the notifications for these
  // messages as read. This can cause the UI to be out of sync when the
  // notifications are accessed before the new message is loaded.
  pollNotifications();

  if (result.nextPageNotice !== "") {
    nextPageNo = result.pageNo + 1;
    showNotice(result.nextPageNotice);
  } else {
    observeLastMessage(listViewId, true);
  }
}

// The mutex prevents concurrent requests, a check is dropped while the
// previous one is pending.
const queryNewMessagesCount = promiseMutex(async (listViewId: string, conversationId: number): Promise<void> => {
  const items = getItemsElement(listViewId);
  const lastMessageTime = getLastMessageTime(items);
  if (lastMessageTime === 0) {
    // No message is shown and there is no reference time.
    return;
  }

  const result = await getNewMessagesCount(conversationId, lastMessageTime);

  // The result is outdated if messages have been loaded in the meantime.
  if (getLastMessageTime(items) !== lastMessageTime || nextPageNo !== undefined) {
    return;
  }

  // Ignore all errors, because this is a passive request.
  if (result.ok && result.value > 0) {
    showNotice(getPhrase("wcf.conversation.message.newMessages", { newMessagesCount: result.value }));
  }
});

/**
 * Checks for new messages on demand, for example when a push message reports
 * a new message. Does nothing unless the last page of the conversation is
 * shown and the new messages fit on it.
 */
export function checkForNewMessages(): void {
  if (context === undefined || !isLastPage(context.listViewId) || nextPageNo !== undefined) {
    return;
  }

  queryNewMessagesCount(context.listViewId, context.conversationId);
}

/**
 * Checks for new messages whenever the last message on the last page becomes
 * visible, the observer follows the list when it is rendered again or when new
 * messages are appended.
 *
 * The messages have just been rendered if `skipVisibleLastMessage` is set, a
 * last message that is already visible is skipped until it becomes visible
 * again.
 */
function observeLastMessage(listViewId: string, skipVisibleLastMessage = false): void {
  observer?.disconnect();
  observer = undefined;
  isLastMessageVisible = false;

  if (!isLastPage(listViewId)) {
    return;
  }

  // The list view is hidden while it is empty, the empty list as a whole
  // takes the role of the last message then.
  const items = getItemsElement(listViewId);
  const lastMessage = getLastMessage(items) ?? (referenceTime > 0 ? items.closest(".listView") : null);
  if (!lastMessage) {
    return;
  }

  let isInitialCallback = true;
  observer = new IntersectionObserver((entries) => {
    const wasVisible = isLastMessageVisible;
    isLastMessageVisible = entries[entries.length - 1].isIntersecting;

    const skip = isInitialCallback && skipVisibleLastMessage;
    isInitialCallback = false;

    if (isLastMessageVisible && !wasVisible && !skip) {
      checkForNewMessages();
    }
  });
  observer.observe(lastMessage);
}

/**
 * Sets up the check for new messages. The reference time is used while no
 * message is shown, the messages written after it are new.
 */
export function setup(listViewId: string, conversationId: number, lastMessageReferenceTime = 0): void {
  context = { listViewId, conversationId };
  referenceTime = lastMessageReferenceTime;
  notice = document.getElementById("conversationNewMessages");

  const load = promiseMutex(() => loadNewMessages(listViewId, conversationId));
  notice?.querySelector("button")!.addEventListener("click", () => {
    if (nextPageNo !== undefined) {
      getItemsElement(listViewId).dispatchEvent(
        new CustomEvent("interaction:switch-page", { detail: { pageNo: nextPageNo } }),
      );
      hideNotice();
    } else {
      load();
    }
  });

  getItemsElement(listViewId).addEventListener("list-view:items-loaded", () => {
    hideNotice();
    observeLastMessage(listViewId, true);
  });

  // Messages may have been written while the page was in the background.
  document.addEventListener("visibilitychange", () => {
    if (document.visibilityState === "visible" && isLastMessageVisible) {
      checkForNewMessages();
    }
  });

  observeLastMessage(listViewId);
}
