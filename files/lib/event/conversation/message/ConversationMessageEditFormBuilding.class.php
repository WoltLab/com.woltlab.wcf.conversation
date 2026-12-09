<?php

namespace wcf\event\conversation\message;

use wcf\data\conversation\message\ConversationMessage;
use wcf\event\IPsr14Event;
use wcf\system\form\builder\Psr15BuilderForm;

/**
 * Indicates that the form for editing a conversation message inline is being
 * built. Listeners can add form nodes, either to the form itself or to the
 * settings of the message container, before the form is built.
 *
 * The values of the message are loaded into form fields whose object property
 * matches a column of the message table, other values can be loaded with a
 * load value callback. The values are applied to a `ConversationMessageBuilder`
 * through the save value callbacks of the added form fields. Values of custom
 * columns of the message table can be set with
 * `ConversationMessageBuilder::setCustomProperty()`, any other values can be
 * passed with `ConversationMessageBuilder::setExtensionData()` and processed
 * by a listener of the `ConversationMessageUpdated` event.
 *
 * The ids of added form nodes must be unique, it is recommended to prefix
 * them with the identifier of the package.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class ConversationMessageEditFormBuilding implements IPsr14Event
{
    public function __construct(
        public readonly Psr15BuilderForm $form,
        public readonly ConversationMessage $message,
    ) {}
}
