<?php

namespace wcf\data\conversation\message;

use wcf\data\like\IRestrictedLikeObjectTypeProvider;
use wcf\data\like\object\ILikeObject;
use wcf\data\object\type\AbstractObjectTypeProvider;

/**
 * Object type provider for reactable conversation messages.
 *
 * Reactions to conversation messages are deliberately not exposed in the
 * reaction list of user profiles, conversations are private.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends AbstractObjectTypeProvider<ReactableConversationMessage>
 * @implements IRestrictedLikeObjectTypeProvider<ReactableConversationMessage>
 */
final class ReactableConversationMessageProvider extends AbstractObjectTypeProvider implements
    IRestrictedLikeObjectTypeProvider
{
    /**
     * @inheritDoc
     */
    public $className = ConversationMessage::class;

    /**
     * @inheritDoc
     */
    public $listClassName = ConversationMessageList::class;

    /**
     * @inheritDoc
     */
    public $decoratorClassName = ReactableConversationMessage::class;

    #[\Override]
    public function checkPermissions(ILikeObject $object)
    {
        return $this->canLike($object);
    }

    #[\Override]
    public function canLike(ILikeObject $object)
    {
        \assert($object instanceof ReactableConversationMessage);

        return $this->canViewLikes($object) && $object->getDecoratedObject()->canReact();
    }

    #[\Override]
    public function canViewLikes(ILikeObject $object)
    {
        \assert($object instanceof ReactableConversationMessage);

        return $object->messageID !== 0 && $object->getDecoratedObject()->canRead();
    }
}
