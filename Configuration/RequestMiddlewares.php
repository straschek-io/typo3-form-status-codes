<?php

declare(strict_types=1);

return [
    'frontend' => [
        // Inside the authentication, which stores the session and sends its cookie, and before
        // the page cache is read; the answer arrives here uncompressed
        'straschek-io/form-status-codes/status' => [
            'target' => \StraschekIo\FormStatusCodes\StatusCodeMiddleware::class,
            'after' => ['typo3/cms-frontend/tsfe', 'typo3/cms-frontend/output-compression'],
            'before' => ['typo3/cms-frontend/prepare-tsfe-rendering'],
        ],
    ],
];
