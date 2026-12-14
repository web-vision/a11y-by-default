<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\ImageCheck;

use FGTCLB\A11yByDefault\ImageCheck\CheckInterface;
use FGTCLB\A11yByDefault\ImageCheck\CheckRegistry;
use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use FGTCLB\A11yByDefault\ImageCheck\Rule\SuspiciousAltTextCheck;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Unit tests build the checks with `new`, bypassing the container. This test boots the real container, so a broken
 * tag on the interface would show up here: the registry would silently hand out nothing.
 */
final class CheckRegistryWiringTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    #[Test]
    public function theReferenceChecksAreTaggedAndReachable(): void
    {
        $subject = $this->get(CheckRegistry::class);

        $identifiers = array_map(
            static fn(CheckInterface $check): string => $check->getIdentifier(),
            $subject->getChecksForScope(CheckScope::REFERENCE),
        );

        $this->assertEqualsCanonicalizing(['missing-alt-text', 'redundant-alt-title', 'suspicious-alt-text'], $identifiers);
    }

    #[Test]
    public function theFileNameCheckIsHandedOutOnlyWhileItsSwitchIsOn(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['a11y_by_default']['features']['fileNameCheck'] = '0';
        $off = array_map(
            static fn(CheckInterface $check): string => $check->getIdentifier(),
            $this->get(CheckRegistry::class)->getChecksForScope(CheckScope::FILE),
        );

        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['a11y_by_default']['features']['fileNameCheck'] = '1';
        $on = array_map(
            static fn(CheckInterface $check): string => $check->getIdentifier(),
            $this->get(CheckRegistry::class)->getChecksForScope(CheckScope::FILE),
        );

        $this->assertSame([], $off);
        $this->assertSame(['file-name-convention'], $on);
    }

    #[Test]
    public function theSuspiciousAltTextCheckComesFromItsFactory(): void
    {
        $subject = $this->get(CheckRegistry::class);

        $checks = array_values(array_filter(
            $subject->getChecksForScope(CheckScope::REFERENCE),
            static fn(CheckInterface $check): bool => $check instanceof SuspiciousAltTextCheck,
        ));

        $this->assertCount(1, $checks);
    }
}
