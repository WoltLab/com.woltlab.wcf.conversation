<?php

namespace wcf\command\conversation\message;

use wcf\data\conversation\Conversation;
use wcf\data\conversation\ConversationBuilder;
use wcf\data\conversation\message\ConversationMessage;
use wcf\data\conversation\message\ConversationMessageBuilder;
use wcf\event\conversation\message\ConversationMessageUpdated;
use wcf\system\event\EventHandler;
use wcf\system\search\SearchIndexManager;

/**
 * Updates a conversation message.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class UpdateConversationMessage
{
    public function __construct(
        private readonly ConversationMessageBuilder $builder,
    ) {}

    public function __invoke(): ConversationMessage
    {
        $oldMessage = $this->builder->getExistingObject();
        $messageChanged = isset($this->builder->properties['message'])
            && $this->builder->properties['message'] !== $oldMessage->message;

        $message = $this->builder->update();

        if ($oldMessage->attachments !== $message->attachments) {
            ConversationBuilder::forUpdate($this->getConversation($message))
                ->incrementAttachments($message->attachments - $oldMessage->attachments)
                ->update();
        }

        if ($messageChanged) {
            $this->updateSearchIndex($message);
        }

        EventHandler::getInstance()->fire(new ConversationMessageUpdated($message, $this->builder));

        return $message;
    }

    private function updateSearchIndex(ConversationMessage $message): void
    {
        $conversation = $this->getConversation($message);

        SearchIndexManager::getInstance()->set(
            'com.woltlab.wcf.conversation.message',
            $message->messageID,
            $message->message,
            $conversation->firstMessageID === $message->messageID ? $conversation->subject : '',
            $message->time,
            $message->userID,
            $message->username
        );
    }

    private function getConversation(ConversationMessage $message): Conversation
    {
        if (isset($this->builder->conversation)) {
            return $this->builder->conversation;
        }

        return new Conversation($message->conversationID);
    }
}
