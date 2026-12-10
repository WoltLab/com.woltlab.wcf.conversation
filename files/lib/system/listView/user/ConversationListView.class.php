<?php

namespace wcf\system\listView\user;

use wcf\data\conversation\Conversation;
use wcf\data\conversation\label\ConversationLabel;
use wcf\data\conversation\UserConversationList;
use wcf\data\DatabaseObjectList;
use wcf\event\listView\user\ConversationListViewInitialized;
use wcf\system\form\builder\field\AbstractFormField;
use wcf\system\form\builder\field\ConversationLabelFormField;
use wcf\system\interaction\bulk\user\ConversationBulkInteractions;
use wcf\system\interaction\user\ConversationInteractions;
use wcf\system\listView\AbstractListView;
use wcf\system\view\filter\AbstractFilter;
use wcf\system\view\filter\BooleanFilter;
use wcf\system\view\filter\exception\InvalidFilterValue;
use wcf\system\view\filter\TextFilter;
use wcf\system\view\filter\UserFilter;
use wcf\system\listView\ListViewSortField;
use wcf\system\WCF;
use wcf\util\HtmlString;

/**
 * @author Olaf Braun
 * @copyright 2001-2025 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.2
 *
 * @extends AbstractListView<Conversation, UserConversationList>
 */
final class ConversationListView extends AbstractListView
{
    public readonly string $filter;

    public function __construct(string $filter = '')
    {
        if ($filter === '' || \in_array($filter, UserConversationList::$availableFilters, true)) {
            $this->filter = $filter;
        } else {
            $this->filter = '';
        }

        $this->addAvailableSortFields([
            new ListViewSortField('time', 'wcf.global.date'),
            new ListViewSortField('subject', 'wcf.global.title'),
            new ListViewSortField(
                'lastPostTime',
                'wcf.conversation.lastPostTime',
                // Drafts are not joined with `wcf1_conversation_to_user`.
                $this->filter === 'draft' ? '' : UserConversationList::LAST_POST_TIME_SQL
            ),
            new ListViewSortField('username', 'wcf.user.username'),
            new ListViewSortField('replies', 'wcf.conversation.replies'),
            new ListViewSortField('participants', 'wcf.conversation.participants'),
        ]);

        $this->addAvailableFilter(new TextFilter('subject', 'wcf.global.title'));
        // Participants in draft conversations are not yet stored in the `wcf1_conversation_to_user` table,
        // they are serialized in `draftData`.
        if ($filter !== 'draft') {
            $this->addAvailableFilter($this->getParticipantFilter());
            $this->addAvailableFilter($this->getNoOtherParticipantsFilter());
        }
        if (ConversationLabel::getUserLabels() !== []) {
            $this->addAvailableFilter($this->getLabelFilter());
        }

        $this->setInteractionProvider(new ConversationInteractions());
        $this->setBulkInteractionProvider(new ConversationBulkInteractions());

        $this->setItemsPerPage(WCF::getUser()->conversationsPerPage ?: \CONVERSATIONS_PER_PAGE);
        $this->setDefaultSortField(\CONVERSATION_LIST_DEFAULT_SORT_FIELD);
        $this->setDefaultSortOrder(\CONVERSATION_LIST_DEFAULT_SORT_ORDER);
        $this->setCssClassName("discussionList conversationList");
        $this->setContainerCssClassName('discussionList__container conversationList__container');
        $this->setMarkAsReadEndpoint('core/conversations/%s/mark-as-read');
    }

    #[\Override]
    protected function createObjectList(): UserConversationList
    {
        return new UserConversationList(WCF::getUser()->userID, $this->filter);
    }

    #[\Override]
    public function renderItems(): string
    {
        return WCF::getTPL()->render('wcf', 'conversationListItems', ['view' => $this]);
    }

    #[\Override]
    protected function getInitializedEvent(): ConversationListViewInitialized
    {
        return new ConversationListViewInitialized($this);
    }

    #[\Override]
    public function getParameters(): array
    {
        return ['filter' => $this->filter];
    }

