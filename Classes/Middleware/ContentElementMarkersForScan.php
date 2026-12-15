<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Middleware;

use FGTCLB\A11yByDefault\Frontend\ContentElementMarkers;
use FGTCLB\A11yByDefault\Frontend\ScanSignature;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;

/**
 * Switches the content element markers on for the frontend request of a page scan: a logged in backend user with
 * the signature of the scan address for that user and page. Such a request bypasses the page cache, and its response
 * forbids any other cache to keep it, whatever headers the site sets, so nobody else gets the markers.
 */
final class ContentElementMarkersForScan implements MiddlewareInterface
{
    public function __construct(
        private readonly Context $context,
        private readonly ScanSignature $scanSignature,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $signature = $request->getQueryParams()[ScanSignature::PARAMETER] ?? null;
        $routing = $request->getAttribute('routing');
        if (!is_string($signature)
            || !$routing instanceof PageArguments
            || $this->context->getPropertyFromAspect('backend.user', 'isLoggedIn', false) !== true
            || !$this->scanSignature->isValid(
                $signature,
                (int)$this->context->getPropertyFromAspect('backend.user', 'id', 0),
                $routing->getPageId(),
            )
        ) {
            return $handler->handle($request);
        }

        $cacheInstruction = $request->getAttribute('frontend.cache.instruction');
        if (!$cacheInstruction instanceof CacheInstruction) {
            $cacheInstruction = new CacheInstruction();
        }
        $cacheInstruction->disableCache('EXT:a11y_by_default: The page scan renders content element markers.');

        $response = $handler->handle(
            $request
                ->withAttribute('frontend.cache.instruction', $cacheInstruction)
                ->withAttribute(ContentElementMarkers::REQUEST_ATTRIBUTE, true),
        );

        return $response->withHeader('Cache-Control', 'private, no-store');
    }
}
