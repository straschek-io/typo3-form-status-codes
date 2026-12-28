<?php

declare(strict_types=1);

namespace StraschekIo\FormStatusCodes;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;

/**
 * Keeps the confirmation for the page after the redirect. It does not redirect itself: finishers
 * after it, such as the mail, still have to run.
 */
#[Autoconfigure(public: true, shared: false)]
final class ConfirmationFinisher extends \TYPO3\CMS\Form\Domain\Finishers\ConfirmationFinisher
{
    protected function executeInternal(): string
    {
        $confirmation = parent::executeInternal();
        $answer = $this->finisherContext->getRequest()->getAttribute(FormAnswer::class);
        if (!$answer instanceof FormAnswer) {
            return $confirmation;
        }
        $answer->keepForNextPage(new KeptAnswer($confirmation, true));

        return FormAnswer::SENT_MARKER . $confirmation;
    }
}
