<?php
declare(strict_types=1);

function webSourceCreditSegments(array $source): array
{
    $segments = [];
    foreach (explode(' · ', $source['credit'] ?? '') as $segment) {
        if (trim($segment) !== '') {
            $segments[trim($segment)] = [];
        }
    }
    $extraLinks = [];
    foreach ($source['citation']['credit_links'] ?? [] as $label => $url) {
        if (!is_string($label) || $label === '' || !is_string($url) || webSourceLink($url) === null) {
            continue;
        }
        $matched = false;
        foreach ($segments as $segment => &$links) {
            if (str_contains((string) $segment, $label)) {
                $links[$label] = $url;
                $matched = true;
            }
        }
        unset($links);
        if (!$matched) {
            $extraLinks[] = [$label, $url];
        }
    }
    return [$segments, $extraLinks];
}

function webSourceLicenceFamily(string $url): ?string
{
    return preg_match('#\A(https://creativecommons\.org/(?:licenses|publicdomain)/[a-z-]+/[0-9.]+/)'
        . '(?:(?:deed|legalcode)(?:\.[a-zA-Z-]+)?/?)?\z#D', $url, $match) ? $match[1] : null;
}

function webSharedSourceCreditLinks(array $linkSets): ?array
{
    $links = $linkSets[0];
    $alternates = [];
    foreach ($linkSets as $set) {
        if (array_diff_key($links, $set) || array_diff_key($set, $links)) {
            return null;
        }
        foreach ($set as $label => $url) {
            if ($links[$label] === $url) {
                continue;
            }
            $family = webSourceLicenceFamily($links[$label]);
            if ($family === null || $family !== webSourceLicenceFamily($url)) {
                return null;
            }
            $alternates[$label][$url] = true;
        }
    }
    $extra = [];
    foreach ($alternates as $label => $urls) {
        // Keep the general licence link primary when the records also cite the legal text.
        $urls[$links[$label]] = true;
        $family = webSourceLicenceFamily($links[$label]);
        if (isset($urls[$family])) {
            $links[$label] = $family;
        }
        unset($urls[$links[$label]]);
        foreach (array_keys($urls) as $url) {
            $suffix = substr($url, strlen($family));
            $extra[] = [str_starts_with($suffix, 'legalcode') ? 'Legal code' : 'Licence deed', $url];
        }
    }
    return [$links, $extra];
}

function webSourceCreditFields(array $segments, array $extraLinks): array
{
    $links = [];
    foreach ($segments as $segmentLinks) {
        $links += $segmentLinks;
    }
    return ['credit' => implode(' · ', array_keys($segments)), 'credit_links' => $links,
        'extra_credit_links' => $extraLinks];
}

function webSourceAttributionAlreadyShared(array $attributions, array $workCredits): bool
{
    $names = array_values(array_unique(array_map('trim', $attributions)));
    if (count($names) !== 1 || $names[0] === '') {
        return false;
    }
    [$segments] = webSourceCreditSegments($workCredits);
    return array_key_exists($names[0], $segments);
}

function webSplitSourceCredits(array $sources): array
{
    if (!$sources) {
        return [[], []];
    }
    $excerpts = array_map(static fn (?array $source): array => $source ?? [], $sources);
    $shared = [];
    // Treat the source title and URL, and the date and its meaning, as inseparable pairs.
    foreach ([['title', 'url'], ['date', 'date_label'], ['published_date'], ['edition']] as $fields) {
        $read = static fn (array $source): array => array_map(static fn (string $key) => $source[$key] ?? null, $fields);
        $candidate = $read($excerpts[0]);
        foreach ($excerpts as $source) {
            if ($read($source) !== $candidate) {
                continue 2;
            }
        }
        foreach ($fields as $index => $key) {
            if ($candidate[$index] !== null && $candidate[$index] !== '') {
                $shared[$key] = $candidate[$index];
            }
            foreach ($excerpts as &$source) {
                unset($source[$key]);
            }
            unset($source);
        }
    }

    $parsed = array_map('webSourceCreditSegments', $excerpts);
    $sharedSegments = [];
    $sharedExtraLinks = [];
    foreach (array_keys($parsed[0][0]) as $segment) {
        $linkSets = [];
        foreach ($parsed as [$segments]) {
            if (!array_key_exists($segment, $segments)) {
                continue 2;
            }
            $linkSets[] = $segments[$segment];
        }
        $match = webSharedSourceCreditLinks($linkSets);
        if ($match !== null) {
            [$sharedSegments[$segment], $extra] = $match;
            array_push($sharedExtraLinks, ...$extra);
        }
    }
    $credit = webSourceCreditFields($sharedSegments, $sharedExtraLinks);
    if ($credit['credit'] !== '') {
        $shared['credit'] = $credit['credit'];
        $shared['citation']['credit_links'] = $credit['credit_links'];
        $shared['extra_credit_links'] = $credit['extra_credit_links'];
    }
    $publicationDate = $shared['published_date'] ?? (($shared['date_label'] ?? null) === 'published' ? ($shared['date'] ?? '') : '');
    foreach ($excerpts as $index => &$source) {
        [$segments, $extra] = $parsed[$index];
        $credit = webSourceCreditFields(array_diff_key($segments, $sharedSegments), $extra);
        $source['credit'] = $credit['credit'];
        $source['citation']['credit_links'] = $credit['credit_links'];
        $source['extra_credit_links'] = $credit['extra_credit_links'];
        if (validQuoteSourceDate($publicationDate) && isset($source['citation']['context'])) {
            $date = preg_quote($publicationDate, '~');
            $source['citation']['context'] = trim(preg_replace(
                '~(^|(?<=\.\s))Publication date ' . $date . '\.(?:\s+|$)~',
                '',
                $source['citation']['context']
            ));
        }
        if (!empty($source['url']) && empty($source['title'])) {
            $source['title'] = 'Source for this excerpt';
        }
    }
    unset($source);
    return [$shared, $excerpts];
}
