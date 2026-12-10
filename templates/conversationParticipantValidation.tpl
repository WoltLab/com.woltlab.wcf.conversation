<script data-relocate="true">
	require(['WoltLabSuite/Core/Conversation/Component/ParticipantValidation'], ({ setup }) => {
		{foreach from=$fields item=field}
			{if $field->isAvailable()}
				setup('{unsafe:$field->getPrefixedId()|encodeJS}');
			{/if}
		{/foreach}
	});
</script>
