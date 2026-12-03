<?php
declare(strict_types=1);

$section = $collectionPlayback === null ? 'collection' : 'collection-player';
$title = $collection['name'];
$category = null;
$categories ??= [];
$canonicalPath = $collectionPath;
$notice = null;
$fragmentScope = 'public';
$fragment = $collectionPlayback !== null && $requestScope !== null;
$shell = false;
$scene ??= null;

require __DIR__ . '/public-library.php';
