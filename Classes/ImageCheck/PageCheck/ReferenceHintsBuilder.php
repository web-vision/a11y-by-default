<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\PageCheck;

use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use FGTCLB\A11yByDefault\ImageCheck\Subject\FileReferenceSubject;
use FGTCLB\A11yByDefault\ImageCheck\Subject\FileSubject;
use FGTCLB\A11yByDefault\ImageCheck\SubjectChecker;
use FGTCLB\A11yByDefault\PageCheck\FindingPresentation;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Resource\Exception\ResourceDoesNotExistException;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\ResourceFactory;

/**
 * Checks one saved image reference for the hint box above its form fields and the badges in its header. Unsaved
 * edits are not part of it: the checks read a FileReference, which only exists for what is stored, so the hint
 * reflects the last save. References marked as decorative take part in no check and get no hint.
 */
#[Autoconfigure(public: true)]
final class ReferenceHintsBuilder
{
    private const LANGUAGE_FILE = 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_formengine.xlf:';

    public function __construct(
        private readonly SubjectChecker $checker,
        private readonly FindingLineFactory $lineFactory,
        private readonly PageLanguageResolver $languageResolver,
        private readonly ResourceFactory $resourceFactory,
        private readonly TranslatedMetadataOverlay $metadataOverlay,
        private readonly Context $context,
    ) {}

    /**
     * @return array{callout: string, icon: string, title: string, findings: list<array{impact: string, icon: string, badge: string, severityLabel: string, message: string}>, incomplete: bool, incompleteLabel: string}|null
     *         null when there is nothing to fix, so FormEngine drops the field including its label
     */
    public function build(int $referenceUid, int $languageUid, int $pageId, LanguageService $languageService): ?array
    {
        $fileReference = $this->fileReference($referenceUid);
        if ($fileReference === null) {
            return null;
        }

        $fileReference = $this->metadataOverlay->apply(
            $fileReference,
            $languageUid,
            (int)$this->context->getPropertyFromAspect('workspace', 'id', 0),
        );
        $subject = new FileReferenceSubject($fileReference, $this->languageResolver->isoCode($languageUid, $pageId));
        if ($subject->isDecorative()) {
            return null;
        }

        $incomplete = false;
        $results = [
            ...$this->checker->run(CheckScope::REFERENCE, $subject, $incomplete),
            ...$this->checker->run(CheckScope::FILE, new FileSubject($subject->getFile()), $incomplete),
        ];
        if ($results === [] && !$incomplete) {
            return null;
        }

        $lines = array_map(
            fn($result): array => $this->lineFactory->create($result, $languageService),
            $results,
        );

        return [
            'callout' => FindingPresentation::callout(true),
            'icon' => 'actions-exclamation-circle',
            'title' => $languageService->sL(self::LANGUAGE_FILE . 'hints.title'),
            'findings' => $lines,
            'incomplete' => $incomplete,
            'incompleteLabel' => $languageService->sL('LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_imagecheck.xlf:panel.incomplete'),
        ];
    }

    /**
     * Only image references that still point to an existing file: anything else cannot be checked meaningfully. A
     * broken reference (a removed storage, `uid_local` 0) throws in core's resource code, which core's own inline
     * container tolerates; so does this.
     */
    private function fileReference(int $referenceUid): ?FileReference
    {
        try {
            $fileReference = $this->resourceFactory->getFileReferenceObject($referenceUid);
        } catch (ResourceDoesNotExistException) {
            return null;
        }
        if ($fileReference->getOriginalFile()->isMissing() || !str_starts_with($fileReference->getMimeType(), 'image/')) {
            return null;
        }

        return $fileReference;
    }
}
