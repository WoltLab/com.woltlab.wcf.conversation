<?php

namespace wcf\system\importer;

use wcf\data\conversation\message\ConversationMessage;
use wcf\data\conversation\message\ConversationMessageBuilder;

/**
 * Imports conversation messages.
 *
 * @author  Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
class ConversationMessageImporter extends AbstractImporter
{
    /**
     * @inheritDoc
     */
    protected $className = ConversationMessage::class;

    #[\Override]
    public function import(mixed $oldID, array $data, array $additionalData = [])
    {
        $conversationID = ImportHandler::getInstance()
            ->getNewID('com.woltlab.wcf.conversation', $data['conversationID']);
        if ($conversationID === null) {
            return 0;
        }

        $builder = ConversationMessageBuilder::forCreate()
            ->setConversationID($conversationID)
            ->setUserID(ImportHandler::getInstance()->getNewID('com.woltlab.wcf.user', $data['userID']))
            ->setUsername((string)($data['username'] ?? ''))
            ->setMessage((string)($data['message'] ?? ''))
            ->setTime((int)($data['time'] ?? 0));

        // check existing message
        if (\ctype_digit((string)$oldID)) {
            $existingMessage = new ConversationMessage($oldID);
            if ($existingMessage->isNil()) {
                $builder->setID((int)$oldID);
            }
        }

        $handledColumns = ['messageID', 'conversationID', 'userID', 'username', 'message', 'time'];
        foreach ($data as $key => $value) {
            if (\in_array($key, $handledColumns, true)) {
                continue;
            }
            if (\is_bool($value)) {
                $value = (int)$value;
            } elseif ($value !== null && !\is_string($value) && !\is_int($value) && !\is_float($value)) {
                continue;
            }

            $builder->setCustomProperty($key, $value);
        }

        $message = $builder->create();

        ImportHandler::getInstance()->saveNewID('com.woltlab.wcf.conversation.message', $oldID, $message->messageID);

        return $message->messageID;
    }
}
