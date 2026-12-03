<?php
declare(strict_types=1);

function manualInline(string $text): string
{
    $parts = preg_split('/\x60([^\x60]+)\x60/', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
    foreach ($parts as $index => &$part) {
        $part = $index % 2 === 0 ? webE($part) : '<code>' . webE($part) . '</code>';
    }
    return implode('', $parts);
}

function customerManual(): string
{
    $source = file_get_contents(dirname(__DIR__) . '/docs/CUSTOMER_API.md');
    if ($source === false || !preg_match('/<!-- customer-manual:start -->(.*?)<!-- customer-manual:end -->/s', $source, $section)) {
        throw new RuntimeException('Customer API manual content is unavailable.');
    }
    $content = str_replace("\r\n", "\n", trim($section[1]));
    // The customer section uses headings, paragraphs, fenced code and simple tables.
    $parts = preg_split('/^\x60{3}[a-z]*\h*\n(.*?)\n\x60{3}\h*(?:\n|$)/ms', $content, -1, PREG_SPLIT_DELIM_CAPTURE);
    $html = [];
    foreach ($parts as $index => $part) {
        if ($index % 2 !== 0) {
            $html[] = '<pre tabindex="0"><code>' . webE($part) . '</code></pre>';
            continue;
        }
        foreach (preg_split('/\n[ \t]*\n+/', trim($part), -1, PREG_SPLIT_NO_EMPTY) as $block) {
            if (preg_match('/\A## ([^\n]+)\z/', $block, $heading)) {
                $id = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $heading[1]));
                $html[] = '<h2 id="' . webE($id) . '">' . webE($heading[1]) . '</h2>';
            } elseif (str_starts_with($block, '|') && preg_match('/\n\|(?:\h*-{3,}\h*\|)+\h*\n/', $block)) {
                $html[] = customerManualTable($block);
            } else {
                $html[] = '<p>' . manualInline($block) . '</p>';
            }
        }
    }
    return implode("\n", $html);
}

function customerManualTable(string $block): string
{
    $rows = explode("\n", $block);
    $html = '<div class="manual-table" tabindex="0"><table><thead>';
    foreach ($rows as $index => $row) {
        if ($index === 1) {
            $html .= '</thead><tbody>';
            continue;
        }
        $html .= '<tr>';
        foreach (explode('|', trim(trim($row), '|')) as $value) {
            $cell = manualInline(trim($value));
            $html .= $index === 0 ? '<th scope="col">' . $cell . '</th>' : '<td>' . $cell . '</td>';
        }
        $html .= '</tr>';
    }
    return $html . '</tbody></table></div>';
}
