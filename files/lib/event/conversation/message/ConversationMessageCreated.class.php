<?php

namespace wcf\event\conversation\message;

use wcf\data\conversation\message\ConversationMessage;
use wcf\data\conversation\message\ConversationMessageBuilder;
use wcf\event\IPsr14Event;

/**
 * Indicates that a reply to a conversation has been created.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class ConversationMessageCreated implements IPsr14Event
{
    public function __construct(
        public readonly ConversationMessage $message,
        public readonly ConversationMessageBuilder $builder,
    ) {}
}
