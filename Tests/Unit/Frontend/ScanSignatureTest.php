<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\Frontend;

use FGTCLB\A11yByDefault\Frontend\ScanSignature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ScanSignatureTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'i-am-not-a-secure-encryption-key';
    }

    #[Test]
    public function signatureIsValidForTheBackendUserAndPageItWasSignedFor(): void
    {
        $subject = new ScanSignature(new HashService());

        $this->assertTrue($subject->isValid($subject->forPage(3, 42), 3, 42));
    }

    #[Test]
    #[DataProvider('mismatches')]
    public function signatureIsInvalidForAnotherBackendUserOrPage(
        int $signedBackendUserId,
        int $signedPageId,
        int $backendUserId,
        int $pageId,
    ): void {
        $subject = new ScanSignature(new HashService());

        $this->assertFalse($subject->isValid($subject->forPage($signedBackendUserId, $signedPageId), $backendUserId, $pageId));
    }

    public static function mismatches(): \Generator
    {
        yield 'other backend user' => [
            'signedBackendUserId' => 3,
            'signedPageId' => 42,
            'backendUserId' => 4,
            'pageId' => 42,
        ];
        yield 'other page' => [
            'signedBackendUserId' => 3,
            'signedPageId' => 42,
            'backendUserId' => 3,
            'pageId' => 43,
        ];
        yield 'no backend user' => [
            'signedBackendUserId' => 0,
            'signedPageId' => 42,
            'backendUserId' => 0,
            'pageId' => 42,
        ];
    }

    #[Test]
    #[DataProvider('signaturesNobodySigned')]
    public function signatureNobodySignedIsInvalid(string $signature): void
    {
        $subject = new ScanSignature(new HashService());

        $this->assertFalse($subject->isValid($signature, 3, 42));
    }

    public static function signaturesNobodySigned(): \Generator
    {
        yield 'empty' => [
            'signature' => '',
        ];
        yield 'made up' => [
            'signature' => 'da39a3ee5e6b4b0d3255bfef95601890afd80709',
        ];
    }

    #[Test]
    public function signatureDependsOnTheEncryptionKey(): void
    {
        $subject = new ScanSignature(new HashService());
        $signature = $subject->forPage(3, 42);

        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'another-encryption-key';

        $this->assertFalse($subject->isValid($signature, 3, 42));
    }
}
