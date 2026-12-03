<?php
declare(strict_types=1);

function notifyCustomerActivity(int $quoteId, int $actorId, ?int $replyId = null, ?string $likedReflection = null): void
{
    if ($likedReflection !== null) {
        $kind = 'reflection_like';
        $recipients = 'SELECT user_id FROM quote_reflections WHERE quote_id = ? AND public_id = UNHEX(?)';
        $audience = [$quoteId, $likedReflection];
    } else {
        $recipients = 'SELECT user_id FROM quote_reactions WHERE quote_id = ? UNION ';
        if ($replyId !== null) {
            $kind = 'reflection_reply';
            $recipients .= 'SELECT parent.user_id FROM reflection_replies reply
                JOIN quote_reflections parent ON parent.public_id = reply.reflection_id WHERE reply.id = ?';
            $audience = [$quoteId, $replyId];
        } else {
            $kind = 'quote_reaction';
            $recipients .= 'SELECT user_id FROM quote_reflections WHERE quote_id = ?';
            $audience = [$quoteId, $quoteId];
        }
    }
    query("INSERT INTO customer_notifications (recipient_id, actor_id, quote_id, reply_id, reflection_id, kind, source_id)
        SELECT recipient.id, ?, ?, ?, UNHEX(?), ?, ? FROM ($recipients) audience
        JOIN users recipient ON recipient.id = audience.user_id AND recipient.active = TRUE AND recipient.role = 'customer'
        WHERE recipient.id <> ? ORDER BY recipient.id
        ON DUPLICATE KEY UPDATE read_at = customer_notifications.read_at",
        [$actorId, $quoteId, $replyId, $likedReflection, $kind, $replyId ?? 0, ...$audience, $actorId]);
}
