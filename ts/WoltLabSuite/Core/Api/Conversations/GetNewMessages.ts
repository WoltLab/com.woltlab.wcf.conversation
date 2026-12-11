/**
 * Renders the items of the given page of the message list view of a
 * conversation and marks the conversation as read up to the rendered messages.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle tiny
 */

import { prepareRequest } from "WoltLabSuite/Core/Ajax/Backend";
import { fromInfallibleApiRequest } from "WoltLabSuite/Core/Api/Result";

export type Response = {
  nextPageNotice: string;
  pageNo: number;
  pages: number;
  template: string;
};

export async function getNewMessages(conversationId: number, pageNo: number): Promise<Response> {
  const url = new URL(`${window.WSC_RPC_API_URL}core/conversations/${conversationId}/new-messages`);
  url.searchParams.set("pageNo", pageNo.toString());

  return fromInfallibleApiRequest<Response>(() => {
    return prepareRequest(url).get().fetchAsJson();
  });
}
