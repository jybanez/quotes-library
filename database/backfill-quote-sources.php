<?php
declare(strict_types=1);

return static function (PDO $db): int {
    $leads = require dirname(__DIR__) . '/config/research-quote-sources.php';
    $findQuote = $db->prepare('SELECT id, SHA2(exact_text, 256) AS text_sha256 FROM quotes WHERE candidate_id = ? FOR SHARE');
    $putSource = $db->prepare('INSERT INTO sources (title, canonical_url, source_date, date_label) VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)');
    $putLink = $db->prepare("INSERT INTO quote_sources (quote_id, source_id, matched_text_sha256, locator, evidence, status)
        VALUES (?, ?, UNHEX(?), ?, ?, 'pending')
        ON DUPLICATE KEY UPDATE source_id = quote_sources.source_id");

    $db->beginTransaction();
    try {
        $matched = 0;
        foreach ($leads as $candidate => $lead) {
            if (!$lead['pending'] || !validQuoteSourceDate($lead['date']) || webSourceLink($lead['url']) === null) {
                throw new RuntimeException("Invalid staged citation for $candidate.");
            }
            $findQuote->execute([$candidate]);
            $quote = $findQuote->fetch(PDO::FETCH_ASSOC);
            $findQuote->closeCursor();
            if (!$quote) {
                continue;
            }
            if (!hash_equals($lead['text_sha256'], $quote['text_sha256'])) {
                fwrite(STDERR, "Skipped staged citation for $candidate because its wording changed.\n");
                continue;
            }

            $putSource->execute([$lead['title'], $lead['url'], $lead['date'], $lead['date_label'] ?? null]);
            $putLink->execute([$quote['id'], $db->lastInsertId(), $lead['text_sha256'], $lead['locator'], $lead['evidence']]);
            ++$matched;
        }
        $db->commit();
        return $matched;
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
};