    private function getParticipantFilter(): AbstractFilter
    {
        return new class(id: 'participants', languageItem: 'wcf.conversation.participants') extends UserFilter {
            #[\Override]
            public function applyFilter(DatabaseObjectList $list, string $value): void
            {
                // The condition is split into two branches in order to account for invisible participants.
                // Invisible participants are only visible to the conversation starter and remain invisible
                // until they write their first message.
                //
                // We need to protect these users from being exposed as participants by including them for
                // any conversation that the current user has started. For all other conversations, users
                // flagged with `isInvisible = 0` must be excluded.
                //
                // See https://github.com/WoltLab/com.woltlab.wcf.conversation/issues/131
                $list->getConditionBuilder()->add(
                    "(
                        (
                            conversation.userID = ?
                            AND conversation.conversationID IN (
                                SELECT      conversationID
                                FROM        wcf1_conversation_to_user
                                WHERE       participantID = ?
                            )
                        )
                        OR
                        (
                            conversation.userID <> ?
                            AND conversation.conversationID IN (
                                SELECT      conversationID
                                FROM        wcf1_conversation_to_user
                                WHERE       participantID = ?
                                        AND isInvisible = ?
                            )
                        )
                    )",
                    [
                        // Parameters for the first condition.
                        WCF::getUser()->userID,
                        $value,

                        // Parameters for the second condition.
                        WCF::getUser()->userID,
                        $value,
                        0,
                    ]
                );
            }
        };
    }

    /**
     * Matches conversations in which the active user is the only remaining participant.
     *
     * Participants are considered gone if they have left the conversation, have been
     * removed from it or their user account has been deleted.
     */
    private function getNoOtherParticipantsFilter(): BooleanFilter
    {
        return new class('noOtherParticipants', 'wcf.conversation.filter.noOtherParticipants') extends BooleanFilter {
            #[\Override]
            public function applyFilter(DatabaseObjectList $list, string $value): void
            {
                // Invisible participants are only taken into account for conversations
                // that the active user has started, see the participant filter above.
                $list->getConditionBuilder()->add(
                    "NOT EXISTS (
                        SELECT  1
                        FROM    wcf1_conversation_to_user other_participant
                        WHERE   other_participant.conversationID = conversation.conversationID
                            AND other_participant.participantID IS NOT NULL
                            AND other_participant.participantID <> ?
                            AND other_participant.hideConversation <> ?
                            AND other_participant.leftAt = ?
                            AND (
                                conversation.userID = ?
                                OR other_participant.isInvisible = ?
                            )
                    )",
                    [
                        WCF::getUser()->userID,
                        Conversation::STATE_LEFT,
                        0,
                        WCF::getUser()->userID,
                        0,
                    ]
                );
            }
        };
    }

    private function getLabelFilter(): AbstractFilter
    {
        return new class extends AbstractFilter {
            public function __construct()
            {
                parent::__construct('label', 'wcf.label.label');
            }

            #[\Override]
            public function getFormField(): AbstractFormField
            {
                return ConversationLabelFormField::create('label')
                    ->label(HtmlString::fromText($this->getLabel()))
                    ->labels(ConversationLabel::getUserLabels())
                    ->invertible();
            }

            #[\Override]
            public function applyFilter(DatabaseObjectList $list, string $value): void
            {
                $labels = ConversationLabel::getUserLabels();
                $labelID = (int)$value;

                if ($labelID === -1) {
                    if ($labels !== []) {
                        $list->getConditionBuilder()->add(
                            "{$list->getDatabaseTableAlias()}.{$list->getDatabaseTableIndexName()} NOT IN (
                                SELECT  conversationID
                                FROM    wcf1_conversation_label_to_object
                                WHERE   labelID IN (?)
                            )",
                            [\array_keys($labels)]
                        );
                    }

                    return;
                }

                if (!isset($labels[$labelID])) {
                    throw new InvalidFilterValue("Invalid value '{$value}' for filter '{$this->id}' given.");
                }

                $list->getConditionBuilder()->add(
                    "{$list->getDatabaseTableAlias()}.{$list->getDatabaseTableIndexName()} IN (
                        SELECT  conversationID
                        FROM    wcf1_conversation_label_to_object
                        WHERE   labelID = ?
                    )",
                    [$labelID]
                );
            }

            #[\Override]
            public function renderValue(string $value): string
            {
                if ((int)$value === -1) {
                    return WCF::getLanguage()->get('wcf.label.withoutSelection');
                }

                return ConversationLabel::getUserLabels()[(int)$value]->label;
            }

            #[\Override]
            public function serializeValue(mixed $value): string
            {
                // `0` represents "no selection" and must not result in an active filter.
                $labelID = (int)$value;

                return $labelID === 0 ? '' : (string)$labelID;
            }
        };
    }

    #[\Override]
    public function isAccessible(): bool
    {
        return \MODULE_CONVERSATION === 1
            && !WCF::getUser()->isGuest()
            && WCF::getSession()->hasPermission('user.conversation.canUseConversation');
    }
}
