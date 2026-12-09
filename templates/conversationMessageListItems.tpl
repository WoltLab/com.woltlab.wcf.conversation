{assign var='messageNumber' value=$view->getMessageNumberOffset()}
{assign var='conversation' value=$view->getConversation()}
{* Without any messages, the list is hidden and the page shows the notices and the log entries instead. *}
{assign var='hasItems' value=$view->getItems()|count}
{if $hasItems && $view->showPreviousMessagesNotice()}
	<woltlab-core-notice type="info" class="conversationMessageListView__visibilityNotice">{lang}wcf.conversation.visibility.previousMessages{/lang}</woltlab-core-notice>
{/if}
{foreach from=$view->getItems() item='message'}
	{if $messageNumber !== null}
		{assign var='messageNumber' value=$messageNumber + 1}
	{/if}
	{assign var='userProfile' value=$message->getUserProfile()}
	{include file='conversationMessageListItemsModificationLog' modificationLogEntries=$view->getModificationLogEntriesBefore($message)}
	{if $view->isFirstNewMessage($message)}
		<div class="messageListView__separator">
			<span class="messageListView__separator__label">{lang}wcf.conversation.message.listView.newMessages{/lang}</span>
		</div>
	{/if}
	{capture assign='messageAccessibleName'}{if $messageNumber !== null}{lang}wcf.conversation.message.accessibleName.number{/lang}{else}{lang}wcf.conversation.message.accessibleName{/lang}{/if}{/capture}
	{assign var='isConversationAuthor' value=$view->isByConversationAuthor($message)}
	<article
		class="
			listView__item messageListView__item
			{if $isConversationAuthor}messageListView__item--contentAuthor{/if}
			{if $userProfile->userOnlineGroupID}userOnlineGroupMarking{$userProfile->userOnlineGroupID}{/if}
		"
		data-object-id="{$message->getObjectID()}"
		data-time="{$message->time}"
		id="message{$message->messageID}"
		role="region"
		aria-label="{unsafe:$messageAccessibleName}"
	>
		{include file='messageListViewSidebar' userProfile=$userProfile isContentAuthor=$isConversationAuthor contentAuthorTitlePhrase='wcf.conversation.message.conversationAuthor'}

		<div class="messageListView__item__main">
			<header class="messageListView__item__header">
				<a href="{$message->getLink()}" rel="nofollow" class="messageListView__item__time">{time time=$message->time}</a>

				{hascontent}
					<div class="messageListView__item__badges">
						{content}
							{if $view->isNewMessage($message)}
								<span class="badge newMessageBadge">{lang}wcf.message.new{/lang}</span>
							{/if}

							{event name='badges'}
						{/content}
					</div>
				{/hascontent}

				{event name='header'}

				{if $messageNumber !== null}
					<div class="messageListView__item__toolbar">
						<a href="{$message->getLink()}" rel="nofollow" class="messageListView__item__number">#{#$messageNumber}</a>
					</div>
				{/if}
			</header>

			{hascontent}
				<div class="messageListView__item__notices">
					{content}
						{event name='noticesBeforeMessage'}
					{/content}
				</div>
			{/hascontent}

			{event name='beforeMessage'}

			<div class="messageListView__item__message htmlContent">
				{unsafe:$message->getFormattedMessage()}
			</div>

			{include file='entryAttachments' attachments=$view->getAttachments($message)}

			{if MODULE_USER_SIGNATURE && $userProfile->showSignature()}
				<div class="messageListView__item__signature htmlContent">
					{unsafe:$userProfile->getSignature()}
				</div>
			{/if}

			{hascontent}
				<div class="messageListView__item__notices">
					{content}
						{if $message->editCount}
							<div class="messageListView__item__notice messageListView__item__notice--edited">{lang}wcf.conversation.message.editNote{/lang}</div>
						{/if}

						{event name='noticesAfterMessage'}
					{/content}
				</div>
			{/hascontent}

			{event name='afterMessage'}

			<footer class="messageListView__item__footer">
				{hascontent}
					<div class="messageListView__item__footer__buttons">
						{content}
							{event name='footerButtons'}

							{unsafe:$view->renderInteractionContextMenuButton($message)}
						{/content}
					</div>
				{/hascontent}
			</footer>
		</div>
	</article>
{/foreach}
{if $hasItems}
	{include file='conversationMessageListItemsModificationLog' modificationLogEntries=$view->getTrailingModificationLogEntries()}
	{if $view->showNextMessagesNotice()}
		<woltlab-core-notice type="info" class="conversationMessageListView__visibilityNotice">{lang}wcf.conversation.visibility.nextMessages{/lang}</woltlab-core-notice>
	{/if}
{/if}
