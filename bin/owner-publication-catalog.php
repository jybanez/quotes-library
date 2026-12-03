<?php
declare(strict_types=1);

function ownerCatalogRows(PDO $db, string $sql, array $values = []): array
{
    $query = $db->prepare($sql);
    $query->execute($values);
    return $query->fetchAll();
}

function ownerCatalogAuthor(PDO $db, array $author): int
{
    $profileId = $author['research_profile_id'];
    $name = $author['proposed_profile_name'];
    if ($profileId === null) {
        $matches = ownerCatalogRows($db, 'SELECT id FROM authors WHERE BINARY name = BINARY ?', [$name]);
    } else {
        $profile = ownerCatalogRows($db, 'SELECT id FROM research_author_profiles
            WHERE id = ? AND registry_id = ? AND BINARY display_name = BINARY ?',
            [$profileId, $author['proposed_registry_id'], $name]);
        if (count($profile) !== 1) {
            throw new RuntimeException("The author registry identity changed for $name.");
        }
        $matches = ownerCatalogRows($db, 'SELECT id FROM authors WHERE research_author_id = ?', [$profileId]);
    }
    if (count($matches) > 1) {
        throw new RuntimeException("Ambiguous canonical author for $name.");
    }
    if ($matches) {
        return (int) $matches[0]['id'];
    }
    $db->prepare('INSERT INTO authors (name,research_author_id) VALUES (?,?)')->execute([$name, $profileId]);
    return (int) $db->lastInsertId();
}

function ownerCatalogCitation(PDO $db, array $citation): array
{
    $url = $citation['canonical_url'];
    $source = ownerCatalogRows($db, 'SELECT id,work_id FROM sources WHERE url_sha256 = UNHEX(SHA2(?,256))
        AND BINARY canonical_url = BINARY ?', [$url, $url])[0] ?? null;
    if ($source && $source['work_id'] !== null) {
        return [(int) $source['work_id'], (int) $source['id']];
    }
    $work = ownerCatalogRows($db, 'SELECT id FROM works WHERE BINARY title = BINARY ? ORDER BY id LIMIT 1',
        [$citation['title']])[0] ?? null;
    if (!$work) {
        $db->prepare('INSERT INTO works (title) VALUES (?)')->execute([$citation['title']]);
    }
    $workId = (int) ($work['id'] ?? $db->lastInsertId());
    if ($source) {
        return [$workId, (int) $source['id']];
    }
    $db->prepare('INSERT INTO sources (title,canonical_url,work_id,source_date,date_label) VALUES (?,?,?,?,?)')
        ->execute([$citation['title'], $url, $workId, $citation['date'], $citation['date_basis']]);
    return [$workId, (int) $db->lastInsertId()];
}
