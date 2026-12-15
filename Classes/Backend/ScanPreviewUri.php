<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Backend;

use FGTCLB\A11yByDefault\Frontend\ScanSignature;
use Psr\Http\Message\UriInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Routing\PreviewUriBuilder;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Routing\InvalidRouteArgumentsException;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The address of the rendered page the scan loads: the frontend page as the backend user sees it, in the workspace
 * the user works in. Use it wherever a page is handed to the scan, never the preview link of the core directly: in
 * a workspace that link opens the comparison of the live and the workspace version, and a scan of it reports the
 * findings of both. The address carries the signature that makes the frontend mark the content elements for the scan,
 * valid for the current backend user and the page alone.
 */
#[Autoconfigure(public: true)]
final class ScanPreviewUri
{
    public function __construct(
        private readonly Context $context,
        private readonly SiteFinder $siteFinder,
        private readonly ScanSignature $scanSignature,
    ) {}

    /**
     * @return string empty when the page cannot be previewed
     */
    public function forPage(int $pageId, int $languageId): string
    {
        if ((int)$this->context->getPropertyFromAspect('workspace', 'id', 0) === 0) {
            $uri = PreviewUriBuilder::create($pageId)->withLanguage($languageId)->buildUri();

            return $uri !== null ? $this->withScanSignature($uri, $pageId) : '';
        }

        // The core offers no preview for the workspace version of the page, the page module shows no preview button.
        $draftPage = BackendUtility::getRecordWSOL('pages', $pageId) ?? [];
        if (!PreviewUriBuilder::create($draftPage)->isPreviewable()) {
            return '';
        }

        try {
            $site = $this->siteFinder->getSiteByPageId($pageId);
            $liveParameters = PreviewUriBuilder::getAdditionalQueryParametersForAccessRestrictedPages(
                BackendUtility::getRecord('pages', $pageId) ?? [],
                clone $this->context,
                BackendUtility::BEgetRootLine($pageId),
            );
            $draftParameters = PreviewUriBuilder::getAdditionalQueryParametersForAccessRestrictedPages(
                $draftPage,
                clone $this->context,
                BackendUtility::BEgetRootLine($pageId, '', true),
            );
            // The frontend checks the access of the live version and of the workspace version overlaying it, so the
            // simulated user is a member of the groups of both.
            $simulatedGroups = $this->groupIds(
                (string)($liveParameters['ADMCMD_simUser'] ?? '') . ',' . (string)($draftParameters['ADMCMD_simUser'] ?? ''),
            );
            unset($draftParameters['ADMCMD_simUser']);
            $draftContext = clone $this->context;
            if ($simulatedGroups !== []) {
                $draftParameters['ADMCMD_simUser'] = implode(',', $simulatedGroups);
                // Without these groups the workspace version of a restricted page is not found and the address
                // leads to the site root. -2 is "show at any login", which every logged in frontend user has.
                $draftContext->setAspect('frontend.user', new UserAspect(null, [-2, ...$simulatedGroups]));
            }

            // "IGNORE" is what the workspace preview of the core uses for its workspace side: the page as the
            // backend user sees it, not a preview by keyword.
            $uri = $site->getRouter($draftContext)->generateUri(
                $pageId,
                ['_language' => $site->getLanguageById($languageId), ...$draftParameters, 'ADMCMD_prev' => 'IGNORE'],
            );

            return $this->withScanSignature($uri, $pageId);
        } catch (SiteNotFoundException | InvalidRouteArgumentsException | \InvalidArgumentException) {
            return '';
        }
    }

    private function withScanSignature(UriInterface $uri, int $pageId): string
    {
        $signature = $this->scanSignature->forPage(
            (int)$this->context->getPropertyFromAspect('backend.user', 'id', 0),
            $pageId,
        );
        $query = $uri->getQuery();

        return (string)$uri->withQuery(
            ($query !== '' ? $query . '&' : '') . ScanSignature::PARAMETER . '=' . rawurlencode($signature),
        );
    }

    /**
     * @return list<int> the frontend user groups of a comma separated "ADMCMD_simUser" value
     */
    private function groupIds(string $simulatedUserGroups): array
    {
        $groupIds = array_filter(
            GeneralUtility::intExplode(',', $simulatedUserGroups, true),
            static fn(int $groupId): bool => $groupId !== 0,
        );

        return array_values(array_unique($groupIds));
    }
}
