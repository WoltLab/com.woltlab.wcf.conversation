<?php

namespace wcf\system\interaction\user;

use wcf\action\ConversationMessageEditAction;
use wcf\data\conversation\message\ConversationMessage;
use wcf\system\interaction\FormBuilderDialogInteraction;
use wcf\system\request\LinkHandler;
use wcf\util\StringUtil;

/**
 * Edits a conversation message with an inline editor that replaces the message.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class ConversationMessageEditInteraction extends FormBuilderDialogInteraction
{
    public function __construct()
    {
        parent::__construct(
            'edit',
            LinkHandler::getInstance()->getControllerLink(ConversationMessageEditAction::class, ['id' => '%s']),
            'wcf.global.button.edit',
            // The message of a draft is edited through `ConversationDraftEditForm`
            // instead, `canEdit()` already rejects drafts because they cannot
            // be replied to, the explicit check keeps both interactions exclusive.
            static fn(ConversationMessage $message): bool => $message->getConversation()?->isDraft === 0
                && $message->canEdit()
        );
    }

    #[\Override]
    public function renderInitialization(string $containerId): string
    {
        $identifier = StringUtil::encodeJS($this->getIdentifier());
        $containerId = StringUtil::encodeJS($containerId);

        return <<<HTML
            <script data-relocate="true">
                require(['WoltLabSuite/Core/Conversation/Component/Message/Edit'], ({ setup }) => {
                    setup('{$identifier}', document.getElementById('{$containerId}'));
                });
            </script>
            HTML;
    }
}
