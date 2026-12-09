<?php

namespace wcf\system\listView\user;

use wcf\command\conversation\MarkConversationAsRead;
use wcf\data\attachment\Attachment;
use wcf\data\conversation\Conversation;
use wcf\data\conversation\message\ConversationMessage;
use wcf\data\conversation\message\ConversationMessageList;
use wcf\data\modification\log\ConversationLogModificationLogList;
use wcf\data\modification\log\ViewableConversationModificationLog;
use wcf\event\listView\user\ConversationMessageListViewInitialized;
use wcf\system\cache\runtime\ConversationMessageRuntimeCache;
use wcf\system\cache\runtime\ConversationRuntimeCache;
use wcf\system\interaction\InteractionContextMenuComponentConfiguration;
use wcf\system\interaction\user\ConversationMessageInteractions;
use wcf\system\listView\AbstractListView;
use wcf\system\listView\ListViewSortField;
use wcf\system\user\signature\SignatureCache;
use wcf\system\WCF;

/**
 * List view for the messages of a conversation.
 *
 * The messages are restricted to the period in which the active user has
 * been a participant of the conversation. Every query of this list view,
 * including the counters and the navigation, is based on the conditions of
 * its object list to keep the messages outside this period hidden.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends AbstractListView<ConversationMessage, ConversationMessageList>
 */
final class ConversationMessageListView extends AbstractListView
{
    private bool $itemsPrepared = false;

    private bool $isMarkedAsRead = false;

    /**
     * Last visit time of the active user before the messages have been
     * marked as read, the messages after it are new.
     */
    private int $visitTime;

    private int $firstNewMessageID;

    /**
     * Modification log entries of the conversation between the first message
     * on the active page and the first message on the next page, `false` if
     * they are not shown.
     */
    private ConversationLogModificationLogList|false $modificationLogList;

    /**
     * Modification log entries following the last message on the active page.
     *
     * @var list<ViewableConversationModificationLog>
     */
    private array $trailingModificationLogEntries;

    public function __construct(public readonly int $conversationID)
    {
        $this->addAvailableSortField(new ListViewSortField('time', 'wcf.global.date'));
        $this->setDefaultSortField('time');
        $this->setDefaultSortOrder('ASC');
        $this->setAllowSorting(false);
        $this->setAllowFiltering(false);
        $this->setShowHeader(false);
        $this->setInteractionProvider(new ConversationMessageInteractions());
        $this->setInteractionContextMenuComponentConfiguration(
            new InteractionContextMenuComponentConfiguration(
                cssClassName: 'messageListView__item__interactions',
                buttonCssClassName: 'button buttonGhost small',
            )
        );

        $this->setItemsPerPage((int)WCF::getUser()->conversationMessagesPerPage ?: \CONVERSATION_MESSAGES_PER_PAGE);

        $this->setCssClassName('messageListView conversationMessageListView');
        $this->setContainerCssClassName('messageListView__container');
    }

    #[\Override]
    protected function createObjectList(): ConversationMessageList
    {
        $objectList = new ConversationMessageList();

        $conversation = $this->getConversation();
        if ($conversation === null) {
            $objectList->getConditionBuilder()->add('1 = 0');

            return $objectList;
        }

        $objectList->getConditionBuilder()->add(
            'conversation_message.conversationID = ?',
            [$conversation->conversationID]
        );

        // Participants only see the messages that were written while they
        // participated.
        $joinedAt = $this->getJoinedAt($conversation);
        if ($joinedAt > 0) {
            $objectList->getConditionBuilder()->add(
                'conversation_message.time >= ?',
                [$joinedAt]
            );
        }
        $leftAt = $this->getLeftAt($conversation);
        if ($leftAt > 0) {
            $objectList->getConditionBuilder()->add(
                'conversation_message.time <= ?',
                [$leftAt]
            );
        }

        return $objectList;
    }

    #[\Override]
    public function isAccessible(): bool
    {
        if (
            \MODULE_CONVERSATION === 0
            || WCF::getUser()->isGuest()
            || !WCF::getSession()->hasPermission('user.conversation.canUseConversation')
        ) {
            return false;
        }

        return $this->getConversation()?->canRead() ?? false;
    }

    #[\Override]
    public function getParameters(): array
    {
        return ['conversationID' => $this->conversationID];
    }

