/**
 * Updates the list of participants that is shown on the page of a conversation.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle tiny
 */
define(["require", "exports", "../../Api/Conversations/GetParticipantList"], function (require, exports, GetParticipantList_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.reloadParticipantList = reloadParticipantList;
    /**
     * Renders the list of participants again, e.g. after a participant has been
     * added or an invisible participant has become visible.
     */
    async function reloadParticipantList(conversationId) {
        const response = await (0, GetParticipantList_1.getParticipantList)(conversationId);
        // Ignore all errors, the outdated list remains usable.
        if (!response.ok) {
            return;
        }
        const participantList = document.querySelector(".conversationParticipantList");
        if (participantList !== null) {
            participantList.outerHTML = response.value;
        }
    }
});
