<?php
declare(strict_types=1);

require_once __DIR__ . '/public-sources.php';

function webSourcesMenu(): array
{
    $items = [['id' => 'all-sources', 'label' => 'All Sources', 'path' => webSourcesPath()]];
    foreach (webSourceCategories() as $category) {
        $items[] = ['id' => $category['slug'], 'label' => $category['label'],
            'path' => $category['path']];
    }
    return $items;
}