    #[\Override]
    protected function getInitializedEvent(): ConversationMessageListViewInitialized
    {
        return new ConversationMessageListViewInitialized($this);
    }

    public function getConversation(): ?Conversation
    {
        return ConversationRuntimeCache::getInstance()->getObject($this->conversationID);
    }

    #[\Override]
    public function getItems(): array
    {
        $items = parent::getItems();

        if (!$this->itemsPrepared) {
            $this->itemsPrepared = true;
            $this->prepareItems($items);
        }

        return $items;
    }

    /**
     * Marks the conversation as read after rendering the messages, this
     * covers every page that is loaded through the list view.
     */
    #[\Override]
    public function renderItems(): string
    {
        // The messages must be flagged as new before they are marked as read.
        $this->getVisitTime();

        $template = WCF::getTPL()->render('wcf', 'conversationMessageListItems', ['view' => $this]);

        $this->markAsRead();

        return $template;
    }

    /**
     * Marks the conversation as read up to the last message on the active
     * page. Does nothing on further calls.
     */
    public function markAsRead(): void
    {
        if ($this->isMarkedAsRead) {
            return;
        }
        $this->isMarkedAsRead = true;

        // A single message that is rendered again, e.g. after an edit, must
        // not mark the unread messages before it as read.
        if ($this->getObjectIDFilter() !== null) {
            return;
        }

        $conversation = $this->getConversation();
        if ($conversation === null) {
            return;
        }

        $this->getVisitTime();

        // Loads the messages of the active page, the max time is derived from them.
        $items = $this->getItems();
        $maxTime = $this->getObjectList()->getMaxTime();

        if (
            $conversation->isNew()
            && (
                $maxTime > $conversation->lastVisitTime
                || ($conversation->joinedAt !== null && $items === [])
            )
        ) {
            // The last message of the conversation is shown, this covers
            // messages that are written while the page is being loaded. No
            // message is shown if the active user joined the conversation
            // after the last message, they have seen everything up to now.
            $visitTime = $items === [] || $maxTime === $conversation->lastPostTime ? \TIME_NOW : $maxTime;

            new MarkConversationAsRead($conversation, WCF::getUser(), $visitTime)();
        }
    }

    /**
     * Returns true if the given message has not been read by the active user.
     *
     * The messages of the active user are never new to them. A reply does not
     * mark the conversation as read while messages of other participants are
     * unread, the reply is written after the visit time in that case.
     */
    public function isNewMessage(ConversationMessage $message): bool
    {
        if ($message->userID !== null && $message->userID === WCF::getUser()->userID) {
            return false;
        }

        return $this->getConversation()?->isDraft === 0
            && $message->time > $this->getVisitTime();
    }

    /**
     * Returns true if the given message is the first unread message on the
     * active page that is preceded by a read message, the messages below are new.
     */
    public function isFirstNewMessage(ConversationMessage $message): bool
    {
        if (!isset($this->firstNewMessageID)) {
            $this->firstNewMessageID = $this->findFirstNewMessageID();
        }

        return $this->firstNewMessageID === $message->messageID;
    }

    /**
     * Returns true if the given message has been written by the author of
     * the conversation.
     */
    public function isByConversationAuthor(ConversationMessage $message): bool
    {
        return $message->userID !== null
            && $message->userID === $this->getConversation()?->userID;
    }

    /**
     * Returns the number of messages on the previous pages, the messages on
     * the active page are numbered consecutively starting after this offset.
     * Returns `null` if a single message is rendered that is not part of
     * this conversation.
     */
    public function getMessageNumberOffset(): ?int
    {
        $objectID = $this->getObjectIDFilter();
        if ($objectID !== null) {
            $message = ConversationMessageRuntimeCache::getInstance()->getObject((int)$objectID);
            if ($message === null || $message->conversationID !== $this->conversationID) {
                return null;
            }

            // The conditions of this list view are restricted to the message itself,
            // the preceding messages must be counted using an unfiltered list view.
            return new self($this->conversationID)->countMessagesUpTo($message) - 1;
        }

        // Initializes the object list, which clamps the page number to the last page.
        $this->getObjectList();

        return ($this->getPageNo() - 1) * $this->getItemsPerPage();
    }

