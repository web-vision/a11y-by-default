<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Controller;

use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageIssueListBuilder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\JsonResponse;

/**
 * JSON endpoint serving the image findings of a page in the issue shape of the page scan. Backend AJAX routes are
 * open to every authenticated backend user, so the module access and the page access are checked by the report
 * builder, not assumed.
 */
#[AsController]
final class PageIssuesController
{
    public function __construct(
        private readonly PageIssueListBuilder $issueListBuilder,
    ) {}

    public function issuesAction(ServerRequestInterface $request): ResponseInterface
    {
        $queryParams = $request->getQueryParams();
        $pageId = (int)($queryParams['id'] ?? 0);
        if ($pageId <= 0) {
            return new JsonResponse(['error' => 'missing-page-id'], 400);
        }

        $element = $queryParams['element'] ?? null;
        // A typo must not fall back to the whole page, the most expensive answer.
        if ($element !== null && ((!is_string($element) && !is_int($element)) || !ctype_digit((string)$element) || (int)$element <= 0)) {
            return new JsonResponse(['error' => 'invalid-element'], 400);
        }

        $issues = $this->issueListBuilder->build(
            $pageId,
            $this->getBackendUser(),
            $element !== null ? (int)$element : null,
            $this->requestedLanguages($queryParams['languages'] ?? null),
            $this->requestedLanguages($queryParams['shown'] ?? null),
        );

        return $issues === null
            ? new JsonResponse(['error' => 'forbidden'], 403)
            : new JsonResponse($issues);
    }

    /**
     * `?languages=0,1` limits the list to the languages the page module shows; records in "all languages" (-1)
     * are shown in every view and always stay. Entries that are no language uid are dropped rather than read as 0,
     * and a parameter without any valid entry does not limit the list.
     *
     * `?shown=0,1` is read the same way. It names the languages the view shows in all its lists, where the
     * requested list is one of several (a language column of the comparison view), and only moves the line
     * between listed and "other" findings for the count; it never adds a finding to the list.
     *
     * @return list<int>|null null for every language
     */
    private function requestedLanguages(mixed $requested): ?array
    {
        if (!is_string($requested)) {
            return null;
        }
        $languages = [];
        foreach (explode(',', $requested) as $entry) {
            $entry = trim($entry);
            if (preg_match('/^\d+$/', $entry) === 1) {
                $languages[] = (int)$entry;
            }
        }

        return $languages === [] ? null : $languages;
    }

    private function getBackendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }
}
