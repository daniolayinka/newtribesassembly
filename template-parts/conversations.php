<?php $support = !empty($args['support']); ?>
<div class="nta-inbox" data-conversations data-support="<?php echo $support ? '1' : '0'; ?>" data-user="<?php echo get_current_user_id(); ?>" data-endpoint="<?php echo esc_url(rest_url('nta/v1/feedback')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('wp_rest')); ?>">
    <aside class="nta-inbox-sidebar"><div class="nta-inbox-list-heading"><h2><?php echo $support ? 'Inbox' : 'Your conversations'; ?></h2><button type="button" data-chat-refresh aria-label="Refresh conversations">↻</button></div>
    <?php if ($support) : ?><label class="screen-reader-text" for="chat-filter">Filter conversations</label><select id="chat-filter" data-chat-filter><option value="all">All conversations</option><option value="unread">Unread</option><option value="mine">Assigned to me</option><option value="new">New</option><option value="resolved">Resolved</option></select><?php endif; ?>
    <div data-chat-list></div><button type="button" class="nta-inbox-more" data-chat-more hidden>Load older conversations</button></aside>
    <section class="nta-inbox-conversation" aria-label="Conversation"><div class="nta-chat-empty" data-chat-empty><span aria-hidden="true">✉</span><h3>A place to listen.</h3><p>Select a conversation to read and reply.</p></div>
        <div data-chat-thread hidden><header class="nta-thread-header"><p class="eyebrow" data-chat-reference></p><h2 data-chat-title></h2><p data-chat-person></p><p class="nta-muted" data-chat-event-date></p>
        <?php if ($support) : ?><div class="nta-thread-controls"><label>Assigned to<select data-chat-assignee><option value="0">Unassigned</option></select></label><label>Status<select data-chat-state><option value="new">New</option><option value="awaiting_member">Awaiting member</option><option value="resolved">Resolved</option></select></label><button type="button" data-chat-manage>Save</button></div><?php endif; ?></header>
        <div class="nta-chat-messages" data-chat-messages role="log" aria-live="polite" aria-relevant="additions"></div>
        <form class="nta-chat-reply" data-chat-reply><label class="screen-reader-text" for="conversation-reply">Your reply</label><textarea id="conversation-reply" name="message" rows="3" maxlength="4000" placeholder="Write a reply…" required></textarea><button type="submit">Send reply <span aria-hidden="true">→</span></button></form></div>
        <p class="nta-chat-connection" role="status" data-chat-status>Loading conversations…</p>
    </section>
</div>
