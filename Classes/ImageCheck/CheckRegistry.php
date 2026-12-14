<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Collects every service implementing {@see CheckInterface} and answers with the enabled ones.
 */
#[Autoconfigure(public: true)]
final class CheckRegistry
{
    /**
     * @param iterable<CheckInterface> $checks
     */
    public function __construct(
        #[AutowireIterator(CheckInterface::TAG)]
        private readonly iterable $checks,
    ) {}

    /**
     * @return list<CheckInterface>
     */
    public function getChecksForScope(CheckScope $scope): array
    {
        $matching = [];
        foreach ($this->checks as $check) {
            if ($check->getScope() === $scope && $check->isEnabled()) {
                $matching[] = $check;
            }
        }

        return $matching;
    }

    /**
     * Finds a check by identifier regardless of its enabled state, so the finding of a rule that has been switched
     * off since can still be described.
     */
    public function findCheck(string $identifier): ?CheckInterface
    {
        foreach ($this->checks as $check) {
            if ($check->getIdentifier() === $identifier) {
                return $check;
            }
        }

        return null;
    }
}
