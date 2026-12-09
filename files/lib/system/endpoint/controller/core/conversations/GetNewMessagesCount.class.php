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

/**
 * Returns the number of messages in the conversation with the given ID that
 * have been written after the given time and that are visible to the active
 * user.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
#[GetRequest('/core/conversations/{id:\d+}/new-messages/count')]
final class GetNewMessagesCount implements IController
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
                    lastMessageTime: positive-int,
                }
                EOT,
        );

        // The messages are counted through the list view, which hides the
        // messages outside the period of participation of the active user.
        $view = new ConversationMessageListView($conversation->conversationID);
        if (!$view->isAccessible()) {
            throw new PermissionDeniedException();
        }

        return new JsonResponse([
            'count' => $view->countMessagesAfter($parameters['lastMessageTime']),
        ]);
    }
}
