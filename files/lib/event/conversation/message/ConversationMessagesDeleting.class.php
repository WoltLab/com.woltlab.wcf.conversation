<?php

namespace wcf\event\conversation\message;

use wcf\data\conversation\message\ConversationMessage;
use wcf\event\IPsr14Event;

/**
 * Indicates that conversation messages are about to be deleted.
 * Fired before any data is removed, allowing the cleanup of linked data.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class ConversationMessagesDeleting implements IPsr14Event
{
    /**
     * @param list<ConversationMessage> $messages
     */
    public function __construct(
        public readonly array $messages,
    ) {}
}
