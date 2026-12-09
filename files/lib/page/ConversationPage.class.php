<?php

namespace wcf\page;

use Laminas\Diactoros\Response\RedirectResponse;
use wcf\data\conversation\Conversation;
use wcf\data\conversation\ConversationParticipantList;
use wcf\data\conversation\message\ConversationMessage;
use wcf\system\cache\runtime\ConversationRuntimeCache;
use wcf\system\exception\IllegalLinkException;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\form\builder\ConversationQuickReplyForm;
use wcf\system\form\builder\Psr15BuilderForm;
use wcf\system\interaction\StandaloneInteractionContextMenuComponent;
use wcf\system\interaction\user\ConversationInteractions;
use wcf\system\listView\user\ConversationMessageListView;
use wcf\system\page\PageLocationManager;
use wcf\system\page\ParentPageLocation;
use wcf\system\request\LinkHandler;
use wcf\system\WCF;

/**
 * Shows a conversation.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @extends AbstractListViewPage<ConversationMessageListView>
 */
final class ConversationPage extends AbstractListViewPage
{
    /**
     * @inheritDoc
     */
    public $loginRequired = true;

    /**
     * @inheritDoc
     */
    public $neededModules = ['MODULE_CONVERSATION'];

    /**
     * @inheritDoc
     */
    public $neededPermissions = ['user.conversation.canUseConversation'];

    public int $conversationID = 0;

    public Conversation $conversation;

    public int $messageID = 0;

    public ?ConversationMessage $message = null;

    public ConversationParticipantList $participantList;

    public ?Psr15BuilderForm $quickReplyForm = null;

    #[\Override]
    public function readParameters(): void
    {
        parent::readParameters();

        if (isset($_REQUEST['id'])) {
            $this->conversationID = \intval($_REQUEST['id']);
        }
        if (isset($_REQUEST['messageID'])) {
            $this->messageID = \intval($_REQUEST['messageID']);
        }
        if ($this->messageID !== 0) {
            $this->message = new ConversationMessage($this->messageID);
            if ($this->message->isNil()) {
                throw new IllegalLinkException();
            }
            $this->conversationID = $this->message->conversationID;
        }

        $conversation = ConversationRuntimeCache::getInstance()->getObject($this->conversationID);
        if ($conversation === null) {
            throw new IllegalLinkException();
        }
        if (!$conversation->canRead()) {
            throw new PermissionDeniedException();
        }

        if ($conversation->getFirstMessage() === null) {
            throw new IllegalLinkException();
        }

        $this->conversation = $conversation;
    }

    #[\Override]
    public function readData(): void
    {
        // The jumps are handled after `show()` has checked the permissions of
        // the page.
        $response = match ($this->action) {
            'lastPost' => $this->goToLastPost(),
            'firstNew' => $this->goToFirstNewPost(),
            default => null,
        };
        if ($response !== null) {
            $this->setPsr7Response($response);

            return;
        }

        // The canonical URL has already been derived from the requested page
        // number, a link to a message is not redirected to its page.
        if ($this->message !== null) {
            $this->pageNo = $this->createListView()->getPageNoOfMessage($this->message);
        }

        parent::readData();

        // add breadcrumbs
        if ($this->conversation->isDraft === 1) {
            // `-1` = pseudo object id to have to pages with identifier `com.woltlab.wcf.conversation.ConversationList`
            PageLocationManager::getInstance()->addParentLocation(
                'com.woltlab.wcf.conversation.ConversationList',
                -1,
                new ParentPageLocation(
                    WCF::getLanguage()->get('wcf.conversation.folder.draft'),
                    LinkHandler::getInstance()->getControllerLink(ConversationListPage::class, ['filter' => 'draft'])
                )
            );
        }
        PageLocationManager::getInstance()->addParentLocation('com.woltlab.wcf.conversation.ConversationList');

        // The conversation must be marked as read before the header is
        // rendered, which shows the number of unread conversations and
        // notifications. The new messages are determined before.
        $this->listView->markAsRead();

        // get participants
        $this->participantList = new ConversationParticipantList(
            $this->conversationID,
            WCF::getUser()->userID,
            $this->conversation->userID === WCF::getUser()->userID
        );
        $this->participantList->readObjects();

        if ($this->conversation->canReply()) {
            $this->quickReplyForm = ConversationQuickReplyForm::create($this->conversation);
        }
    }

    #[\Override]
    public function assignVariables(): void
    {
        parent::assignVariables();

        WCF::getTPL()->assign([
            'conversation' => $this->conversation,
            'conversationID' => $this->conversationID,
            'participants' => $this->participantList->getObjects(),
            'pageNo' => $this->listView->getPageNo(),
            'quickReplyForm' => $this->quickReplyForm,
            'interactionContextMenu' => StandaloneInteractionContextMenuComponent::forContentInteractionButton(
                new ConversationInteractions(),
                $this->conversation,
                LinkHandler::getInstance()->getControllerLink(ConversationListPage::class),
                WCF::getLanguage()->getDynamicVariable('wcf.conversation.edit.conversation'),
                "core/conversations/{$this->conversationID}/content-header-title"
            ),
        ]);
    }

    #[\Override]
    protected function createListView(): ConversationMessageListView
    {
        return new ConversationMessageListView($this->conversation->conversationID);
    }

    #[\Override]
    protected function getBaseUrlParameters(): array
    {
        return [
            'object' => $this->conversation,
        ];
    }

    /**
     * Forwards the user to the last message of the conversation that is
     * visible to them. Returns `null` if there is no such message.
     */
    protected function goToLastPost(): ?RedirectResponse
    {
        $messageID = $this->createListView()->getLastMessageID();
        if ($messageID === null) {
            return null;
        }

        return $this->getMessageRedirect($messageID);
    }

    /**
     * Forwards the user to the first message that was written after their
     * last visit, falls back to the last message if there is none.
     */
    protected function goToFirstNewPost(): ?RedirectResponse
    {
        // Drafts have no visit time, the last message is shown.
        $lastVisitTime = $this->conversation->lastVisitTime;
        $messageID = $lastVisitTime !== null
            ? $this->createListView()->getFirstMessageIDAfter($lastVisitTime)
            : null;
        if ($messageID === null) {
            return $this->goToLastPost();
        }

        return $this->getMessageRedirect($messageID);
    }

    private function getMessageRedirect(int $messageID): RedirectResponse
    {
        return new RedirectResponse(
            LinkHandler::getInstance()->getControllerLink(self::class, [
                'object' => $this->conversation,
                'messageID' => $messageID,
            ], '#message' . $messageID)
        );
    }
}
