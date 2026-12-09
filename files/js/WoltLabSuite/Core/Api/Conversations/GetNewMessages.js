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
define(["require", "exports", "WoltLabSuite/Core/Ajax/Backend", "WoltLabSuite/Core/Api/Result"], function (require, exports, Backend_1, Result_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.getNewMessages = getNewMessages;
    async function getNewMessages(conversationId, pageNo) {
        const url = new URL(`${window.WSC_RPC_API_URL}core/conversations/${conversationId}/new-messages`);
        url.searchParams.set("pageNo", pageNo.toString());
        return (0, Result_1.fromInfallibleApiRequest)(() => {
            return (0, Backend_1.prepareRequest)(url).get().fetchAsJson();
        });
    }
});
