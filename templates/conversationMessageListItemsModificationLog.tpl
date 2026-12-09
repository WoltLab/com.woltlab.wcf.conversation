{foreach from=$modificationLogEntries item='modificationLogEntry'}
	<div class="messageListView__modificationLog" data-log-id="{$modificationLogEntry->logID}">
		<div class="messageListView__modificationLog__icon">
			{unsafe:$modificationLogEntry->getIcon()->toHtml()}
		</div>

		<div class="messageListView__modificationLog__content">
			<span class="conversationMessageListView__modificationLog__author">{user object=$modificationLogEntry->getUserProfile()}</span>
			<div class="messageListView__modificationLog__text">{unsafe:$modificationLogEntry}</div>
			<span class="messageListView__modificationLog__time">{time time=$modificationLogEntry->time}</span>
		</div>
	</div>
{/foreach}
