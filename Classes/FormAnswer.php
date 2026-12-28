<?php

declare(strict_types=1);

namespace StraschekIo\FormStatusCodes;

/**
 * What became of the forms during one request. Travels as request attribute: renderer and
 * finisher note what happened, the middleware answers accordingly.
 */
final class FormAnswer
{
    /** Stands before the confirmation; missing in the page when a later finisher failed */
    public const SENT_MARKER = '<!--form-status-codes:sent-->';

    private bool $isShownAgain = false;
    private ?KeptAnswer $nextAnswer = null;

    /** @var list<string> */
    private array $shownConfirmations = [];

    /**
     * @param string $submittedForm identifier of the form this request sends, empty for none
     * @param bool $hasState false when the hidden state of the form is missing in the post
     * @param array<string, KeptAnswer> $keptAnswers by form identifier
     */
    public function __construct(
        public readonly string $submittedForm = '',
        public readonly bool $hasState = false,
        private readonly array $keptAnswers = [],
    ) {}

    public function markShownAgain(): void
    {
        $this->isShownAgain = true;
    }

    public function isShownAgain(): bool
    {
        return $this->isShownAgain;
    }

    public function keepForNextPage(KeptAnswer $answer): void
    {
        $this->nextAnswer = $answer;
    }

    public function getNextAnswer(): ?KeptAnswer
    {
        return $this->nextAnswer;
    }

    /** The answer kept by the request before; a confirmation counts as shown from here on */
    public function showKept(string $formIdentifier): ?KeptAnswer
    {
        $answer = $this->keptAnswers[$formIdentifier] ?? null;
        if ($answer?->isConfirmation) {
            $this->shownConfirmations[] = $formIdentifier;
        }

        return $answer;
    }

    /** @return list<string> */
    public function getShownConfirmations(): array
    {
        return $this->shownConfirmations;
    }
}