    /**
     * Returns the attachments of the given message on the active page.
     *
     * @return Attachment[]
     */
    public function getAttachments(ConversationMessage $message): array
    {
        // The permissions of the attachments are set while preparing the items.
        $this->getItems();

        return $this->getObjectList()->getAttachments()?->getGroupedObjects($message->messageID) ?? [];
    }

    /**
     * Returns true if the notice that the messages written before the active
     * user joined the conversation are hidden is shown above the messages.
     */
    public function showPreviousMessagesNotice(): bool
    {
        if ($this->getObjectIDFilter() !== null) {
            return false;
        }

        // Initializes the object list, which clamps the page number to the last page.
        $this->getObjectList();

        $conversation = $this->getConversation();

        return $this->getPageNo() === 1
            && $conversation !== null
            && $this->getJoinedAt($conversation) > 0;
    }

    /**
     * Returns true if the notice that the messages written after the active
     * user was removed from the conversation are hidden is shown below the messages.
     */
    public function showNextMessagesNotice(): bool
    {
        if ($this->getObjectIDFilter() !== null) {
            return false;
        }

        // Initializes the object list, which clamps the page number to the last page.
        $this->getObjectList();

        $conversation = $this->getConversation();

        return $this->getPageNo() >= $this->countPages()
            && $conversation !== null
            && $this->getLeftAt($conversation) > 0;
    }

    /**
     * Returns the time after which every message in this list view has been
     * written, which is right before the active user joined the conversation,
     * or `0` if they can see all messages.
     *
     * The check for new messages uses it as the reference while no message is
     * shown, which happens if the active user joined the conversation after the
     * last message was written.
     */
    public function getReferenceTimeForNewMessages(): int
    {
        $conversation = $this->getConversation();
        if ($conversation === null) {
            return 0;
        }

        $joinedAt = $this->getJoinedAt($conversation);

        return $joinedAt > 0 ? $joinedAt - 1 : 0;
    }

    /**
     * Returns the modification log entries that precede the given message
     * and follow the previous message on the active page.
     *
     * The entries must be fetched in the order of the messages, each entry
     * is returned only once.
     *
     * @return list<ViewableConversationModificationLog>
     */
    public function getModificationLogEntriesBefore(ConversationMessage $message): array
    {
        $modificationLogList = $this->getModificationLogList();
        if ($modificationLogList === null) {
            return [];
        }

        return \array_values($modificationLogList->getEntriesUntil($message->time));
    }

    /**
     * Returns the modification log entries that follow the last message on
     * the active page.
     *
     * @return list<ViewableConversationModificationLog>
     */
    public function getTrailingModificationLogEntries(): array
    {
        if (!isset($this->trailingModificationLogEntries)) {
            $modificationLogList = $this->getModificationLogList();
            $this->trailingModificationLogEntries = $modificationLogList === null
                ? []
                : \array_values($modificationLogList->getEntriesUntil(\PHP_INT_MAX));
        }

        return $this->trailingModificationLogEntries;
    }

    /**
     * Returns the number of the page that contains the given message.
     *
     * This initializes the object list, the page number of this list view
     * cannot be changed afterwards.
     */
    public function getPageNoOfMessage(ConversationMessage $message): int
    {
        $messages = $this->countMessagesUpTo($message);

        return \max(1, (int)\ceil($messages / $this->getItemsPerPage()));
    }

    /**
     * Returns the id of the last message in this list view.
     *
     * This initializes the object list, the page number of this list view
     * cannot be changed afterwards.
     */
    public function getLastMessageID(): ?int
    {
        $conditionBuilder = $this->getObjectList()->getConditionBuilder();

        $sql = "SELECT      conversation_message.messageID
                FROM        wcf1_conversation_message conversation_message
                {$conditionBuilder}
                ORDER BY    conversation_message.time DESC, conversation_message.messageID DESC";
        $statement = WCF::getDB()->prepare($sql, 1);
        $statement->execute($conditionBuilder->getParameters());
        $messageID = $statement->fetchSingleColumn();

        return $messageID !== false ? (int)$messageID : null;
    }

