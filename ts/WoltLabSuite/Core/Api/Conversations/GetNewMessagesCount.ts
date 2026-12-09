/**
 * Returns the number of messages in a conversation that have been written
 * after the given time and that are visible to the active user.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle tiny
 */

import { prepareRequest } from "WoltLabSuite/Core/Ajax/Backend";
import { ApiResult, apiResultFromError, apiResultFromValue } from "WoltLabSuite/Core/Api/Result";

type Response = {
  count: number;
};

export async function getNewMessagesCount(conversationId: number, lastMessageTime: number): Promise<ApiResult<number>> {
  const url = new URL(`${window.WSC_RPC_API_URL}core/conversations/${conversationId}/new-messages/count`);
  url.searchParams.set("lastMessageTime", lastMessageTime.toString());

  let response: Response;
  try {
    response = (await prepareRequest(url).get().disableLoadingIndicator().fetchAsJson()) as Response;
  } catch (e) {
    return apiResultFromError(e);
  }

  return apiResultFromValue(response.count);
}
