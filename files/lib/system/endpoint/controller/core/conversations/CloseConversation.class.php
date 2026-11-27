<?php

namespace wcf\system\endpoint\controller\core\conversations;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\data\conversation\Conversation;
use wcf\data\conversation\ConversationBuilder;
use wcf\http\Helper;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\PostRequest;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\log\modification\ConversationModificationLogHandler;
use wcf\system\WCF;

/**
 * Closes the conversation with the given ID for new messages.
 *
 * @author Olaf Braun
 * @copyright 2001-2025 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.2
 */
#[PostRequest('/core/conversations/{id:\d+}/close')]
final class CloseConversation implements IController
{
    use TConversationEndpoint;

    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        $this->assertConversationsAreEnabled();

        $conversation = Helper::fetchObjectFromRequestParameter($variables['id'], Conversation::class);
        $this->assertConversationCanClosed($conversation);

        if ($conversation->isClosed === 0) {
            $this->closeConversation($conversation);
        }

        return new JsonResponse([]);
    }

    private function assertConversationCanClosed(Conversation $conversation): void
    {
        if (!Conversation::isParticipant([$conversation->conversationID])) {
            throw new PermissionDeniedException();
        }

        if ($conversation->userID !== WCF::getUser()->userID) {
            throw new PermissionDeniedException();
        }
    }

    private function closeConversation(Conversation $conversation): void
    {
        ConversationBuilder::forUpdate($conversation)
            ->setIsClosed(true)
            ->update();

        ConversationModificationLogHandler::getInstance()->close($conversation);
    }
}
