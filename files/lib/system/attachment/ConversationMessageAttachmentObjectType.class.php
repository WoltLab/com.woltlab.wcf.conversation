<?php

namespace wcf\system\attachment;

use wcf\data\conversation\message\ConversationMessage;
use wcf\data\conversation\message\ConversationMessageList;
use wcf\system\cache\runtime\ConversationMessageRuntimeCache;
use wcf\system\WCF;
use wcf\util\ArrayUtil;

/**
 * Attachment object type implementation for conversations.
 *
 * @author  Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @extends AbstractAttachmentObjectType<ConversationMessage>
 */
class ConversationMessageAttachmentObjectType extends AbstractAttachmentObjectType
{
    #[\Override]
    public function getMaxSize()
    {
        return WCF::getSession()->getPermission('user.conversation.maxAttachmentSize');
    }

    #[\Override]
    public function getAllowedExtensions()
    {
        return ArrayUtil::trim(\explode(
            "\n",
            WCF::getSession()->getPermission('user.conversation.allowedAttachmentExtensions')
        ));
    }

    #[\Override]
    public function getMaxCount()
    {
        return WCF::getSession()->getPermission('user.conversation.maxAttachmentCount');
    }

    #[\Override]
    public function canDownload(int $objectID)
    {
        if (!$this->conversationsAreEnabled()) {
            return false;
        }

        if ($objectID !== 0) {
            $message = ConversationMessageRuntimeCache::getInstance()->getObject($objectID);
            if ($message?->canRead()) {
                return true;
            }
        }

        return false;
    }

    #[\Override]
    public function canUpload(int $objectID, int $parentObjectID = 0)
    {
        if (!$this->conversationsAreEnabled()) {
            return false;
        }

        if (!WCF::getSession()->hasPermission('user.conversation.canUploadAttachment')) {
            return false;
        }

        if ($objectID !== 0) {
            // `canEdit()` covers the ownership of the message as well as the
            // state of the conversation, both of which must not be bypassed
            // through the attachment upload.
            $message = ConversationMessageRuntimeCache::getInstance()->getObject($objectID);

            return $message !== null && $message->canEdit();
        }

        return true;
    }

    #[\Override]
    public function canDelete(int $objectID)
    {
        return $this->canUpload($objectID);
    }

    private function conversationsAreEnabled(): bool
    {
        if (\MODULE_CONVERSATION === 0) {
            return false;
        }

        return WCF::getSession()->hasPermission('user.conversation.canUseConversation');
    }

    #[\Override]
    public function cacheObjects(array $objectIDs)
    {
        $messageList = new ConversationMessageList();
        $messageList->setObjectIDs($objectIDs);
        $messageList->readObjects();

        foreach ($messageList->getObjects() as $objectID => $object) {
            $this->cachedObjects[$objectID] = $object;
        }
    }

    #[\Override]
    public function setPermissions(array $attachments)
    {
        $messageIDs = [];
        foreach ($attachments as $attachment) {
            // set default permissions
            $attachment->setPermissions([
                'canDownload' => false,
                'canViewPreview' => false,
            ]);

            // Attachments that are still bound to a `tmpHash` have no object id
            // yet and must never resolve to a message through the cache.
            if ($attachment->objectID > 0 && $this->getObject($attachment->objectID) === null) {
                $messageIDs[] = $attachment->objectID;
            }
        }

        if (!$this->conversationsAreEnabled()) {
            return;
        }

        if ($messageIDs !== []) {
            $this->cacheObjects($messageIDs);
        }

        foreach ($attachments as $attachment) {
            $message = $attachment->objectID > 0 ? $this->getObject($attachment->objectID) : null;
            if ($message !== null) {
                if (!$message->canRead()) {
                    continue;
                }

                $attachment->setPermissions([
                    'canDownload' => true,
                    'canViewPreview' => true,
                ]);
            } elseif (
                $attachment->tmpHash !== ''
                && $attachment->userID !== null
                && $attachment->userID === WCF::getUser()->userID
            ) {
                $attachment->setPermissions([
                    'canDownload' => true,
                    'canViewPreview' => true,
                ]);
            }
        }
    }
}
