<?php

namespace wcf\system\user\notification\event;

use wcf\data\conversation\message\ConversationMessage;
use wcf\data\conversation\message\ReactableConversationMessage;
use wcf\data\user\UserProfile;
use wcf\system\cache\runtime\ConversationMessageRuntimeCache;
use wcf\system\user\notification\object\IUserNotificationObject;
use wcf\system\user\notification\object\LikeUserNotificationObject;

/**
 * User notification event for reactions to conversation messages.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @method  LikeUserNotificationObject  getUserNotificationObject()
 */
final class ConversationMessageReactionUserNotificationEvent extends AbstractSharedUserNotificationEvent implements
    ITestableUserNotificationEvent
{
    use TTestableLikeUserNotificationEvent {
        TTestableLikeUserNotificationEvent::canBeTriggeredByGuests insteadof TTestableUserNotificationEvent;
    }
    use TTestableConversationRelatedUserNotificationEvent;
    use TTestableUserNotificationEvent;
    use TReactionUserNotificationEvent;

    /**
     * @inheritDoc
     */
    protected $stackable = true;

    #[\Override]
    protected function prepare(): void
    {
        ConversationMessageRuntimeCache::getInstance()->cacheObjectID($this->additionalData['objectID']);
    }

    private function getConversationMessage(): ?ConversationMessage
    {
        return ConversationMessageRuntimeCache::getInstance()->getObject($this->additionalData['objectID']);
    }

    #[\Override]
    public function getTitle(): string
    {
        $count = \count($this->getAuthors());
        if ($count > 1) {
            return $this->getLanguage()->getDynamicVariable(
                'wcf.user.notification.conversation.message.reaction.title.stacked',
                [
                    'count' => $count,
                    'timesTriggered' => $this->notification->timesTriggered,
                ]
            );
        }

        return $this->getLanguage()->getDynamicVariable('wcf.user.notification.conversation.message.reaction.title');
    }

    #[\Override]
    public function getMessage(): string
    {
        $authors = \array_values($this->getAuthors());
        $count = \count($authors);

        if ($count > 1) {
            return $this->getLanguage()->getDynamicVariable(
                'wcf.user.notification.conversation.message.reaction.message.stacked',
                [
                    'authorList' => $this->getLanguage()->getDynamicVariable(
                        'wcf.user.notification.stacked.authorList',
                        [
                            'authors' => $authors,
                            'count' => $count,
                            'others' => $count - 1,
                        ]
                    ),
                    'message' => $this->getConversationMessage(),
                    'reaction' => $this->getSingleReaction(),
                ]
            );
        }

        return $this->getLanguage()->getDynamicVariable(
            'wcf.user.notification.conversation.message.reaction.message',
            [
                'author' => $this->author,
                'message' => $this->getConversationMessage(),
                'reaction' => $this->getSingleReaction(),
            ]
        );
    }

    #[\Override]
    public function getEmailMessage(string $notificationType = 'instant'): string
    {
        // not supported
        return '';
    }

    #[\Override]
    public function supportsEmailNotification(): false
    {
        return false;
    }

    #[\Override]
    public function getLink(): string
    {
        return $this->getConversationMessage()->getLink();
    }

    #[\Override]
    public function getEventHash(): string
    {
        return \sha1($this->eventID . '-' . $this->additionalData['objectID']);
    }

    #[\Override]
    public function checkAccess(): bool
    {
        return $this->getConversationMessage()?->canRead() ?? false;
    }

    #[\Override]
    public static function getTestAdditionalData(IUserNotificationObject $object)
    {
        $reactableMessage = self::getTestLikeObject($object);
        \assert($reactableMessage instanceof ReactableConversationMessage);

        return [
            'objectID' => $reactableMessage->messageID,
            'conversationID' => $reactableMessage->conversationID,
        ];
    }

    /**
     * @return ReactableConversationMessage
     */
    protected static function createTestLikeObject(UserProfile $recipient, UserProfile $author)
    {
        // The reacting user starts the conversation, the recipient writes the
        // message that receives the reaction.
        return new ReactableConversationMessage(
            self::createTestConversationMessage($author, $recipient)
        );
    }

    /**
     * @return string
     */
    protected static function getTestLikeableObjectTypeName()
    {
        return 'com.woltlab.wcf.conversation.message.reaction';
    }
}
