<?php

namespace wcf\command\conversation\message;

use wcf\command\conversation\RebuildConversations;
use wcf\command\reaction\DeleteObjectReactions;
use wcf\data\conversation\message\ConversationMessage;
use wcf\data\conversation\message\ConversationMessageBuilder;
use wcf\event\conversation\message\ConversationMessagesDeleted;
use wcf\event\conversation\message\ConversationMessagesDeleting;
use wcf\system\attachment\AttachmentHandler;
use wcf\system\event\EventHandler;
use wcf\system\message\embedded\object\MessageEmbeddedObjectManager;
use wcf\system\moderation\queue\ModerationQueueManager;
use wcf\system\search\SearchIndexManager;
use wcf\system\user\notification\UserNotificationHandler;

/**
 * Deletes conversation messages permanently.
 *
 * The affected conversations are rebuilt afterwards, conversations that no
 * longer contain any messages are deleted. If `$updateConversations` is
 * `false`, the caller is responsible for updating or deleting the
 * conversations.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class DeleteConversationMessages
{
    /**
     * @param list<ConversationMessage> $messages
     */
    public function __construct(
        private readonly array $messages,
        private readonly bool $updateConversations = true,
    ) {}

    public function __invoke(): void
    {
        if ($this->messages === []) {
            return;
        }

        EventHandler::getInstance()->fire(new ConversationMessagesDeleting($this->messages));

        $messageIDs = [];
        $conversationIDs = [];
        $attachmentMessageIDs = [];
        foreach ($this->messages as $message) {
            $messageIDs[] = $message->messageID;
            $conversationIDs[] = $message->conversationID;

            if ($message->attachments !== 0) {
                $attachmentMessageIDs[] = $message->messageID;
            }
        }

        ConversationMessageBuilder::deleteAll($messageIDs);

        if ($this->updateConversations) {
            new RebuildConversations(\array_values(\array_unique($conversationIDs)))();
        }

        UserNotificationHandler::getInstance()
            ->removeNotifications('com.woltlab.wcf.conversation.message.notification', $messageIDs);
        new DeleteObjectReactions('com.woltlab.wcf.conversation.message.reaction', $messageIDs)();
        SearchIndexManager::getInstance()->delete('com.woltlab.wcf.conversation.message', $messageIDs);
        MessageEmbeddedObjectManager::getInstance()
            ->removeObjects('com.woltlab.wcf.conversation.message', $messageIDs);
        ModerationQueueManager::getInstance()->removeQueues('com.woltlab.wcf.conversation.message', $messageIDs);

        if ($attachmentMessageIDs !== []) {
            AttachmentHandler::removeAttachments('com.woltlab.wcf.conversation.message', $attachmentMessageIDs);
        }

        EventHandler::getInstance()->fire(new ConversationMessagesDeleted($this->messages));
    }
}
