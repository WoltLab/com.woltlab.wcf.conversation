<?php

namespace wcf\data\conversation\message;

use wcf\data\like\Like;
use wcf\data\like\object\AbstractLikeObject;
use wcf\data\reaction\object\IReactionObject;
use wcf\system\user\notification\object\LikeUserNotificationObject;
use wcf\system\user\notification\UserNotificationHandler;
use wcf\system\WCF;

/**
 * Reactable object implementation for conversation messages.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @mixin   ConversationMessage
 * @extends AbstractLikeObject<ConversationMessage>
 */
final class ReactableConversationMessage extends AbstractLikeObject implements IReactionObject
{
    /**
     * @inheritDoc
     */
    protected static $baseClass = ConversationMessage::class;

    #[\Override]
    public function getTitle(): string
    {
        return $this->getDecoratedObject()->getTitle();
    }

    #[\Override]
    public function getURL(): string
    {
        return $this->getDecoratedObject()->getLink();
    }

    #[\Override]
    public function getUserID(): ?int
    {
        return $this->userID;
    }

    #[\Override]
    public function getObjectID(): int
    {
        return $this->messageID;
    }

    #[\Override]
    public function updateLikeCounter(int $cumulativeLikes): void
    {
        ConversationMessageBuilder::forUpdate($this->getDecoratedObject())
            ->setReactions($cumulativeLikes)
            ->update();
    }

    #[\Override]
    public function sendNotification(Like $like): void
    {
        $message = $this->getDecoratedObject();
        if ($message->userID === null || $message->userID === WCF::getUser()->userID) {
            return;
        }

        UserNotificationHandler::getInstance()->fireEvent(
            'reaction',
            'com.woltlab.wcf.conversation.message.reaction.notification',
            new LikeUserNotificationObject($like),
            [$message->userID],
            [
                'objectID' => $message->messageID,
                'conversationID' => $message->conversationID,
            ],
            $message->messageID
        );
    }
}
