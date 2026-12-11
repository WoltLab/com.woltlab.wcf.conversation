<?php

namespace wcf\system\endpoint\controller\core\conversations;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\data\conversation\Conversation;
use wcf\http\Helper;
use wcf\system\endpoint\GetRequest;
use wcf\system\endpoint\IController;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\listView\user\ConversationMessageListView;
use wcf\system\WCF;

/**
 * Renders the items of the given page of the message list view of the
 * conversation with the given ID. The client keeps the messages that are
 * already shown and only inserts the messages that follow the last of them.
 * The conversation is marked as read up to the rendered messages.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
#[GetRequest('/core/conversations/{id:\d+}/new-messages')]
final class GetNewMessages implements IController
{
    use TConversationEndpoint;

    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        $this->assertConversationsAreEnabled();

        $conversation = Helper::fetchObjectFromRequestParameter($variables['id'], Conversation::class);
        $parameters = Helper::mapQueryParameters(
            $request->getQueryParams(),
            <<<'EOT'
                array {
                    pageNo: positive-int,
                }
                EOT,
        );

        $view = new ConversationMessageListView($conversation->conversationID);
        if (!$view->isAccessible()) {
            throw new PermissionDeniedException();
        }

        $view->setPageNo($parameters['pageNo']);

        // Rendering the items marks them as read.
        $template = $view->renderItems();

        $remainingMessages = $view->countItems() - ($view->getMessageNumberOffset() ?? 0) - \count($view->getItems());
        $nextPageNotice = '';
        if ($remainingMessages > 0) {
            $nextPageNotice = WCF::getLanguage()->getDynamicVariable('wcf.conversation.message.newMessages.nextPage', [
                'count' => $remainingMessages,
                'pageNo' => $view->getPageNo() + 1,
                'conversation' => $view->getConversation(),
            ]);
        }

        return new JsonResponse([
            'nextPageNotice' => $nextPageNotice,
            'pageNo' => $view->getPageNo(),
            'pages' => $view->countPages(),
            'template' => $template,
        ]);
    }
}
