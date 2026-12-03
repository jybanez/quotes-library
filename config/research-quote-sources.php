<?php
declare(strict_types=1);

// Frozen seed for the staged citation backfill. Research requests read the database.
return [
    'RESILIENCE-123' => [
        'text_sha256' => 'f11878a124e67bc8d8ba0315a02ee8d8ba74d79d57c4989d712da5485bed00a5',
        'title' => 'Dictionnaire historique et critique, Charron, vol. 5, p. 98',
        'date' => '1820',
        'date_label' => 'French edition',
        'url' => 'https://fr.wikisource.org/wiki/Page:Bayle_-_Dictionnaire_historique_et_critique,_1820,_T05.djvu/108',
        'locator' => 'Charron entry, volume 5, printed page 98 (scan leaf 108)',
        'evidence' => 'The French passage corresponds to the candidate. The exact English translation and its edition remain unresolved. 1820 is the cited French edition year.',
        'pending' => true,
    ],
    'RESILIENCE-171' => [
        'text_sha256' => 'f8e64ea2fc8b03b3dc10a67e7f5723c16c873dab3ef203072774fba84b5d8add',
        'title' => 'The Guide for the Perplexed, Introduction',
        'date' => '1904',
        'date_label' => 'Friedländer’s English second edition',
        'url' => 'https://en.wikisource.org/wiki/The_Guide_for_the_Perplexed_(Friedlander)/Introduction',
        'locator' => 'Introduction, paragraph comparing moments of understanding to flashes of lightning',
        'evidence' => 'The English sentence matches the candidate. The front matter dates the English second edition to 1904 and the scanned reprint to 1910.',
        'pending' => true,
    ],
    'WISDOM-220' => [
        'text_sha256' => '44f9decd22b2d8f18ae1cfa0d2c151c1b85ae5daebe41eab44f8f95cc74cff90',
        'title' => 'Letter to Isham Reavis',
        'date' => '1855-11-05',
        'url' => 'https://papersofabrahamlincoln.org/documents/D200867',
        'locator' => 'Closing advice immediately before the signature',
        'evidence' => 'The letter reads “any other one thing”; the candidate reads “any one thing”. This is a close variant and does not verify the candidate wording.',
        'pending' => true,
    ],
];
