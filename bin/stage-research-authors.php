<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/app/common.php';

function researchLabel(string $value): string
{
    $normalized = Normalizer::normalize(trim($value), Normalizer::FORM_C);
    return mb_strtolower(preg_replace('/\s+/u', ' ', $normalized), 'UTF-8');
}

try {
    $file = $argv[1] ?? '';
    if (!is_file($file) || filesize($file) > 2000000) {
        throw new RuntimeException('Supply the downloaded research registry JSON (maximum 2 MB).');
    }
    $bytes = file_get_contents($file);
    $data = json_decode(ltrim($bytes, "\xEF\xBB\xBF"), true, flags: JSON_THROW_ON_ERROR);
    $profiles = $data['authors'] ?? [];
    if (count($profiles) !== 426) {
        throw new RuntimeException('Expected 426 registry profiles.');
    }

    $db = connectDatabase(['dsn' => 'mysql:host=127.0.0.1;dbname=wizaya_quotes;charset=utf8mb4',
        'user' => getenv('QUOTES_DB_ADMIN') ?: 'root', 'password' => getenv('QUOTES_DB_ADMIN_PASSWORD') ?: '']);
    if ((int) $db->query("SELECT GET_LOCK('wizaya_quotes:research-author-stage', 10)")->fetchColumn() !== 1) {
        throw new RuntimeException('Research author staging is already running.');
    }
    $db->beginTransaction();
    $candidates = array_column($db->query('SELECT id, candidate_id, research_author_label FROM quotes
        WHERE candidate_id IS NOT NULL')->fetchAll(), null, 'candidate_id');
    if (count($candidates) !== 2928) {
        throw new RuntimeException('Expected 2,928 original annual candidate IDs.');
    }

    $catalogId = '/\A(HOPE|KINDNESS|GROWTH|GRATITUDE|CREATIVITY|PEACE|RESILIENCE|WISDOM)-[0-9]{3}\z/';
    $byProfile = [];
    $links = [];
    $sha = hash('sha256', $bytes);
    foreach ($profiles as $profile) {
        $key = $profile['author_id'] ?? '';
        if (!preg_match('/\AAUTH-([0-9]{4})\z/', $key, $match) || ($profile['publication_eligible'] ?? null) !== false) {
            throw new RuntimeException('Unexpected registry identity or publication state.');
        }
        $id = (int) $match[1];
        if ($id < 1 || isset($byProfile[$id])) {
            throw new RuntimeException('Duplicate registry profile.');
        }
        $name = input($profile, 'display_name', 255, true);
        $aliases = array_map('researchLabel', [...$profile['aliases'], $name]);
        $byProfile[$id] = [$id, $key, $name, jsonValue($profile['aliases']),
            input($profile, 'short_description', 255) ?: null, input($profile, 'bio_draft', 12000) ?: null,
            input($profile, 'biography_status', 40, true), input($profile, 'reference_url', 2048) ?: null,
            jsonValue(array_intersect_key($profile, array_flip(['portrait_type','portrait_source_url','portrait_credit',
                'portrait_search_url','portrait_status','portrait_territories_status']))), $sha];
        foreach ($profile['quote_ids'] as $candidateId) {
            if (!preg_match($catalogId, $candidateId)) {
                continue;
            }
            $quote = $candidates[$candidateId] ?? null;
            if (!$quote || !in_array(researchLabel($quote['research_author_label']), $aliases, true)
                || isset($links[$quote['id']])) {
                throw new RuntimeException("Registry/quote disagreement at $candidateId.");
            }
            $links[$quote['id']] = $id;
        }
    }
    if (count($links) !== 2928 || count(array_unique($links)) !== 421) {
        throw new RuntimeException('Expected 2,928 annual links to 421 distinct profiles.');
    }
    ksort($links, SORT_NUMERIC);
    $existing = $db->query('SELECT id, registry_sha256 FROM research_author_profiles ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
    $existingLinks = $db->query('SELECT quote_id, research_author_id FROM research_quote_authors ORDER BY quote_id')->fetchAll(PDO::FETCH_KEY_PAIR);
    if ($existing || $existingLinks) {
        ksort($byProfile, SORT_NUMERIC);
        if ($existing !== array_fill_keys(array_keys($byProfile), $sha) || $existingLinks !== $links) {
            throw new RuntimeException('Existing staging rows differ. Review them before replacing any data.');
        }
        echo 'Rerun verified unchanged staging. ';
    } else {
        $insert = $db->prepare('INSERT INTO research_author_profiles (id,registry_id,display_name,aliases,short_description,
            biography_draft,biography_status,reference_url,portrait_research,registry_sha256) VALUES (?,?,?,?,?,?,?,?,?,?)');
        foreach ($byProfile as $record) {
            $insert->execute($record);
        }
        $insert = $db->prepare('INSERT INTO research_quote_authors (quote_id,research_author_id) VALUES (?,?)');
        foreach ($links as $quoteId => $author) {
            $insert->execute([$quoteId, $author]);
        }
        echo 'Staged the registry and proposed links. ';
    }
    $db->commit();
    echo "426 profiles, 2,928 links, 421 linked profiles.\n";
} catch (Throwable $error) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
