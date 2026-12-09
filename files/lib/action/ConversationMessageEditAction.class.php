<?php

namespace wcf\action;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use wcf\command\conversation\message\UpdateConversationMessage;
use wcf\data\conversation\message\ConversationMessage;
use wcf\data\conversation\message\ConversationMessageBuilder;
use wcf\event\message\MessageSpamChecking;
use wcf\http\Helper;
use wcf\system\event\EventHandler;
use wcf\system\exception\IllegalLinkException;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\form\builder\ConversationMessageEditForm;
use wcf\system\form\builder\field\wysiwyg\WysiwygFormField;
use wcf\system\form\builder\Psr15BuilderForm;
use wcf\system\WCF;
use wcf\util\UserUtil;

/**
 * Provides and processes the form for editing a conversation message inline.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class ConversationMessageEditAction implements RequestHandlerInterface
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

        $message = Helper::fetchObjectFromQueryParameter(ConversationMessage::class);

        // `canRead()` covers the access to the conversation and the period of
        // participation, `canEdit()` covers the ownership, the permission and
        // the state of the conversation (closed, left, drafts).
        if (!$message->canRead() || !$message->canEdit()) {
            throw new PermissionDeniedException();
        }

        $conversation = $message->getConversation();
        \assert($conversation !== null);

        $form = ConversationMessageEditForm::create($message);

        if ($request->getMethod() === 'GET') {
            return $form->toResponse();
        } elseif ($request->getMethod() === 'POST') {
            $response = $form->validateRequest($request);
            if ($response !== null) {
                return $response;
            }

            // The spam check runs before the values are applied, because
            // applying them has side effects, e.g. the used quotes are removed.
            $this->assertIsNotSpam($form);

            $builder = ConversationMessageBuilder::forUpdate($message)
                ->setConversation($conversation);
            $form->applyValuesToBuilder($builder);

            // The message of a draft is not considered to be edited before
            // the conversation has been sent.
            if ($conversation->isDraft === 0) {
                $builder->setLastEditTime(\TIME_NOW)
                    ->incrementEditCount(1);
            }

            $message = new UpdateConversationMessage($builder)();

            // Inline forms do not invoke `saved()`.
            $form->cleanup();

            // The form is omitted to have it destroyed by the client.
            return new JsonResponse([
                'result' => [
                    'messageID' => $message->messageID,
                ],
            ]);
        } else {
            throw new \LogicException('Unreachable');
        }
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
