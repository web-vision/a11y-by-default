<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\PageCheck;

use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use FGTCLB\A11yByDefault\ImageCheck\Subject\FileReferenceSubject;
use FGTCLB\A11yByDefault\ImageCheck\Subject\FileSubject;
use FGTCLB\A11yByDefault\ImageCheck\SubjectChecker;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;

/**
 * Runs every enabled check against the references of one page. Nothing is persisted: callers ask on every load, so
 * results are never stale. References marked as decorative take part in no check.
 */
#[Autoconfigure(public: true)]
final class PageCheckService
{
    public function __construct(
        private readonly SubjectChecker $checker,
        private readonly PageLanguageResolver $languageResolver,
    ) {}

    /**
     * @param list<CollectedReference> $references
     */
    public function check(int $pageId, array $references): PageCheckReport
    {
        $findings = [];
        $incomplete = false;
        /** @var array<int, list<CheckResult>> $fileFindings keyed by sys_file uid */
        $fileFindings = [];

        foreach ($references as $reference) {
            $subject = new FileReferenceSubject(
                $reference->fileReference,
                $this->languageResolver->isoCode($reference->languageUid, $pageId),
            );
            if ($subject->isDecorative()) {
                continue;
            }

            foreach ($this->checker->run(CheckScope::REFERENCE, $subject, $incomplete) as $result) {
                $findings[] = new PageCheckFinding($reference, $result);
            }

            $fileUid = $subject->getFileUid();
            $fileFindings[$fileUid] ??= $this->checker->run(CheckScope::FILE, new FileSubject($subject->getFile()), $incomplete);
            foreach ($fileFindings[$fileUid] as $result) {
                $findings[] = new PageCheckFinding($reference, $result);
            }
        }

        return new PageCheckReport($pageId, $findings, $references !== [], $incomplete);
    }
}
