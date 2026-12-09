<?php

namespace wcf\system\interaction\user;

use wcf\data\conversation\message\ConversationMessage;
use wcf\data\DatabaseObject;
use wcf\event\interaction\user\ConversationMessageInteractionCollecting;
use wcf\form\ConversationDraftEditForm;
use wcf\system\event\EventHandler;
use wcf\system\interaction\AbstractInteractionProvider;
use wcf\system\interaction\Divider;
use wcf\system\interaction\LinkInteraction;
use wcf\system\request\LinkHandler;
use wcf\system\WCF;

/**
 * Interaction provider for the messages of a conversation.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class ConversationMessageInteractions extends AbstractInteractionProvider
{
    public function __construct()
    {
        if (
            \MODULE_CONVERSATION === 0
            || !WCF::getSession()->hasPermission('user.conversation.canUseConversation')
        ) {
            return;
        }

        $this->addInteractions([
            new ConversationMessageEditInteraction(),
            // The message of a draft is edited together with the draft itself.
            new class(
                'editDraft',
                ConversationDraftEditForm::class,
                'wcf.global.button.edit',
                static function (ConversationMessage $message): bool {
                    $conversation = $message->getConversation();

                    return $conversation !== null
                        && $conversation->isDraft === 1
                        && $conversation->firstMessageID === $message->messageID
                        && $conversation->userID === WCF::getUser()->userID;
                }
            ) extends LinkInteraction {
                #[\Override]
                protected function getLink(DatabaseObject $object): string
                {
                    if (!($object instanceof ConversationMessage)) {
                        throw new \InvalidArgumentException('Expected an instance of ' . ConversationMessage::class . '.');
                    }

                    return LinkHandler::getInstance()->getControllerLink(
                        $this->controllerClass,
                        ['object' => $object->getConversation()]
                    );
                }
            },
            new Divider(),
            new QuoteInteraction('com.woltlab.wcf.conversation.message'),
            new ReportInteraction(
                'com.woltlab.wcf.conversation.message',
                isAvailableCallback: static function (ConversationMessage $message): bool {
                    return $message->userID !== WCF::getUser()->userID
                        && WCF::getSession()->hasPermission('user.profile.canReportContent');
                }
            ),
        ]);

        EventHandler::getInstance()->fire(
            new ConversationMessageInteractionCollecting($this)
        );
    }

    #[\Override]
    public function getObjectClassName(): string
    {
        return ConversationMessage::class;
    }
}
