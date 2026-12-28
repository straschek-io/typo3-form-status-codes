<?php

declare(strict_types=1);

namespace StraschekIo\FormStatusCodes;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;

/**
 * A sent form never ends in a page with 200:
 * sent or one step further → 303 to the page of the form, which shows what was kept for it,
 * input wrong or missing → the form, 422,
 * a finisher after the confirmation failed → the page with the message of the core, 500.
 */
final readonly class StatusCodeMiddleware implements MiddlewareInterface
{
    private const FORM_PLUGIN = 'tx_form_formframework';

    public function __construct(private KeptAnswerStorage $storage) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $user = $request->getAttribute('frontend.user');
        $routing = $request->getAttribute('routing');
        if (!$user instanceof FrontendUserAuthentication || !$routing instanceof PageArguments) {
            return $handler->handle($request);
        }
        $page = $routing->getPageId() . '-' . $request->getAttribute('language')->getLanguageId();

        return match ($request->getMethod()) {
            'GET' => $this->showKept($request, $handler, $user, $page),
            'POST' => $this->answerPost($request, $handler, $user, $page, $routing),
            default => $handler->handle($request),
        };
    }

    private function showKept(ServerRequestInterface $request, RequestHandlerInterface $handler, FrontendUserAuthentication $user, string $page): ResponseInterface
    {
        $keptAnswers = $this->storage->findByPage($user, $page);
        if ($keptAnswers === []) {
            return $handler->handle($request);
        }

        // Neither may the page come from the cache, nor what was kept go into it
        $cacheInstruction = $request->getAttribute('frontend.cache.instruction', new CacheInstruction());
        $cacheInstruction->disableCache('EXT:form_status_codes: the page shows the answer to a sent form');
        $answer = new FormAnswer(keptAnswers: $keptAnswers);
        $response = $handler->handle($request
            ->withAttribute('frontend.cache.instruction', $cacheInstruction)
            ->withAttribute(FormAnswer::class, $answer));
        foreach ($answer->getShownConfirmations() as $formIdentifier) {
            $this->storage->remove($user, $page, $formIdentifier);
        }

        return $response;
    }

    private function answerPost(ServerRequestInterface $request, RequestHandlerInterface $handler, FrontendUserAuthentication $user, string $page, PageArguments $routing): ResponseInterface
    {
        [$formIdentifier, $hasState] = $this->getSubmittedForm($request);
        if ($formIdentifier === '') {
            return $handler->handle($request);
        }

        $answer = new FormAnswer($formIdentifier, $hasState);
        $response = $handler->handle($request->withAttribute(FormAnswer::class, $answer));
        if ($response->getStatusCode() !== 200) {
            return $response;
        }
        if ($answer->isShownAgain()) {
            return $response->withStatus(422);
        }

        $next = $answer->getNextAnswer();
        if ($next === null) {
            return $response;
        }
        if ($next->isConfirmation && !str_contains((string)$response->getBody(), FormAnswer::SENT_MARKER)) {
            return $response->withStatus(500);
        }
        $this->storage->keep($user, $page, $formIdentifier, $next);

        return new RedirectResponse($this->getPageUri($request, $routing, $formIdentifier), 303);
    }

    /**
     * EXT:form posts its values as <plugin>[<form identifier>][…], with the pressed button as
     * __currentPage and the state as __state.
     *
     * @return array{string, bool} form identifier, empty for a post of something else, and whether the state came along
     */
    private function getSubmittedForm(ServerRequestInterface $request): array
    {
        foreach ((array)$request->getParsedBody() as $pluginArguments) {
            foreach (is_array($pluginArguments) ? $pluginArguments : [] as $identifier => $values) {
                if (is_array($values) && (isset($values['__state']) || isset($values['__currentPage']))) {
                    return [(string)$identifier, isset($values['__state'])];
                }
            }
        }

        return ['', false];
    }

    /** The page the form stands on, with the arguments of other plugins (e.g. the record of a detail page) */
    private function getPageUri(ServerRequestInterface $request, PageArguments $routing, string $formIdentifier): string
    {
        $arguments = array_diff_key($routing->getArguments(), [self::FORM_PLUGIN => true, 'cHash' => true]);

        return (string)$request->getAttribute('site')->getRouter()->generateUri(
            $routing->getPageId(),
            [...$arguments, '_language' => $request->getAttribute('language')],
            $formIdentifier
        );
    }
}
