<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck;

use FGTCLB\A11yByDefault\ImageCheck\Subject\CheckSubjectInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;

/**
 * Runs the checks of one scope against one subject. A failing check must not take the others down with it: it is
 * logged and reported as incomplete, so callers never present a partial result as a clean one.
 */
#[Autoconfigure(public: true)]
final class SubjectChecker
{
    public function __construct(
        private readonly CheckRegistry $registry,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * @param bool $incomplete set to true when a check threw
     * @return list<CheckResult> only results that are not OK
     */
    public function run(CheckScope $scope, CheckSubjectInterface $subject, bool &$incomplete): array
    {
        $findings = [];
        foreach ($this->registry->getChecksForScope($scope) as $check) {
            try {
                $result = $check->check($subject);
            } catch (\Throwable $exception) {
                $incomplete = true;
                $this->logger->error('Image check "{check}" failed for file {file}: {message}', [
                    'check' => $check->getIdentifier(),
                    'file' => $subject->getFileUid(),
                    'message' => $exception->getMessage(),
                    'exception' => $exception,
                ]);
                continue;
            }
            if ($result->severity !== CheckSeverity::OK) {
                $findings[] = $result;
            }
        }

        return $findings;
    }
}
