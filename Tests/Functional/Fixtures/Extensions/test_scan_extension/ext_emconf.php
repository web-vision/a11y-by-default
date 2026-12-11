<?php

$EM_CONF['test_scan_extension'] = [
    'title' => 'Test scan extension',
    'description' => 'Test fixture that feeds the scan extension points',
    'category' => 'misc',
    'state' => 'stable',
    'version' => '1.0.0',
    'constraints' => [
        'depends' => [
            'typo3' => '13.4.0-14.3.99',
        ],
    ],
];
