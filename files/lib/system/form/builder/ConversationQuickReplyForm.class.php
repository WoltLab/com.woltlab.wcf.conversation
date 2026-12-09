<?php

namespace wcf\system\form\builder;

use wcf\data\conversation\Conversation;
use wcf\data\conversation\message\ConversationMessageBuilder;
use wcf\event\conversation\message\ConversationQuickReplyFormBuilding;
use wcf\system\conversation\ConversationHandler;
use wcf\system\event\EventHandler;
use wcf\system\exception\NamedUserException;
use wcf\system\flood\FloodControl;
use wcf\system\form\builder\button\FormButton;
use wcf\system\form\builder\container\wysiwyg\WysiwygFormContainer;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\form\builder\field\validation\FormFieldValidator;
use wcf\system\form\builder\field\wysiwyg\WysiwygAttachmentFormField;
use wcf\system\form\builder\field\wysiwyg\WysiwygFormField;
use wcf\system\WCF;

/**
 * Creates the quick reply form of a conversation, which is rendered by the
 * conversation page and processed by the `ConversationQuickReplyAction`. The
 * save value callbacks write into a `ConversationMessageBuilder`.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class ConversationQuickReplyForm
{
    public const FORM_ID = 'conversationQuickReply';

    private function __construct() {}

    public static function create(Conversation $conversation): Psr15BuilderForm
    {
        $form = new Psr15BuilderForm(self::FORM_ID);
        $form->appendChild(self::getMessageContainer($conversation));

        EventHandler::getInstance()->fire(new ConversationQuickReplyFormBuilding($form, $conversation));

        $form->markRequiredFields(false);
        $form->build();

        // The button is added after the form has been built to place it after
        // the default button and the preview button.
        $form->addButton(
            FormButton::create('cancelButton')
                ->label('wcf.global.button.cancel')
                ->submit(false)
        );

        return $form;
    }

    private static function getMessageContainer(Conversation $conversation): WysiwygFormContainer
    {
        // The maximum length, the disallowed BBCodes and the censorship are
        // validated by the wysiwyg form field itself.
        $container = WysiwygFormContainer::create('message')
            ->messageObjectType('com.woltlab.wcf.conversation.message')
            ->attachmentData('com.woltlab.wcf.conversation.message')
            ->autosaveId('com.woltlab.wcf.conversation.messageAdd-' . $conversation->conversationID)
            ->maximumLength((int)WCF::getSession()->getPermission('user.conversation.maxLength'))
            ->required()
            ->supportMentions()
            ->supportQuotes()
            ->preselect('none');

        $container->getWysiwygField()
            ->addValidator(new FormFieldValidator('floodControl', static function (WysiwygFormField $field) {
                if ($field->getValidationErrors() !== []) {
                    return;
                }

                try {
                    ConversationHandler::getInstance()->enforceFloodControl(true);
                } catch (NamedUserException) {
                    $lastTime = (int)FloodControl::getInstance()->getLastTime('com.woltlab.wcf.conversation.message');
                    $floodControlTime = (int)WCF::getSession()->getPermission('user.conversation.floodControlTime');

                    $field->addValidationError(new FormFieldValidationError(
                        'floodControl',
                        'wcf.conversation.message.error.floodControl',
                        [
                            'lastMessageTime' => $lastTime,
                            'waitTime' => $lastTime + $floodControlTime - \TIME_NOW,
                        ]
                    ));
                }
            }))
            ->saveValueCallback(static function (ConversationMessageBuilder $builder, WysiwygFormField $field) {
                $builder->setHtmlInputProcessor($field->getHtmlInputProcessor());
            });
        $container->getAttachmentField()
            ->saveValueCallback(
                static function (ConversationMessageBuilder $builder, WysiwygAttachmentFormField $field) {
                    $builder->setAttachmentHandler($field->getAttachmentHandler());
                }
            );

        return $container;
    }
}
