<?php
declare(strict_types=1);

function adminProductAssignmentIds(array $selection): array
{
    if (!array_is_list($selection) || count($selection) > 65535) {
        throw new InputError('Choose each product once.');
    }
    foreach ($selection as $productId) {
        if (!is_string($productId) || !commerceProductId($productId)) {
            throw new InputError('Choose valid products from the catalog.');
        }
    }
    if (count(array_unique($selection, SORT_STRING)) !== count($selection)) {
        throw new InputError('Choose each product once.');
    }
    return $selection;
}

function adminFeatureLibraryKey(string $key): bool
{
    return preg_match('/\A[a-z][a-z0-9_-]{1,47}\z/D', $key) === 1;
}