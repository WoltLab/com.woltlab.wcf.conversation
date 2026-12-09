<?php

namespace wcf\event\interaction\user;

use wcf\event\IPsr14Event;
use wcf\system\interaction\user\ConversationMessageInteractions;

/**
 * Indicates that the provider for conversation message interactions is collecting interactions.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class ConversationMessageInteractionCollecting implements IPsr14Event
{
    public function __construct(public readonly ConversationMessageInteractions $provider) {}
}
