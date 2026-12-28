<?php

declare(strict_types=1);

namespace StraschekIo\FormStatusCodes;

/**
 * What the page shows in place of the empty form after the redirect: the confirmation once,
 * the next step of a form until it was sent.
 */
final readonly class KeptAnswer
{
    public function __construct(
        public string $html,
        public bool $isConfirmation,
    ) {}
}
