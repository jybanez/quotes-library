<?php
declare(strict_types=1);

const CATALOG_CATEGORIES = ['hope', 'kindness', 'growth', 'gratitude', 'creativity', 'peace', 'resilience', 'wisdom'];
const MAX_CATALOG_BYTES = 524288;

function parseCatalog(string $filename, string $raw): array
{
    if (!preg_match('/\AQuotes_([a-z]+)_366_Candidates\.md\z/', $filename, $file)
        || !in_array($file[1], CATALOG_CATEGORIES, true)) {
        throw new InputError('Choose one of the eight annual candidate catalog Markdown files.');
    }
    if (strlen($raw) > MAX_CATALOG_BYTES || !mb_check_encoding($raw, 'UTF-8') || str_contains($raw, "\0")) {
        throw new InputError('The catalog must be a UTF-8 Markdown file under 512 KiB.');
    }
    $category = $file[1];
    $lines = preg_split('/\r\n|\n|\r/', $raw);
    $start = array_search('## Proposed candidates', $lines, true);
    $end = array_search('## Attribution, rights and quality gate', $lines, true);
    if ($start === false || $end === false || $end <= $start + 1
        || !preg_match('/^\*\*Category ID:\*\* \x60' . $category . '\x60[ \t]*$/m', implode("\n", array_slice($lines, 0, $start)))) {
        throw new InputError('Catalog category or candidate section does not match the annual research format.');
    }

    $blocks = [];
    for ($offset = $start + 1; $offset < $end; $offset++) {
        $line = $lines[$offset];
        if (str_starts_with($line, '###') || ($blocks === [] && trim($line) !== '')) {
            $blocks[] = ['line' => $offset + 1, 'heading' => $line, 'body' => []];
        } elseif ($blocks !== []) {
            $blocks[array_key_last($blocks)]['body'][] = $line;
        }
    }
    if (!$blocks || count($blocks) > 366) {
        throw new InputError('The candidate section must contain between 1 and 366 rows.');
    }

    $rows = array_map(fn(array $block): array => parseCatalogRow($block, $category), $blocks);
    $occurrences = array_count_values(array_column($rows, 'candidate_id'));
    foreach ($rows as &$row) {
        if (($occurrences[$row['candidate_id']] ?? 0) > 1 && $row['candidate_id'] !== '') {
            $row['error'] = 'Candidate ID occurs more than once in this file.';
        }
    }
    unset($row);
    return ['category' => $category, 'filename' => $filename, 'sha256' => hash('sha256', $raw), 'rows' => $rows];
}

function parseCatalogRow(array $block, string $category): array
{
    $row = ['line' => $block['line'], 'candidate_id' => ''];
    $prefix = strtoupper($category);
    if (!preg_match('/\A### (' . $prefix . '-[0-9]{3}) — (.+)\z/u', $block['heading'], $heading)
        || (int) substr($heading[1], -3) < 1 || (int) substr($heading[1], -3) > 366) {
        return $row + ['error' => 'Expected a candidate ID in the catalog category and an author label.'];
    }
    $row['candidate_id'] = $heading[1];
    $author = $heading[2];
    $body = array_values(array_filter($block['body'], fn(string $line): bool => trim($line) !== ''));
    if (count($body) !== 5 || !str_starts_with($body[0], '> ') || trim(substr($body[0], 2)) === ''
        || !preg_match('/\A- Research source: \[([^\]]+)\]\((https:\/\/[^)]+)\), record \x60([^\x60]+)\x60\z/u', $body[1], $source)
        || !str_starts_with($body[2], '- Source taxonomy: ')
        || !str_starts_with($body[3], '- Original author/work/edition: ')
        || !str_starts_with($body[4], '- Editorial/category review: ')) {
        return $row + ['error' => 'Expected quote text, research dataset and record ID, and the catalog review metadata.'];
    }
    $text = substr($body[0], 2);
    if (mb_strlen($author) > 255 || mb_strlen($text) > 10000 || mb_strlen($source[1]) > 80
        || strlen($source[2]) > 2048 || !filter_var($source[2], FILTER_VALIDATE_URL) || mb_strlen($source[3]) > 128) {
        return $row + ['error' => 'Wording, author label, or research reference exceeds its allowed format.'];
    }
    return $row + [
        'exact_text' => $text, 'research_author_label' => $author, 'source_dataset' => $source[1],
        'dataset_url' => $source[2], 'source_record_id' => $source[3],
    ];
}

function importReport(array $catalog, bool $commit): array
{
    $existing = query('SELECT candidate_id, exact_text, research_author_label, source_dataset, source_record_id, dataset_url
        FROM quotes WHERE candidate_id LIKE ?', [strtoupper($catalog['category']) . '-%'])->fetchAll();
    $byId = array_column($existing, null, 'candidate_id');
    $totals = ['imported' => 0, 'skipped' => 0, 'invalid' => 0];
    $report = [];
    $newRows = [];
    foreach ($catalog['rows'] as $row) {
        $previous = $byId[$row['candidate_id']] ?? null;
        $error = $row['error'] ?? null;
        if (!$error && $previous && array_diff_assoc($previous, $row)) {
            $error = 'This candidate ID already exists with different wording or research provenance.';
        }
        $status = $error ? 'invalid' : ($previous ? 'skipped' : 'imported');
        $totals[$status]++;
        $report[] = [
            'line' => $row['line'], 'candidate_id' => $row['candidate_id'],
            'source_record_id' => $row['source_record_id'] ?? null, 'author' => $row['research_author_label'] ?? null,
            'quote_preview' => isset($row['exact_text']) ? mb_strimwidth($row['exact_text'], 0, 160, '…') : null, 'status' => $status, 'error' => $error,
        ];
        if ($status === 'imported') {
            $newRows[] = $row;
        }
    }
    $batchId = null;
    if ($commit) {
        query('INSERT INTO import_batches (actor_id, category_id, filename, file_sha256, imported, skipped, invalid, row_report)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [
            userId(), $catalog['category'], $catalog['filename'], $catalog['sha256'],
            $totals['imported'], $totals['skipped'], $totals['invalid'], jsonValue($report),
        ]);
        $batchId = (int) db()->lastInsertId();
        foreach ($newRows as $row) {
            query('INSERT INTO quotes (exact_text, candidate_id, research_author_label, source_dataset,
                source_record_id, dataset_url, import_batch_id, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [
                $row['exact_text'], $row['candidate_id'], $row['research_author_label'], $row['source_dataset'],
                $row['source_record_id'], $row['dataset_url'], $batchId, userId(),
            ]);
            query('INSERT INTO quote_categories (quote_id, category_id) VALUES (?, ?)', [db()->lastInsertId(), $catalog['category']]);
        }
    }
    return ['batch_id' => $batchId, 'filename' => $catalog['filename'], 'category' => $catalog['category'],
        'totals' => $totals, 'rows' => $report];
}

function commitCatalog(array $catalog): array
{
    // Serialize commits for the category before checking candidate IDs.
    $lock = 'wizaya_quotes_import_' . $catalog['category'];
    if ((int) query('SELECT GET_LOCK(?, 10)', [$lock])->fetchColumn() !== 1) {
        throw new InputError('An import is already running. Try confirming again shortly.', 409);
    }
    try {
        return transaction(fn(): array => importReport($catalog, true));
    } finally {
        query('SELECT RELEASE_LOCK(?)', [$lock]);
    }
}
