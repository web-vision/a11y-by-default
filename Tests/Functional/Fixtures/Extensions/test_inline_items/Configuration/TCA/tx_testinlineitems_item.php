<?php

return [
    'ctrl' => [
        'title' => 'Test inline item',
        'label' => 'header',
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'delete' => 'deleted',
        'sortby' => 'sorting',
        'hideTable' => true,
        'versioningWS' => true,
        'languageField' => 'sys_language_uid',
        'transOrigPointerField' => 'l10n_parent',
        'enablecolumns' => [
            'disabled' => 'hidden',
        ],
    ],
    'columns' => [
        'sys_language_uid' => [
            'config' => ['type' => 'language'],
        ],
        'l10n_parent' => [
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [['label' => '', 'value' => 0]],
                'foreign_table' => 'tx_testinlineitems_item',
                'default' => 0,
            ],
        ],
        'hidden' => [
            'config' => ['type' => 'check'],
        ],
        'tt_content' => [
            'config' => ['type' => 'passthrough'],
        ],
        'header' => [
            'config' => ['type' => 'input'],
        ],
        'image' => [
            'config' => ['type' => 'file', 'allowed' => 'common-image-types'],
        ],
    ],
    'types' => [
        '0' => ['showitem' => 'header, image'],
    ],
];
