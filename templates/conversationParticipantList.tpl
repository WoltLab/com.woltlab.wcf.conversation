<section class="section conversationParticipantList">
	<header class="conversationParticipantList__header">
		<h2 class="conversationParticipantList__title">{lang}wcf.conversation.participants{/lang}</h2>
		<span class="badge">{#$participants|count}</span>
	</header>

	<ul class="conversationParticipantList__items">
		{foreach from=$participants item=participant}
			{assign var='participantHasLeft' value=false}
			{if !$participant->userID || $participant->hideConversation == 2 || $participant->leftAt > 0}
				{assign var='participantHasLeft' value=true}
			{/if}
			<li class="conversationParticipantList__item{if $participantHasLeft} conversationParticipantList__item--left{/if}">
				<div class="conversationParticipantList__avatar">
					{user object=$participant type='avatar32' ariaHidden='true' tabindex='-1'}
				</div>

				<div class="conversationParticipantList__name">
					{user object=$participant}
					{if $participant->isInvisible}<small>({lang}wcf.conversation.invisible{/lang})</small>{/if}
					{if $participant->userID && ($conversation->userID == $__wcf->getUser()->userID) && ($participant->userID != $__wcf->getUser()->userID) && !$participantHasLeft}
						<button
							type="button"
							class="jsTooltip jsOnly conversationRemoveParticipant conversationParticipantList__remove"
							title="{lang}wcf.conversation.participants.removeParticipant{/lang}"
							data-confirm-message="{lang __encode=true}wcf.conversation.participants.removeParticipant.confirmMessage{/lang}"
							data-participant-id="{$participant->getObjectID()}"
							data-conversation-id="{$conversation->getObjectID()}"
						>
							{icon name='xmark'}
						</button>
					{/if}
				</div>

				{if $participant->userID}
					{if $participantHasLeft}
						<div class="conversationParticipantList__state">
							{icon name='arrow-right-from-bracket'}
							<span>{lang leftAt=$participant->leftAt}wcf.conversation.participants.leftAt{/lang}</span>
						</div>
					{elseif $participant->lastVisitTime && $participant->lastVisitTime >= $conversation->lastPostTime}
						<div class="conversationParticipantList__state conversationParticipantList__state--read">
							{icon name='check-double'}
							<span>{lang lastVisitTime=$participant->lastVisitTime}wcf.conversation.participants.read{/lang}</span>
						</div>
					{elseif $participant->lastVisitTime}
						<div class="conversationParticipantList__state">
							{icon name='check'}
							<span>{lang lastVisitTime=$participant->lastVisitTime}wcf.conversation.participants.lastRead{/lang}</span>
						</div>
					{else}
						<div class="conversationParticipantList__state">
							<span>{lang}wcf.conversation.participants.unread{/lang}</span>
						</div>
					{/if}
				{/if}
			</li>
		{/foreach}
	</ul>
</section>
