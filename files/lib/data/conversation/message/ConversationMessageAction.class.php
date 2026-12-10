<?php

namespace wcf\data\conversation\message;

use wcf\command\conversation\RebuildConversations;
use wcf\command\reaction\DeleteObjectReactions;
use wcf\command\conversation\UpdateConversationParticipantCounts;
use wcf\data\AbstractDatabaseObjectAction;
use wcf\data\conversation\Conversation;
use wcf\data\conversation\ConversationBuilder;
use wcf\system\attachment\AttachmentHandler;
use wcf\system\exception\IllegalLinkException;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\message\embedded\object\MessageEmbeddedObjectManager;
use wcf\system\message\quote\MessageQuoteManager;
use wcf\system\moderation\queue\ModerationQueueManager;
use wcf\system\search\SearchIndexManager;
use wcf\system\user\notification\object\ConversationMessageUserNotificationObject;
use wcf\system\user\notification\UserNotificationHandler;
use wcf\system\user\storage\UserStorageHandler;
use wcf\system\WCF;
use wcf\util\UserUtil;

/**
 * Executes conversation message-related actions.
 *
 * @author  Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @deprecated 6.3 Use `ConversationMessageBuilder` and commands instead.
 *
 * @extends AbstractDatabaseObjectAction<ConversationMessage, ConversationMessageEditor>
 */
class ConversationMessageAction extends AbstractDatabaseObjectAction
{
    /**
     * @inheritDoc
     */
    protected $className = ConversationMessageEditor::class;

    #[\Override]
    public function validateAction()
    {
        // Only `create`, `update` and `delete` consult the `$permissions*` properties,
        // every other action has to be guarded here.
        if (\MODULE_CONVERSATION === 0) {
            throw new IllegalLinkException();
        }

        if (!WCF::getSession()->hasPermission('user.conversation.canUseConversation')) {
            throw new PermissionDeniedException();
        }

        parent::validateAction();
    }

