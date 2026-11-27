<?php

namespace wcf\system\conversation;

use wcf\event\message\MessageSpamChecking;
use wcf\system\event\EventHandler;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\html\input\HtmlInputProcessor;
use wcf\system\moderation\queue\ModerationQueueReportManager;
use wcf\system\WCF;
use wcf\util\UserUtil;

/**
 * Checks content of conversations written by the active user for spam. Content that is
 * considered to be spam is rejected and the user is reported to the moderators, which
 * prevents the user from sending further messages until the report has been closed.
 *
 * The report only identifies the user and the detections, because conversations are
 * private: nothing of the rejected content must reach the moderators. For the same
 * reason, the subject is kept out of the stack traces of logged exceptions.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class ConversationSpamCheck
{
    private static bool $reported = false;

    private function __construct() {}

    public static function fire(
        HtmlInputProcessor $processor,
        #[\SensitiveParameter]
        string $subject = ''
    ): MessageSpamChecking {
        $event = new MessageSpamChecking(
            $processor,
            WCF::getUser()->isGuest() ? null : WCF::getUser(),
            UserUtil::getIpAddress(),
            $subject,
        );
        EventHandler::getInstance()->fire($event);

        return $event;
    }

    /**
     * @throws PermissionDeniedException if the content is considered to be spam
     */
    public static function assertIsNotSpam(
        HtmlInputProcessor $processor,
        #[\SensitiveParameter]
        string $subject = ''
    ): void {
        $event = self::fire($processor, $subject);
        if ($event->defaultPrevented()) {
            self::reject($event->getDetections());
        }
    }

    /**
     * Reports the active user and rejects the content.
     *
     * @param array<string, array<array-key, mixed>> $detections see `MessageSpamChecking::getDetections()`
     * @throws PermissionDeniedException
     */
    public static function reject(array $detections): never
    {
        // Actions may be validated more than once within a request.
        if (!self::$reported) {
            self::$reported = true;

            ModerationQueueReportManager::getInstance()->addSuspectedSpamReport(WCF::getUser(), $detections);
        }

        throw new PermissionDeniedException();
    }
}