    /**
     * Returns the id of the first message in this list view that was written
     * after the given time.
     *
     * This initializes the object list, the page number of this list view
     * cannot be changed afterwards.
     */
    public function getFirstMessageIDAfter(int $time): ?int
    {
        $conditionBuilder = clone $this->getObjectList()->getConditionBuilder();
        $conditionBuilder->add('conversation_message.time > ?', [$time]);

        $sql = "SELECT      conversation_message.messageID
                FROM        wcf1_conversation_message conversation_message
                {$conditionBuilder}
                ORDER BY    conversation_message.time ASC, conversation_message.messageID ASC";
        $statement = WCF::getDB()->prepare($sql, 1);
        $statement->execute($conditionBuilder->getParameters());
        $messageID = $statement->fetchSingleColumn();

        return $messageID !== false ? (int)$messageID : null;
    }

    /**
     * Returns the number of messages in this list view that were written
     * after the given time.
     *
     * This initializes the object list, the page number of this list view
     * cannot be changed afterwards.
     */
    public function countMessagesAfter(int $time): int
    {
        $conditionBuilder = clone $this->getObjectList()->getConditionBuilder();
        $conditionBuilder->add('conversation_message.time > ?', [$time]);

        $sql = "SELECT  COUNT(*)
                FROM    wcf1_conversation_message conversation_message
                {$conditionBuilder}";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute($conditionBuilder->getParameters());

        return (int)$statement->fetchSingleColumn();
    }

    /**
     * Returns the number of messages in this list view up to and including
     * the given message.
     */
    private function countMessagesUpTo(ConversationMessage $message): int
    {
        // Either the time must be strictly smaller or the time must be equal and
        // the messageID must be smaller, matching the `time, messageID` sorting.
        $conditionBuilder = clone $this->getObjectList()->getConditionBuilder();
        $conditionBuilder->add(
            '(
                conversation_message.time < ?
                OR (conversation_message.time = ? AND conversation_message.messageID < ?)
                OR conversation_message.messageID = ?
            )',
            [$message->time, $message->time, $message->messageID, $message->messageID]
        );

        $sql = "SELECT  COUNT(*)
                FROM    wcf1_conversation_message conversation_message
                {$conditionBuilder}";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute($conditionBuilder->getParameters());