    /**
     * @deprecated 6.3 Use the `CreateConversationMessage` command instead.
     */
    #[\Override]
    public function create()
    {
        if (!isset($this->parameters['data']['enableHtml'])) {
            $this->parameters['data']['enableHtml'] = 1;
        }

        // count attachments
        if (isset($this->parameters['attachmentHandler'])) {
            $this->parameters['data']['attachments'] = \count($this->parameters['attachmentHandler']);
        }

        if (\LOG_IP_ADDRESS === 1) {
            // add ip address
            if (!isset($this->parameters['data']['ipAddress'])) {
                $this->parameters['data']['ipAddress'] = UserUtil::getIpAddress();
            }
        } else {
            // do not track ip address
            if (isset($this->parameters['data']['ipAddress'])) {
                unset($this->parameters['data']['ipAddress']);
            }
        }

        if (isset($this->parameters['htmlInputProcessor'])) {
            $this->parameters['data']['message'] = $this->parameters['htmlInputProcessor']->getHtml();
        }

        // create message
        $message = parent::create();
        $messageEditor = new ConversationMessageEditor($message);

        // get conversation
        $conversation = ($this->parameters['conversation'] ?? new Conversation($message->conversationID));

        if (($this->parameters['isFirstPost'] ?? false) === false) {
            // update last message
            ConversationBuilder::forUpdate($conversation)
                ->setLastPost($message->messageID, $message->time, $message->userID, $message->username)
                ->incrementReplies(1)
                ->incrementAttachments($message->attachments)
                ->update();

            $participant = $conversation->getOtherParticipant($message->userID);
            if ($participant !== null && $participant->isInvisible === 1) {
                // make invisible participant visible
                $sql = "UPDATE  wcf1_conversation_to_user
                        SET     isInvisible = 0
                        WHERE   participantID = ?
                            AND conversationID = ?";
                $statement = WCF::getDB()->prepare($sql);
                $statement->execute([$message->userID, $conversation->conversationID]);

                new UpdateConversationParticipantCounts([$conversation->conversationID])();
            }

            // reset visibility if it was hidden but not left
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

        // reset storage
        UserStorageHandler::getInstance()->reset($conversation->getParticipantIDs(), 'unreadConversationCount');

        // update search index
        SearchIndexManager::getInstance()->set(
            'com.woltlab.wcf.conversation.message',
            $message->messageID,
            $message->message,
            (bool)($this->parameters['isFirstPost'] ?? false) ? $conversation->subject : '',
            $message->time,
            $message->userID,
            $message->username
        );

        // update attachments
        if (isset($this->parameters['attachmentHandler'])) {
            $this->parameters['attachmentHandler']->updateObjectID($message->messageID);
        }

        // save embedded objects
        if (isset($this->parameters['htmlInputProcessor'])) {
            $this->parameters['htmlInputProcessor']->setObjectID($message->messageID);

            if (MessageEmbeddedObjectManager::getInstance()->registerObjects($this->parameters['htmlInputProcessor'])) {
                $messageEditor->update(['hasEmbeddedObjects' => 1]);
            }
        }

        // clear quotes
        if (isset($this->parameters['removeQuoteIDs']) && $this->parameters['removeQuoteIDs'] !== []) {
            MessageQuoteManager::getInstance()->markQuotesForRemoval($this->parameters['removeQuoteIDs']);
        }

        // fire notification event
        if (($this->parameters['isFirstPost'] ?? false) === false && $conversation->isDraft === 0) {
            // don't notify message author
            $notificationRecipients = \array_diff($conversation->getParticipantIDs(true), [$message->userID]);
            if ($notificationRecipients !== []) {
                UserNotificationHandler::getInstance()->fireEvent(
                    'conversationMessage',
                    'com.woltlab.wcf.conversation.message.notification',
                    new ConversationMessageUserNotificationObject(new ConversationMessage($message->messageID)),
                    $notificationRecipients
                );
            }
        }

        // return new message
        return $message;
    }

    /**
     * @deprecated 6.3 Use the `UpdateConversationMessage` command instead.
     */
    #[\Override]
    public function update()
    {
        // count attachments
        if (isset($this->parameters['attachmentHandler'])) {
            $this->parameters['data']['attachments'] = \count($this->parameters['attachmentHandler']);
        }

        if (isset($this->parameters['htmlInputProcessor'])) {
            $this->parameters['data']['message'] = $this->parameters['htmlInputProcessor']->getHtml();
        }

        parent::update();

        // update search index / embedded objects
        if (isset($this->parameters['data']) && isset($this->parameters['data']['message'])) {
            foreach ($this->getObjects() as $message) {
                $conversation = $message->getConversation();
                SearchIndexManager::getInstance()->set(
                    'com.woltlab.wcf.conversation.message',
                    $message->messageID,
                    $this->parameters['data']['message'],
                    $conversation->firstMessageID === $message->messageID ? $conversation->subject : '',
                    $message->time,
                    $message->userID,
                    $message->username
                );

                if (isset($this->parameters['htmlInputProcessor'])) {
                    $this->parameters['htmlInputProcessor']->setObjectID($message->messageID);

                    if ((bool)$message->hasEmbeddedObjects !== MessageEmbeddedObjectManager::getInstance()->registerObjects($this->parameters['htmlInputProcessor'])) {
                        $message->update(['hasEmbeddedObjects' => $message->hasEmbeddedObjects === 1 ? 0 : 1]);
                    }
                }
            }
        }
    }

    /**
     * @deprecated 6.3 Use the `DeleteConversationMessages` command instead.
     */
    #[\Override]
    public function delete()
    {
        $count = parent::delete();

        $attachmentMessageIDs = $conversationIDs = [];
        foreach ($this->getObjects() as $message) {
            if (!\in_array($message->conversationID, $conversationIDs, true)) {
                $conversationIDs[] = $message->conversationID;
            }

            if ($message->attachments !== 0) {
                $attachmentMessageIDs[] = $message->messageID;
            }
        }

        // rebuild conversations
        new RebuildConversations($conversationIDs)();

        if ($this->objectIDs !== []) {
            // delete notifications
            UserNotificationHandler::getInstance()
                ->removeNotifications('com.woltlab.wcf.conversation.message.notification', $this->objectIDs);

            // delete reactions
            new DeleteObjectReactions('com.woltlab.wcf.conversation.message.reaction', $this->objectIDs)();

            // update search index
            SearchIndexManager::getInstance()->delete('com.woltlab.wcf.conversation.message', $this->objectIDs);

            // update embedded objects
            MessageEmbeddedObjectManager::getInstance()
                ->removeObjects('com.woltlab.wcf.conversation.message', $this->objectIDs);

            // remove moderation queues
            ModerationQueueManager::getInstance()
                ->removeQueues('com.woltlab.wcf.conversation.message', $this->objectIDs);
        }

        // remove attachments
        if ($attachmentMessageIDs !== []) {
            AttachmentHandler::removeAttachments('com.woltlab.wcf.conversation.message', $attachmentMessageIDs);
        }

        return $count;
    }
}
