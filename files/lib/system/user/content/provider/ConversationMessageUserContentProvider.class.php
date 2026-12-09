<?php

namespace wcf\system\user\content\provider;

use wcf\command\conversation\message\DeleteConversationMessages;
use wcf\data\conversation\message\ConversationMessage;
use wcf\data\conversation\message\ConversationMessageList;

/**
 * User content provider for conversation messages.
 *
 * @author  Joshua Ruesweg
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @extends AbstractDatabaseUserContentProvider<ConversationMessageList>
 */
class ConversationMessageUserContentProvider extends AbstractDatabaseUserContentProvider
{
    /**
     * @inheritdoc
     */
    #[\Override]
    public static function getDatabaseObjectClass()
    {
        return ConversationMessage::class;
    }

    #[\Override]
    public function deleteContent(array $objectIDs)
    {
        if ($objectIDs === []) {
            return;
        }

        $messageList = new ConversationMessageList();
        $messageList->setObjectIDs($objectIDs);
        $messageList->readObjects();

        new DeleteConversationMessages(\array_values($messageList->getObjects()))();
    }
}
