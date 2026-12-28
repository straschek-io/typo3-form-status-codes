<?php

declare(strict_types=1);

namespace StraschekIo\FormStatusCodes\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use StraschekIo\FormStatusCodes\FormAnswer;
use StraschekIo\FormStatusCodes\KeptAnswer;
use StraschekIo\FormStatusCodes\KeptAnswerStorage;
use StraschekIo\FormStatusCodes\StatusCodeMiddleware;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;

final class StatusCodeMiddlewareTest extends TestCase
{
    private const FORM_POST = ['tx_form_formframework' => ['contact-1' => ['__state' => 'x', '__currentPage' => '1']]];

    /** @var array<string, mixed> query arguments the redirect was built with */
    private array $redirectArguments = [];
    private CacheInstruction $cacheInstruction;

    #[Test]
    public function formShownAgainAnswers422(): void
    {
        $visitor = $this->createVisitor();
        $response = $this->send($visitor, self::FORM_POST, static function (FormAnswer $answer): ResponseInterface {
            $answer->markShownAgain();
            return new HtmlResponse('form with messages');
        });

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('form with messages', (string)$response->getBody());
        self::assertSame('empty form', $this->open($visitor));
    }

    #[Test]
    public function sentFormRedirectsToItsPage(): void
    {
        $response = $this->send($this->createVisitor(), self::FORM_POST, $this->confirm(...));

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('https://example.org/page-5#contact-1', $response->getHeaderLine('Location'));
    }

    #[Test]
    public function redirectKeepsArgumentsOfOtherPlugins(): void
    {
        $this->send($this->createVisitor(), self::FORM_POST, $this->confirm(...));

        unset($this->redirectArguments['_language']);
        self::assertSame(['tx_news_pi1' => ['news' => '7']], $this->redirectArguments);
    }

    #[Test]
    public function confirmationIsShownOnceAndNotCached(): void
    {
        $visitor = $this->createVisitor();
        $this->send($visitor, self::FORM_POST, $this->confirm(...));

        self::assertSame('thank you', $this->open($visitor));
        self::assertFalse($this->cacheInstruction->isCachingAllowed());
        self::assertSame('empty form', $this->open($visitor));
        self::assertTrue($this->cacheInstruction->isCachingAllowed());
    }

    #[Test]
    public function confirmationIsNotShownToOtherVisitors(): void
    {
        $this->send($this->createVisitor(), self::FORM_POST, $this->confirm(...));

        self::assertSame('empty form', $this->open($this->createVisitor()));
    }

    #[Test]
    public function confirmationStaysUntilTheFormIsRendered(): void
    {
        $visitor = $this->createVisitor();
        $this->send($visitor, self::FORM_POST, $this->confirm(...));
        $this->process($visitor, 'GET', [], static fn(): ResponseInterface => new HtmlResponse('page without the form'));

        self::assertSame('thank you', $this->open($visitor));
    }

    #[Test]
    public function nextStepRedirectsAndStaysOnReload(): void
    {
        $visitor = $this->createVisitor();
        $response = $this->send($visitor, self::FORM_POST, static function (FormAnswer $answer): ResponseInterface {
            $answer->keepForNextPage(new KeptAnswer('step 2', false));
            return new HtmlResponse('step 2');
        });

        self::assertSame(303, $response->getStatusCode());
        self::assertSame(['step 2', 'step 2'], [$this->open($visitor), $this->open($visitor)]);
    }

    #[Test]
    public function finisherFailingAfterTheConfirmationAnswers500(): void
    {
        $visitor = $this->createVisitor();
        $response = $this->send($visitor, self::FORM_POST, static function (FormAnswer $answer): ResponseInterface {
            $answer->keepForNextPage(new KeptAnswer('thank you', true));
            return new HtmlResponse('Oops, an error occurred!');
        });

        self::assertSame(500, $response->getStatusCode());
        self::assertSame('empty form', $this->open($visitor));
    }

    #[Test]
    public function postOfAnotherPluginIsLeftAlone(): void
    {
        $post = ['user' => 'x', 'tx_felogin_login' => ['a' => ['b' => 'c']]];
        $response = $this->send(
            $this->createVisitor(),
            $post,
            static fn(?FormAnswer $answer): ResponseInterface => new HtmlResponse($answer === null ? 'untouched' : 'touched')
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('untouched', (string)$response->getBody());
    }

    #[Test]
    public function otherStatusCodesPassThrough(): void
    {
        $response = $this->send($this->createVisitor(), self::FORM_POST, static fn(): ResponseInterface => new HtmlResponse('', 400));

        self::assertSame(400, $response->getStatusCode());
    }

    private function confirm(FormAnswer $answer): ResponseInterface
    {
        $answer->keepForNextPage(new KeptAnswer('thank you', true));

        return new HtmlResponse('page ' . FormAnswer::SENT_MARKER . 'thank you');
    }

    /** @param array<string, mixed> $post */
    private function send(FrontendUserAuthentication $visitor, array $post, \Closure $page): ResponseInterface
    {
        return $this->process($visitor, 'POST', $post, $page);
    }

    private function open(FrontendUserAuthentication $visitor): string
    {
        $page = static fn(?FormAnswer $answer): ResponseInterface => new HtmlResponse($answer?->showKept('contact-1')->html ?? 'empty form');

        return (string)$this->process($visitor, 'GET', [], $page)->getBody();
    }

    /**
     * @param array<string, mixed> $post
     * @param \Closure $page stands for the rendered page, gets the FormAnswer of the request
     */
    private function process(FrontendUserAuthentication $visitor, string $method, array $post, \Closure $page): ResponseInterface
    {
        $this->cacheInstruction = new CacheInstruction();
        $arguments = ['tx_form_formframework' => ['action' => 'perform'], 'tx_news_pi1' => ['news' => '7']];
        $request = (new ServerRequest('https://example.org/page-5', $method))
            ->withParsedBody($post)
            ->withAttribute('frontend.user', $visitor)
            ->withAttribute('frontend.cache.instruction', $this->cacheInstruction)
            ->withAttribute('routing', new PageArguments(5, '0', $arguments))
            ->withAttribute('language', new SiteLanguage(0, 'en_US', new Uri('/'), []))
            ->withAttribute('site', $this->createSite());

        return (new StatusCodeMiddleware(new KeptAnswerStorage()))->process($request, new class ($page) implements RequestHandlerInterface {
            public function __construct(private readonly \Closure $page) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return ($this->page)($request->getAttribute(FormAnswer::class));
            }
        });
    }

    private function createVisitor(): FrontendUserAuthentication
    {
        return new class extends FrontendUserAuthentication {
            /** @var array<string, mixed> */
            private array $session = [];

            public function __construct() {}

            public function getKey($type, $key)
            {
                return $this->session[$key] ?? null;
            }

            public function setKey($type, $key, $data): void
            {
                $this->session[$key] = $data;
            }
        };
    }

    /** Site and router in one, builds the address of a page */
    private function createSite(): object
    {
        return new class ($this->rememberArguments(...)) {
            public function __construct(private readonly \Closure $rememberArguments) {}

            public function getRouter(): self
            {
                return $this;
            }

            /** @param array<string, mixed> $arguments */
            public function generateUri(int $page, array $arguments, string $fragment): Uri
            {
                ($this->rememberArguments)($arguments);

                return new Uri('https://example.org/page-' . $page . '#' . $fragment);
            }
        };
    }

    /** @param array<string, mixed> $arguments */
    private function rememberArguments(array $arguments): void
    {
        $this->redirectArguments = $arguments;
    }
}
