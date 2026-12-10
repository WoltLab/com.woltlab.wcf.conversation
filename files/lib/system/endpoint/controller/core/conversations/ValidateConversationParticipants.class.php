<?php

namespace wcf\system\endpoint\controller\core\conversations;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\data\user\UserProfile;
use wcf\http\Helper;
use wcf\system\conversation\TConversationForm;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\PostRequest;
use wcf\system\user\storage\UserStorageHandler;
use wcf\system\WCF;

/**
 * Checks whether the given users can be added as participants of a conversation
 * by the active user. This allows the participant input to report blocked
 * recipients right after their selection instead of after the form submission.
 *
 * Unknown usernames are ignored, they are reported by the form field itself.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 */
#[PostRequest('/core/conversations/participants/validate')]
final class ValidateConversationParticipants implements IController
{
    use TConversationEndpoint;
    use TConversationForm;

    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        $this->assertConversationsAreEnabled();

        $parameters = Helper::mapApiParameters($request, ValidateConversationParticipantsParameters::class);

        $usernames = \array_slice(
            \array_unique($parameters->usernames),
            0,
            \max(1, (int)WCF::getSession()->getPermission('user.conversation.maxParticipants'))
        );

        $users = \array_filter(
            UserProfile::getUserProfilesByUsername($usernames),
            static fn(?UserProfile $user) => $user !== null
        );
        UserStorageHandler::getInstance()->loadStorage(\array_column($users, 'userID'));

        $errors = [];
        foreach ($users as $user) {
            $error = $this->isValidParticipant($user);
            if ($error !== null) {
                $errors[] = [
                    'username' => $user->username,
                    'message' => $error->getMessage(),
                ];
            }
        }

        return new JsonResponse([
            'errors' => $errors,
        ]);
    }
}

/** @internal */
final class ValidateConversationParticipantsParameters
{
    public function __construct(
        /** @var list<non-empty-string> */
        public readonly array $usernames,
    ) {}
}
