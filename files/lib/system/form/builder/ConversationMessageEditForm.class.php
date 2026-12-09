<?php

namespace wcf\system\form\builder;

use wcf\data\conversation\message\ConversationMessage;
use wcf\data\conversation\message\ConversationMessageBuilder;
use wcf\event\conversation\message\ConversationMessageEditFormBuilding;
use wcf\system\event\EventHandler;
use wcf\system\form\builder\button\FormButton;
use wcf\system\form\builder\container\wysiwyg\WysiwygFormContainer;
use wcf\system\form\builder\field\wysiwyg\WysiwygAttachmentFormField;
use wcf\system\form\builder\field\wysiwyg\WysiwygFormField;
use wcf\system\WCF;

/**
 * Creates the form for editing a conversation message inline, which is
 * processed by the `ConversationMessageEditAction`. The save value callbacks
 * write into a `ConversationMessageBuilder`.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class ConversationMessageEditForm
{
    private function __construct() {}

    public static function create(ConversationMessage $message): Psr15BuilderForm
    {
        $form = new Psr15BuilderForm('conversationMessageEdit' . $message->messageID);
        $form->appendChild(self::getMessageContainer($message));

        EventHandler::getInstance()->fire(new ConversationMessageEditFormBuilding($form, $message));

        // The default button is replaced to label it as "Save".
        $form->addDefaultButton(false);
        $form->addButton(
            FormButton::create('submitButton')
                ->label('wcf.global.button.save')
                ->accessKey('s')
                ->submit(false)
                ->addClass('buttonPrimary')
        );
        $form->addButton(
            FormButton::create('cancelButton')
                ->label('wcf.global.button.cancel')
                ->submit(false)
        );

        $form->markRequiredFields(false);
        $form->build();
        $form->updatedObject($message);

        return $form;
    }

    private static function getMessageContainer(ConversationMessage $message): WysiwygFormContainer
    {
        // The maximum length, the disallowed BBCodes and the censorship are
        // validated by the wysiwyg form field itself.
        $container = WysiwygFormContainer::create('message')
            ->messageObjectType('com.woltlab.wcf.conversation.message')
            ->attachmentData('com.woltlab.wcf.conversation.message', objectID: $message->messageID)
            ->autosaveId('com.woltlab.wcf.conversation.messageEdit-' . $message->messageID)
            ->lastEditTime(\max($message->time, $message->lastEditTime))
            ->maximumLength((int)WCF::getSession()->getPermission('user.conversation.maxLength'))
            ->required()
            ->supportMentions()
            ->supportQuotes()
            ->preselect('none');

        $container->getWysiwygField()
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