        return (int)$statement->fetchSingleColumn();
    }

    /**
     * Returns the last visit time of the active user, which is read once
     * before the conversation is marked as read.
     */
    private function getVisitTime(): int
    {
        if (!isset($this->visitTime)) {
            $conversation = $this->getConversation();

            // `??` must not be applied to the property, see `getJoinedAt()`.
            $lastVisitTime = $conversation?->lastVisitTime;
            $this->visitTime = $lastVisitTime ?? 0;
        }

        return $this->visitTime;
    }

    /**
     * Returns the id of the first new message on the active page or `0` if
     * there is none. A new message at the top of the page is ignored, the
     * separator is only meaningful after a message that is not new, which
     * includes the messages of the active user.
     */
    private function findFirstNewMessageID(): int
    {
        $isFirstItem = true;
        foreach ($this->getItems() as $message) {
            if ($this->isNewMessage($message)) {
                return $isFirstItem ? 0 : $message->messageID;
            }

            $isFirstItem = false;
        }

        return 0;
    }

    /**
     * Returns the time at which the active user joined the conversation or
     * `0` if they can see the messages written before. Drafts have no
     * participants, the value is `0` for them.
     *
     * The data of the participant is loaded on demand by `Conversation::__get()`.
     * It must be read as a regular property, `isset()`, `empty()` and `??`
     * rely on `__isset()`, which does not know about this data.
     */
    private function getJoinedAt(Conversation $conversation): int
    {
        $joinedAt = $conversation->joinedAt;

        return $joinedAt ?? 0;
    }

    /**
     * Returns the time at which the active user left the conversation or
     * `0` if they are still participating. Drafts have no participants,
     * the value is `0` for them.
     *
     * @see self::getJoinedAt()
     */
    private function getLeftAt(Conversation $conversation): int
    {
        $leftAt = $conversation->leftAt;

        return $leftAt ?? 0;
    }

    private function getModificationLogList(): ?ConversationLogModificationLogList
    {
        if (!isset($this->modificationLogList)) {
            $this->modificationLogList = $this->loadModificationLogList() ?? false;
        }

        return $this->modificationLogList ?: null;
    }

    /**
     * Loads the modification log entries of the conversation that were
     * created between the first message on the active page and the first
     * message on the next page. The entries on the first page start when the
     * active user joined the conversation, the entries on the last page end
     * when the active user left the conversation. Without any messages, all
     * entries of this period are loaded.
     *
     * Only the actions of participants that are visible to the active user
     * are shown.
     */
    private function loadModificationLogList(): ?ConversationLogModificationLogList
    {
        // A single item is rendered when an item is refreshed, the
        // surrounding log entries are already shown.
        if ($this->getObjectIDFilter() !== null) {
            return null;
        }

        $conversation = $this->getConversation();
        if ($conversation === null) {
            return null;
        }

        $userIDs = $this->getModificationLogUserIDs($conversation);
        if ($userIDs === []) {
            return null;
        }

        $items = $this->getItems();
        $leftAt = $this->getLeftAt($conversation);
        $endTime = $leftAt > 0 ? $leftAt : \TIME_NOW;

        $modificationLogList = new ConversationLogModificationLogList($conversation->conversationID);
        if ($items === []) {
            $modificationLogList->getConditionBuilder()->add(
                "modification_log.time BETWEEN ? AND ?",
                [$this->getJoinedAt($conversation), $endTime]
            );
        } else {
            $firstMessage = \reset($items);
            $lastMessage = \end($items);

            $startTime = $firstMessage->time;
            $joinedAt = $this->getJoinedAt($conversation);
            if ($this->getPageNo() === 1 && $joinedAt > 0) {
                $startTime = $joinedAt;
            }

            // The log ends right before the first message of the next page,
            // matching the `time, messageID` sorting of the message list.
            $nextCondition = clone $this->getObjectList()->getConditionBuilder();
            $nextCondition->add(
                '(conversation_message.time > ? OR (conversation_message.time = ? AND conversation_message.messageID > ?))',
                [$lastMessage->time, $lastMessage->time, $lastMessage->messageID]
            );

            $modificationLogList->getConditionBuilder()->add(
                "modification_log.time BETWEEN ? AND COALESCE((
                    SELECT  MIN(conversation_message.time) - 1
                    FROM    wcf1_conversation_message conversation_message
                    {$nextCondition}
                ), ?)",
                [$startTime, ...$nextCondition->getParameters(), $endTime]
            );
        }
        $modificationLogList->getConditionBuilder()->add('modification_log.userID IN (?)', [$userIDs]);
        $modificationLogList->sqlOrderBy = 'modification_log.time ASC, modification_log.logID ASC';
        $modificationLogList->readObjects();

        return $modificationLogList;
    }

    /**
     * Returns the ids of the users whose modification log entries are shown,
     * which are the participants that are visible to the active user.
     *
     * @return int[]
     */
    private function getModificationLogUserIDs(Conversation $conversation): array
    {
        // The author of the conversation can see the invisible participants.
        $isAuthor = $conversation->userID === WCF::getUser()->userID;

        $sql = "SELECT  participantID
                FROM    wcf1_conversation_to_user
                WHERE   conversationID = ?
                    AND participantID IS NOT NULL
                    " . ($isAuthor ? '' : 'AND isInvisible = 0');
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$conversation->conversationID]);
        $userIDs = \array_map('intval', $statement->fetchAll(\PDO::FETCH_COLUMN));

        // Drafts do not store their participants in `wcf1_conversation_to_user`.
        if ($conversation->isDraft === 1 && $conversation->userID !== null) {
            $userIDs[] = $conversation->userID;
        }

        return $userIDs;
    }

    /**
     * @param ConversationMessage[] $messages
     */
    private function prepareItems(array $messages): void
    {
        $signatureUserIDs = [];
        foreach ($messages as $message) {
            if (
                \MODULE_USER_SIGNATURE === 1
                && $message->userID !== null
                && $message->getUserProfile()->showSignature()
            ) {
                $signatureUserIDs[] = $message->userID;
            }
        }

        if ($signatureUserIDs !== []) {
            SignatureCache::getInstance()->cacheUserSignature(\array_unique($signatureUserIDs));
        }

        $this->getObjectList()->getAttachments()?->setPermissions([
            'canDownload' => true,
            'canViewPreview' => true,
        ]);
    }
}
