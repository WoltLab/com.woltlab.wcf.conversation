{capture assign='pageTitle'}{$conversation->subject}{if $pageNo > 1} - {lang}wcf.page.pageNo{/lang}{/if}{/capture}

{capture assign='contentHeader'}
	<header class="contentHeader">
		<div class="contentHeaderIcon">
			{@$conversation->getUserProfile()->getAvatar()->getImageTag(64)}
		</div>

		{include file='conversationContentHeaderTitle'}

		{hascontent}
			<nav class="contentHeaderNavigation">
				<ul>
					{content}
						{if $quickReplyForm !== null}
							<li class="jsOnly">
								<button type="button" class="button buttonPrimary conversationQuickReplyButton">
									{icon name='reply'}
									<span>{lang}wcf.conversation.message.button.add{/lang}</span>
								</button>
							</li>
						{/if}
						{event name='contentHeaderNavigation'}
					{/content}
				</ul>
			</nav>
		{/hascontent}
	</header>
{/capture}

{capture assign='contentInteractionButtons'}
	<div class="conversation contentInteractionButton">
		{unsafe:$interactionContextMenu->render()}
	</div>
{/capture}

{include file='header'}

{if !$conversation->isDraft}
	<section class="section">
		<h2 class="sectionTitle">{lang}wcf.conversation.participants{/lang}</h2>

		{include file='conversationParticipantList'}
	</section>
{/if}

<div class="{$listView->getContainerCssClassName()}">
	{if !$listView->countItems()}
		{* The list view is hidden without any messages, which happens if the active user joined the conversation after the last message was written. *}
		<div class="messageListView conversationMessageListView conversationMessageListView--empty" id="conversationMessageListViewEmpty">
			{if $listView->showPreviousMessagesNotice()}
				<woltlab-core-notice type="info" class="conversationMessageListView__visibilityNotice">{lang}wcf.conversation.visibility.previousMessages{/lang}</woltlab-core-notice>
			{/if}
			{include file='conversationMessageListItemsModificationLog' modificationLogEntries=$listView->getTrailingModificationLogEntries()}
			{if $listView->showNextMessagesNotice()}
				<woltlab-core-notice type="info" class="conversationMessageListView__visibilityNotice">{lang}wcf.conversation.visibility.nextMessages{/lang}</woltlab-core-notice>
			{/if}
		</div>
	{/if}

	{unsafe:$listView->render()}
</div>

{if !$conversation->leftAt}
	<div class="conversationMessageListView__newMessages" id="conversationNewMessages" hidden>
		<button type="button" class="button buttonPrimary"></button>
	</div>

	<script data-relocate="true">
		require(['WoltLabSuite/Core/Conversation/Component/NewMessages'], ({ setup }) => {
			{jsphrase name='wcf.conversation.message.newMessages'}

			setup(
				'{unsafe:$listView->getID()|encodeJS}',
				{$conversation->conversationID},
				{$listView->getReferenceTimeForNewMessages()}
			);
		});
	</script>
{/if}

<script data-relocate="true">
	require([
		'WoltLabSuite/Core/Component/Quote/Message',
		'WoltLabSuite/Core/Conversation/Component/ParticipantList',
	], ({ registerContainer }, { reloadParticipantList }) => {
		registerContainer('.listView__item.messageListView__item', '.messageListView__item__message', 'com.woltlab.wcf.conversation.message');

		// The container is missing if no interactions are available.
		const contextMenu = document.getElementById('{unsafe:$interactionContextMenu->getContainerID()|encodeJS}');
		contextMenu?.addEventListener('interaction:invalidate', () => reloadConversation());
		contextMenu?.addEventListener('interaction:invalidate-all', () => reloadConversation());

		function reloadConversation() {
			void reloadParticipantList({$conversation->conversationID});

			// The interactions can create modification log entries, which are part of the message list.
			document.getElementById('{unsafe:$listView->getID()|encodeJS}_items').dispatchEvent(new CustomEvent('interaction:invalidate-all'));
		}

		// The list view takes over once it contains messages, e.g. after new
		// messages have been loaded.
		const emptyListView = document.getElementById('conversationMessageListViewEmpty');
		if (emptyListView !== null) {
			const items = document.getElementById('{unsafe:$listView->getID()|encodeJS}_items');
			items.addEventListener('list-view:items-loaded', () => {
				if (!items.hidden) {
					emptyListView.remove();
				}
			});
		}
	});
</script>

{if $quickReplyForm !== null}
	{assign var='quickReplyUserProfile' value=$__wcf->getUserProfileHandler()->getUserProfile()}
	<section class="messageListView__item conversationQuickReply" id="conversationQuickReplyContainer">
		{include file='messageListViewSidebar' userProfile=$quickReplyUserProfile isReply=true}

		<div class="messageListView__item__main">
			{if !$conversation->isDraft}
				{if !$conversation->hasOtherParticipants()}
					<woltlab-core-notice type="warning">{lang}wcf.conversation.noParticipantsWarning{/lang}</woltlab-core-notice>
				{/if}
				{if $participants[$__wcf->user->userID]->isInvisible}
					<woltlab-core-notice type="warning" class="conversationQuickReply__invisibleParticipantWarning">{lang}wcf.conversation.invisibleParticipantWarning{/lang}</woltlab-core-notice>
				{/if}
			{/if}

			<div id="conversationQuickReplyForm">
				{unsafe:$quickReplyForm->getHtml()}
			</div>
		</div>
	</section>

	{capture assign='quickReplyEndpoint'}{link controller='ConversationQuickReply' id=$conversation->conversationID encode=false}{/link}{/capture}
	<script data-relocate="true">
		require(['WoltLabSuite/Core/Conversation/Component/QuickReply'], ({ setup }) => {
			{jsphrase name='wcf.conversation.message.quickReply.discard.confirmMessage'}
			{jsphrase name='wcf.conversation.message.quickReply.discard.confirmMessage.description'}

			setup(
				document.getElementById('conversationQuickReplyForm'),
				'{unsafe:$quickReplyForm->getId()|encodeJS}',
				'{unsafe:$listView->getID()|encodeJS}',
				'{unsafe:$quickReplyEndpoint|encodeJS}',
				{$conversation->conversationID}
			);
		});
	</script>
{/if}

{include file='footer'}
