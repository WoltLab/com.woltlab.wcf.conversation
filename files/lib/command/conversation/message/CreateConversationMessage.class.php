<?php

namespace wcf\command\conversation\message;

use wcf\command\conversation\UpdateConversationParticipantCounts;
use wcf\data\conversation\Conversation;
use wcf\data\conversation\ConversationBuilder;
use wcf\data\conversation\message\ConversationMessage;
use wcf\data\conversation\message\ConversationMessageBuilder;
use wcf\data\conversation\participant\ConversationParticipantBuilder;
use wcf\event\conversation\message\ConversationMessageCreated;
use wcf\system\event\EventHandler;
use wcf\system\search\SearchIndexManager;
use wcf\system\user\notification\object\ConversationMessageUserNotificationObject;
use wcf\system\user\notification\UserNotificationHandler;
use wcf\system\user\storage\UserStorageHandler;
use wcf\system\WCF;
use wcf\util\UserUtil;

/**
 * Creates a reply to an existing conversation.
 *
 * The first message of a conversation is created together with the
 * conversation through `CreateConversation`.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class CreateConversationMessage
{
    public function __construct(
        private readonly ConversationMessageBuilder $builder,
    ) {}

    public function __invoke(): ConversationMessage
    {
        if (!isset($this->builder->conversation)) {
            throw new \BadMethodCallException("Cannot create a conversation message without a conversation.");
        }

        $conversation = $this->builder->conversation;

        $this->applyDefaults();

        $message = $this->builder->create();

        ConversationBuilder::forUpdate($conversation)
            ->setLastPost($message->messageID, $message->time, $message->userID, $message->username)
            ->incrementReplies(1)
            ->incrementAttachments($message->attachments)
            ->update();

        if ($message->userID !== null) {
            $this->makeAuthorVisible($conversation, $message->userID);
        }

        $this->showHiddenConversation($conversation);

        UserStorageHandler::getInstance()->reset($conversation->getParticipantIDs(), 'unreadConversationCount');

        SearchIndexManager::getInstance()->set(
            'com.woltlab.wcf.conversation.message',
            $message->messageID,
            $message->message,
            '',
            $message->time,
            $message->userID,
            $message->username
        );

        if ($conversation->isDraft === 0) {
            $this->notifyParticipants($conversation, $message);
        }

        EventHandler::getInstance()->fire(new ConversationMessageCreated($message, $this->builder));

        return $message;
    }

    private function applyDefaults(): void
    {
        $properties = $this->builder->properties;

        if (!isset($properties['enableHtml'])) {
            $this->builder->setEnableHtml(true);
        }

        if (!isset($properties['time'])) {
            $this->builder->setTime(\TIME_NOW);
        }

        if (\LOG_IP_ADDRESS === 1) {
            if (!isset($properties['ipAddress'])) {
                $this->builder->setIpAddress(UserUtil::getIpAddress());
            }
        } else {
            $this->builder->setIpAddress('');
        }
    }

    /**
     * Invisible participants become visible once they write a reply.
     */
    private function makeAuthorVisible(Conversation $conversation, int $userID): void
    {
        $participant = $conversation->getOtherParticipant($userID);
        if ($participant === null || $participant->isInvisible === 0) {
            return;
        }

        ConversationParticipantBuilder::forUpdate($participant)
            ->setIsInvisible(false)
            ->update();

        new UpdateConversationParticipantCounts([$conversation->conversationID])();
    }

    /**
     * Shows the conversation again to participants that have hidden it, but
     * not to those that have left it.
     */
    private function showHiddenConversation(Conversation $conversation): void
    {
        $sql = "UPDATE  wcf1_conversation_to_user
                SET     hideConversation = ?
                WHERE   conversationID = ?
                    AND hideConversation = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([
            Conversation::STATE_DEFAULT,
            $conversation->conversationID,
            Conversation::STATE_HIDDEN,
        ]);
    }

    private function notifyParticipants(Conversation $conversation, ConversationMessage $message): void
    {
        $recipientIDs = \array_values(\array_filter(
            $conversation->getParticipantIDs(true),
            static fn(int $participantID) => $participantID !== $message->userID
        ));
        if ($recipientIDs === []) {
            return;
        }

        UserNotificationHandler::getInstance()->fireEvent(
            'conversationMessage',
            'com.woltlab.wcf.conversation.message.notification',
            new ConversationMessageUserNotificationObject($message),
            $recipientIDs
        );
    }
}
