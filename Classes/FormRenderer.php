<?php

declare(strict_types=1);

namespace StraschekIo\FormStatusCodes;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Form\Domain\Renderer\FluidFormRenderer;
use TYPO3\CMS\Form\Domain\Renderer\RendererInterface;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;

/**
 * Renders the form as EXT:form does and notes why it is shown. EXT:form calls the renderer only
 * while there is a form to show, never for a sent one.
 */
#[Autoconfigure(public: true, shared: false)]
final class FormRenderer implements RendererInterface
{
    private FormRuntime $formRuntime;

    public function __construct(private readonly FluidFormRenderer $renderer) {}

    public function setFormRuntime(FormRuntime $formRuntime): void
    {
        $this->formRuntime = $formRuntime;
        $this->renderer->setFormRuntime($formRuntime);
    }

    public function getFormRuntime(): FormRuntime
    {
        return $this->formRuntime;
    }

    public function render(): string
    {
        $request = $this->formRuntime->getRequest();
        $formIdentifier = $this->formRuntime->getIdentifier();
        $answer = $request->getAttribute(FormAnswer::class);
        if (!$answer instanceof FormAnswer) {
            return $this->renderer->render();
        }

        $kept = $answer->showKept($formIdentifier);
        if ($kept !== null) {
            return $kept->html;
        }

        $html = $this->renderer->render();
        if ($answer->submittedForm === $formIdentifier) {
            $hasErrors = $request->getAttribute('extbase')->getOriginalRequestMappingResults()->hasErrors();
            if ($hasErrors || !$answer->hasState) {
                $answer->markShownAgain();
            } else {
                $answer->keepForNextPage(new KeptAnswer($html, false));
            }
        }

        return $html;
    }
}
