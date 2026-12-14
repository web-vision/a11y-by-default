<?php

$GLOBALS['TCA']['tt_content']['columns']['tx_testinlineitems_items'] = [
    'config' => [
        'type' => 'inline',
        'foreign_table' => 'tx_testinlineitems_item',
        'foreign_field' => 'tt_content',
        'foreign_sortby' => 'sorting',
    ],
];

// Nested content elements (container-like): they live on the same page and are
// found by the pid query already, so the collector must not follow this relation.
$GLOBALS['TCA']['tt_content']['columns']['tx_testinlineitems_nested'] = [
    'config' => [
        'type' => 'inline',
        'foreign_table' => 'tt_content',
        'foreign_field' => 'tx_testinlineitems_parent',
    ],
];
$GLOBALS['TCA']['tt_content']['columns']['tx_testinlineitems_parent'] = [
    'config' => ['type' => 'passthrough'],
];
