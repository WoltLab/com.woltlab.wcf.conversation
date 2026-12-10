<?php

namespace wcf\data\conversation;

use wcf\data\conversation\message\ConversationMessage;
use wcf\data\DatabaseObjectEditor;
use wcf\system\database\util\PreparedStatementConditionBuilder;
use wcf\system\WCF;

/**
 * Extends the conversation object with functions to create, update and delete conversations.
 *
 * @author  Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @deprecated 6.3 Use `ConversationBuilder` instead.
 *
 * @mixin Conversation
 * @extends DatabaseObjectEditor<Conversation>
 */
class ConversationEditor extends DatabaseObjectEditor
{
    /**
     * @inheritDoc
     */
    protected static $baseClass = Conversation::class;

    /**
     * Adds a new message to this conversation.
     *
     * @return void
     */
    public function addMessage(ConversationMessage $message)
    {
        $this->update([
            'lastPostID' => $message->messageID,
            'lastPoster' => $message->username,
            'lastPostTime' => $message->time,
            'lastPosterID' => $message->userID,
            'replies' => $this->replies + 1,
            'attachments' => $this->attachments + $message->attachments,
        ]);
    }

    /**
     * Resets the participants of this conversation.
     *
     * @return void
     */
    public function resetParticipants()
    {
        $sql = "DELETE FROM wcf1_conversation_to_user
                WHERE       conversationID = ?
                        AND participantID <> ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$this->conversationID, $this->userID]);
    }

    /**
     * Updates the participants of this conversation.
     *
     * @param int[] $participantIDs
     * @param int[] $invisibleParticipantIDs
     * @return void
     */
    public function updateParticipants(array $participantIDs, array $invisibleParticipantIDs = [], string $visibility = 'all')
    {
        $usernames = [];
        if ($participantIDs !== [] || $invisibleParticipantIDs !== []) {
            $conditions = new PreparedStatementConditionBuilder();
            $conditions->add("userID IN (?)", [\array_merge($participantIDs, $invisibleParticipantIDs)]);

            $sql = "SELECT  userID, username
                    FROM    wcf1_user
                    " . $conditions;
            $statement = WCF::getDB()->prepare($sql);
            $statement->execute($conditions->getParameters());
            while ($row = $statement->fetchArray()) {
                $usernames[$row['userID']] = $row['username'];
            }
        }

        if ($participantIDs !== []) {
            WCF::getDB()->beginTransaction();
            $sql = "INSERT INTO wcf1_conversation_to_user
                                (conversationID, participantID, username, isInvisible, joinedAt)
                    VALUES      (?, ?, ?, ?, ?)
                    ON DUPLICATE KEY
                    UPDATE      hideConversation = 0,
                                isInvisible = 0,
                                leftAt = 0,
                                lastMessageID = NULL,
                                lastMessageTime = 0,
                                leftByOwnChoice = 1";
            $statement = WCF::getDB()->prepare($sql);

            foreach ($participantIDs as $userID) {
                $statement->execute([
                    $this->conversationID,
                    $userID,
                    $usernames[$userID],
                    0,
                    ($visibility === 'all') ? 0 : \TIME_NOW,
                ]);
            }
            WCF::getDB()->commitTransaction();
        }

        if ($invisibleParticipantIDs !== []) {
            WCF::getDB()->beginTransaction();
            $sql = "INSERT INTO     wcf1_conversation_to_user
                                    (conversationID, participantID, username, isInvisible)
                    VALUES          (?, ?, ?, ?)";
            $statement = WCF::getDB()->prepare($sql);

            foreach ($invisibleParticipantIDs as $userID) {
                $statement->execute([
                    $this->conversationID,
                    $userID,
                    $usernames[$userID],
                    1,
                ]);
            }
            WCF::getDB()->commitTransaction();
        }

        $this->updateParticipantCount();
    }

    /**
     * Updates participant count.
     *
     * @return void
     */
    public function updateParticipantCount()
    {
        $sql = "UPDATE  wcf1_conversation conversation
                SET     participants = (
                            SELECT  COUNT(*) AS count
                            FROM    wcf1_conversation_to_user conversation_to_user
                            WHERE   conversation_to_user.conversationID = conversation.conversationID
                                AND conversation_to_user.hideConversation <> ?
                                AND conversation_to_user.participantID <> ?
                                AND conversation_to_user.isInvisible = ?
                                AND conversation_to_user.leftAt = ?
                        )
                WHERE   conversation.conversationID = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([
            Conversation::STATE_LEFT,
            $this->userID,
            0,
            0,
            $this->conversationID,
        ]);
    }

    /**
     * Removes a participant from this conversation.
     *
     * @return void
     */
    public function removeParticipant(int $userID)
    {
        $sql = "SELECT  joinedAt, isInvisible
                FROM    wcf1_conversation_to_user
                WHERE   conversationID = ?
                    AND participantID = ?";
        $statement = WCF::getDB()->prepare($sql, 1);
        $statement->execute([$this->conversationID, $userID]);
        $participantData = $statement->fetchSingleRow();

        $sql = "SELECT      messageID, time
                FROM        wcf1_conversation_message
                WHERE       conversationID = ?
                        AND time >= ?
                        AND time <= ?
                ORDER BY    time DESC";
        $statement = WCF::getDB()->prepare($sql, 1);
        $statement->execute([
            $this->conversationID,
            $participantData['joinedAt'],
            \TIME_NOW,
        ]);
        $lastMessage = $statement->fetchSingleRow();

        $sql = "UPDATE  wcf1_conversation_to_user
                SET     leftAt = ?,
                        lastMessageID = ?,
                        lastMessageTime = ?,
                        leftByOwnChoice = ?
                WHERE   conversationID = ?
                    AND participantID = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([
            \TIME_NOW,
            $lastMessage !== false ? $lastMessage['messageID'] : null,
            $lastMessage !== false ? $lastMessage['time'] : 0,
            0,
            $this->conversationID,
            $userID,
        ]);

        // The author and invisible participants are not included in the count.
        if ($userID !== $this->userID && $participantData['isInvisible'] === 0) {
            $this->updateCounters([
                'participants' => -1,
            ]);
        }
    }

    /**
     * Updates the first message of this conversation.
     *
     * @return void
     */
    public function updateFirstMessage()
    {
        $sql = "SELECT      messageID
                FROM        wcf1_conversation_message
                WHERE       conversationID = ?
                ORDER BY    time ASC";
        $statement = WCF::getDB()->prepare($sql, 1);
        $statement->execute([
            $this->conversationID,
        ]);

        $this->update([
            'firstMessageID' => $statement->fetchColumn(),
        ]);
    }

    /**
     * Updates the last message of this conversation.
     *
     * @return void
     */
    public function updateLastMessage()
    {
        $sql = "SELECT      messageID, time, userID, username
                FROM        wcf1_conversation_message
                WHERE       conversationID = ?
                ORDER BY    time DESC, messageID DESC";
        $statement = WCF::getDB()->prepare($sql, 1);
        $statement->execute([
            $this->conversationID,
        ]);
        $row = $statement->fetchArray();

        $this->update([
            'lastPostID' => $row['messageID'],
            'lastPostTime' => $row['time'],
            'lastPosterID' => $row['userID'],
            'lastPoster' => $row['username'],
        ]);
    }

    /**
     * Updates the participant counts of the given conversations.
     *
     * @param int[] $conversationIDs
     * @return void
     */
    public static function updateParticipantCounts(array $conversationIDs)
    {
        $conversationList = new ConversationList();
        $conversationList->setObjectIDs($conversationIDs);
        $conversationList->readObjects();

        foreach ($conversationList as $conversation) {
            $editor = new self($conversation);
            $editor->updateParticipantCount();
        }
    }
}
