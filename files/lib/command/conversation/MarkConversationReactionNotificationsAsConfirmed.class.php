<?php

namespace wcf\command\conversation;

use wcf\data\conversation\Conversation;
use wcf\data\user\User;
use wcf\system\database\util\PreparedStatementConditionBuilder;
use wcf\system\user\notification\UserNotificationHandler;
use wcf\system\WCF;

/**
 * Marks the notifications about reactions to the messages of a conversation
 * as confirmed for the given user.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class MarkConversationReactionNotificationsAsConfirmed
{
    public function __construct(
        public readonly Conversation $conversation,
        public readonly User $user,
    ) {}

    public function __invoke(): void
    {
        if (\MODULE_LIKE !== 1 || $this->user->userID === 0) {
            return;
        }

        $event = UserNotificationHandler::getInstance()->getEvent(
            'com.woltlab.wcf.conversation.message.reaction.notification',
            'reaction'
        );
        if ($event === null) {
            return;
        }

        $condition = new PreparedStatementConditionBuilder();
        $condition->add('notification.userID = ?', [$this->user->userID]);
        $condition->add('notification.confirmTime = ?', [0]);
        $condition->add('notification.eventID = ?', [$event->eventID]);
        $condition->add("notification.baseObjectID IN (
            SELECT  messageID
            FROM    wcf1_conversation_message
            WHERE   conversationID = ?
        )", [$this->conversation->conversationID]);

        $sql = "SELECT  notificationID
                FROM    wcf1_user_notification notification
                {$condition}";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute($condition->getParameters());
        $notificationIDs = $statement->fetchAll(\PDO::FETCH_COLUMN);

        if ($notificationIDs !== []) {
            UserNotificationHandler::getInstance()->markAsConfirmedByIDs($notificationIDs);
        }
    }
}
