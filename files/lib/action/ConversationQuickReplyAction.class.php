<?php

namespace wcf\action;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use wcf\command\conversation\MarkConversationAsRead;
use wcf\command\conversation\message\CreateConversationMessage;
use wcf\data\conversation\Conversation;
use wcf\data\conversation\message\ConversationMessageBuilder;
use wcf\event\message\MessageSpamChecking;
use wcf\http\Helper;
use wcf\system\event\EventHandler;
use wcf\system\exception\IllegalLinkException;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\flood\FloodControl;
use wcf\system\form\builder\ConversationQuickReplyForm;
use wcf\system\form\builder\field\wysiwyg\WysiwygFormField;
use wcf\system\form\builder\Psr15BuilderForm;
use wcf\system\listView\user\ConversationMessageListView;
use wcf\system\WCF;
use wcf\util\UserUtil;

/**
 * Processes the quick reply form of a conversation.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class ConversationQuickReplyAction implements RequestHandlerInterface
{
    #[\Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if (\MODULE_CONVERSATION === 0) {
            throw new IllegalLinkException();
        }

        if (!WCF::getSession()->hasPermission('user.conversation.canUseConversation')) {
            throw new PermissionDeniedException();
        }

        if ($request->getMethod() !== 'POST') {
            throw new IllegalLinkException();
        }

        $conversation = Helper::fetchObjectFromQueryParameter(Conversation::class);

        // `canReply()` includes `canRead()` and rejects closed conversations,
        // drafts and participants who left or were removed.
        if (!$conversation->canReply()) {
            throw new PermissionDeniedException();
        }

        $form = ConversationQuickReplyForm::create($conversation);
        $response = $form->validateRequest($request);
        if ($response !== null) {
            return $response;
        }

        // The spam check runs before the values are applied, because applying
        // them has side effects, e.g. the used quotes are removed.
        $this->assertIsNotSpam($form);

        // The visit time must be checked before the reply updates the last
        // message time of the conversation.
        $wasRead = !$conversation->isNew();

        $builder = ConversationMessageBuilder::forCreate()
            ->setConversation($conversation)
            ->setUser(WCF::getUser())
            ->setTime(\TIME_NOW);
        $form->applyValuesToBuilder($builder);

        $message = new CreateConversationMessage($builder)();

        FloodControl::getInstance()->registerContent('com.woltlab.wcf.conversation.message');

        // Unread messages of other participants that the author has not seen
        // yet must remain unread, these are loaded by the client afterwards.
        if ($wasRead) {
            new MarkConversationAsRead($conversation, WCF::getUser(), $message->time)();
        }

        // Inline forms do not invoke `saved()`.
        $form->cleanup();

        return new JsonResponse([
            'result' => [
                'messageID' => $message->messageID,
                'pageNo' => new ConversationMessageListView($conversation->conversationID)
                    ->getPageNoOfMessage($message),
            ],
            // The form is rendered again to reflect the changed state of the conversation.
            'form' => ConversationQuickReplyForm::create(new Conversation($conversation->conversationID))->getHtml(),
            'formId' => ConversationQuickReplyForm::FORM_ID,
        ]);
    }

    /**
     * Rejects messages that are probably spam, conversation messages cannot
     * be held back for moderation.
     */
    private function assertIsNotSpam(Psr15BuilderForm $form): void
    {
        $field = $form->getFormField('message');
        \assert($field instanceof WysiwygFormField);

        $event = new MessageSpamChecking(
            $field->getHtmlInputProcessor(),
            WCF::getUser(),
            UserUtil::getIpAddress(),
        );
        EventHandler::getInstance()->fire($event);

        if ($event->defaultPrevented()) {
            throw new PermissionDeniedException();
        }
    }
}
