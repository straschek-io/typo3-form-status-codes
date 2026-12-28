<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'Form Status Codes',
    'description' => 'EXT:form answers a post with 303 or 422 instead of a page with 200',
    'category' => 'fe',
    'author' => 'Michael Straschek',
    'author_email' => 'hallo@straschek.io',
    'version' => '1.0.0',
    'state' => 'stable',
    'constraints' => [
        'depends' => [
            'typo3' => '13.4.0-13.4.99',
            'form' => '13.4.0-13.4.99',
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
    'autoload' => [
        'psr-4' => [
            'StraschekIo\\FormStatusCodes\\' => 'Classes',
        ],
    ],
];
