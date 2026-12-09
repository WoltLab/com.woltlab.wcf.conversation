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
define(["require", "exports", "WoltLabSuite/Core/Ajax/Backend", "WoltLabSuite/Core/Api/Result"], function (require, exports, Backend_1, Result_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.getNewMessagesCount = getNewMessagesCount;
    async function getNewMessagesCount(conversationId, lastMessageTime) {
        const url = new URL(`${window.WSC_RPC_API_URL}core/conversations/${conversationId}/new-messages/count`);
        url.searchParams.set("lastMessageTime", lastMessageTime.toString());
        let response;
        try {
            response = (await (0, Backend_1.prepareRequest)(url).get().disableLoadingIndicator().fetchAsJson());
        }
        catch (e) {
            return (0, Result_1.apiResultFromError)(e);
        }
        return (0, Result_1.apiResultFromValue)(response.count);
    }
});
