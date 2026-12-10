/**
 * Checks whether the given users can be added as participants of a conversation.
 *
 * @author  Marcel Werk
 * @copyright  2001-2026 WoltLab GmbH
 * @license  GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 */

import { prepareRequest } from "WoltLabSuite/Core/Ajax/Backend";
import { ApiResult, apiResultFromError, apiResultFromValue } from "WoltLabSuite/Core/Api/Result";

export type ParticipantError = {
  username: string;
  message: string;
};

type Response = {
  errors: ParticipantError[];
};

export async function validateParticipants(usernames: string[]): Promise<ApiResult<ParticipantError[]>> {
  let response: Response;
  try {
    response = (await prepareRequest(`${window.WSC_RPC_API_URL}core/conversations/participants/validate`)
      .post({ usernames })
      .fetchAsJson()) as Response;
  } catch (e) {
    return apiResultFromError(e);
  }

  return apiResultFromValue(response.errors);
}
