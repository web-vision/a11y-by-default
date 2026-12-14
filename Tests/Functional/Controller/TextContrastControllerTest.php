<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Controller;

use FGTCLB\A11yByDefault\Backend\A11yModuleAccess;
use FGTCLB\A11yByDefault\Controller\TextContrastController;
use FGTCLB\A11yByDefault\Imaging\ImagePreprocessorInterface;
use FGTCLB\A11yByDefault\Tests\Unit\TextContrast\CreatesVisionProviders;
use FGTCLB\A11yByDefault\TextContrast\Measurement\TextLineMeasurer;
use FGTCLB\A11yByDefault\TextContrast\TextContrastAccess;
use FGTCLB\A11yByDefault\TextContrast\TextContrastAnalyzer;
use FGTCLB\A11yByDefault\TextContrast\TextContrastRating;
use FGTCLB\A11yByDefault\TextContrast\TextContrastRepository;
use FGTCLB\A11yByDefault\TextContrast\TextLocator;
use FGTCLB\A11yByDefault\TextContrast\View\ResultViewModelBuilder;
use FGTCLB\A11yByDefault\TextContrast\View\TemplateRenderer;
use FGTCLB\A11yByDefault\Vision\StructuredOutputProviderInterface;
use FGTCLB\A11yByDefault\Vision\StructuredVisionResult;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The vision provider is faked; no test calls a real model.
 *
 * Order of the request checks, which the tests below pin down by name:
 * feature disabled, module access, invalid request, file not found, access, not an image.
 */
final class TextContrastControllerTest extends FunctionalTestCase
{
    use CreatesVisionProviders;

    private const G05_SCRIM = 1;
    private const DUMMY = 3;
    private const DOCUMENT = 5;

    private const G05_LINES = [
        ['text' => 'Headline', 'bbox' => [326, 60, 852, 119], 'color' => '#FFFFFF', 'is_logo' => false],
        ['text' => 'Caption', 'bbox' => [423, 569, 940, 620], 'color' => '#FFFFFF', 'is_logo' => false],
    ];

    protected array $testExtensionsToLoad = [
        'a11y_by_default',
    ];

    protected array $pathsToProvideInTestInstance = [
        'typo3conf/ext/a11y_by_default/Tests/Unit/Fixtures/TextContrast/g05_scrim.png' => 'fileadmin/g05_scrim.png',
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/Images/transparent_text.png' => 'fileadmin/transparent_text.png',
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/Images/dummy.jpg' => 'fileadmin/dummy.jpg',
        'typo3conf/ext/a11y_by_default/Tests/Unit/Fixtures/TextContrast/b04_small_grey_xxl.png' => 'fileadmin/b04_small_grey_xxl.png',
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/Files/document.txt' => 'fileadmin/document.txt',
    ];

    protected array $configurationToUseInTestInstance = [
        'GFX' => [
            'processor_enabled' => false,
        ],
        'EXTENSIONS' => [
            'a11y_by_default' => ['features' => ['textContrast' => '1']],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/TextContrastScenario.csv');
        $this->setUpBackendUser(1);
    }

    /**
     * @param (callable(StructuredOutputProviderInterface&MockObject): void)|null $configureProvider
     */
    private function controller(?callable $configureProvider = null, ?LoggerInterface $logger = null, bool $enabled = true): TextContrastController
    {
        $provider = $this->createStructuredProvider();
        if ($configureProvider !== null) {
            $configureProvider($provider);
        } else {
            $provider->method('generateStructured')->willReturn(
                new StructuredVisionResult(['texts' => self::G05_LINES], 'fake', 'fake-model', 1)
            );
        }

        $factory = $this->createVisionFactory($provider);

        $repository = $this->get(TextContrastRepository::class);
        $analyzer = new TextContrastAnalyzer(
            $this->get(ImagePreprocessorInterface::class),
            new TextLocator($factory),
            new TextLineMeasurer(),
            new TextContrastRating(),
            $repository,
            $this->get(Context::class),
        );

        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['a11y_by_default']['features']['textContrast'] = $enabled ? '1' : '0';

        return new TextContrastController(
            $this->get(ResourceFactory::class),
            $this->get(TextContrastAccess::class),
            $this->get(A11yModuleAccess::class),
            $analyzer,
            $repository,
            $this->get(ResultViewModelBuilder::class),
            $this->get(TemplateRenderer::class),
            $this->get(LanguageServiceFactory::class),
            $logger ?? new NullLogger(),
        );
    }

    /**
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function decode(\Psr\Http\Message\ResponseInterface $response): array
    {
        return [$response->getStatusCode(), json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR)];
    }

    /**
     * @param array<string, mixed> $body
     */
    private function post(array $body): ServerRequest
    {
        return (new ServerRequest())->withMethod('POST')->withParsedBody($body);
    }

    /**
     * @param array<string, mixed> $query
     */
    private function get_(array $query): ServerRequest
    {
        return (new ServerRequest())->withQueryParams($query);
    }

    private function evaluateStoragePermissionsAsInABackendRequest(bool $withMount = true): void
    {
        $storage = $this->get(StorageRepository::class)->findByUid(1);
        $this->assertNotNull($storage);
        $storage->setEvaluatePermissions(true);
        $storage->setUserPermissions(['readFolder' => true, 'readFile' => true]);
        if ($withMount) {
            $storage->addFileMount('/');
        }
    }

    private function neverCalledProvider(): callable
    {
        return function (StructuredOutputProviderInterface&MockObject $provider): void {
            $provider->expects($this->never())->method('generateStructured');
        };
    }

    #[Test]
    public function analyzeRefusesInvalidFileUid(): void
    {
        foreach ([[], ['fileUid' => '0'], ['fileUid' => '-3'], ['fileUid' => 'abc']] as $body) {
            [$status, $json] = $this->decode($this->controller($this->neverCalledProvider())->analyzeAction($this->post($body)));
            $this->assertSame(400, $status);
            $this->assertSame('invalidRequest', $json['error']);
        }
    }

    #[Test]
    public function unknownViewIsInvalidRequest(): void
    {
        [$status, $json] = $this->decode(
            $this->controller($this->neverCalledProvider())->analyzeAction($this->post(['fileUid' => self::G05_SCRIM, 'view' => 'foo']))
        );

        $this->assertSame(400, $status);
        $this->assertSame('invalidRequest', $json['error']);
    }

    #[Test]
    public function analyzeRefusesAUserWithoutAccessToTheModule(): void
    {
        $this->setUpBackendUser(7);
        $this->evaluateStoragePermissionsAsInABackendRequest();

        [$status, $json] = $this->decode(
            $this->controller($this->neverCalledProvider())->analyzeAction($this->post(['fileUid' => self::G05_SCRIM]))
        );

        $this->assertSame(403, $status);
        $this->assertSame('accessDenied', $json['error']);
    }

    #[Test]
    public function showRefusesAUserWithoutAccessToTheModule(): void
    {
        $this->setUpBackendUser(7);
        $this->evaluateStoragePermissionsAsInABackendRequest();

        [$status] = $this->decode(
            $this->controller($this->neverCalledProvider())->showAction($this->get_(['fileUid' => self::G05_SCRIM]))
        );

        $this->assertSame(403, $status);
    }

    #[Test]
    public function analyzeRefusesWhenDisabled(): void
    {
        [$status, $json] = $this->decode(
            $this->controller($this->neverCalledProvider(), null, false)->analyzeAction($this->post(['fileUid' => self::G05_SCRIM]))
        );

        $this->assertSame(404, $status);
        $this->assertSame('disabled', $json['error']);
    }

    #[Test]
    public function showRefusesWhenDisabled(): void
    {
        [$status, $json] = $this->decode(
            $this->controller(null, null, false)->showAction($this->get_(['fileUid' => self::G05_SCRIM]))
        );

        $this->assertSame(404, $status);
        $this->assertSame('disabled', $json['error']);
    }

    #[Test]
    public function analyzeRefusesUserWithoutMetadataEditRight(): void
    {
        $this->setUpBackendUser(3);
        $this->evaluateStoragePermissionsAsInABackendRequest();

        [$status, $json] = $this->decode(
            $this->controller($this->neverCalledProvider())->analyzeAction($this->post(['fileUid' => self::G05_SCRIM]))
        );

        $this->assertSame(403, $status);
        $this->assertSame('accessDenied', $json['error']);
    }

    #[Test]
    public function analyzeRefusesNonImage(): void
    {
        [$status, $json] = $this->decode(
            $this->controller($this->neverCalledProvider())->analyzeAction($this->post(['fileUid' => self::DOCUMENT]))
        );

        $this->assertSame(400, $status);
        $this->assertSame('notAnImage', $json['error']);
    }

    /**
     * The file type is only revealed to users who may see the file.
     */
    #[Test]
    public function nonImageOutsideTheFileMountIsAccessDenied(): void
    {
        $this->setUpBackendUser(4);
        $this->evaluateStoragePermissionsAsInABackendRequest(false);

        [$status, $json] = $this->decode(
            $this->controller($this->neverCalledProvider())->analyzeAction($this->post(['fileUid' => self::DOCUMENT]))
        );
        $this->assertSame(403, $status);
        $this->assertSame('accessDenied', $json['error']);

        [$status, $json] = $this->decode(
            $this->controller($this->neverCalledProvider())->showAction($this->get_(['fileUid' => self::DOCUMENT]))
        );
        $this->assertSame(403, $status);
        $this->assertSame('accessDenied', $json['error']);
    }

    /**
     * The file list does not load locallang_textcontrast.xlf into TYPO3.lang, so the
     * notification text has to come with the response.
     */
    #[Test]
    public function errorCarriesAMessageInTheUsersLanguage(): void
    {
        $GLOBALS['BE_USER']->user['lang'] = 'default';

        [, $json] = $this->decode(
            $this->controller($this->neverCalledProvider())->analyzeAction($this->post(['fileUid' => self::DOCUMENT]))
        );

        $this->assertSame('notAnImage', $json['error']);
        $this->assertSame('This file is not an image.', $json['message']);
    }

    #[Test]
    public function invalidRequestCarriesAMessage(): void
    {
        [, $json] = $this->decode(
            $this->controller($this->neverCalledProvider())->analyzeAction($this->post(['fileUid' => 'abc']))
        );

        $this->assertSame('invalidRequest', $json['error']);
        $this->assertSame('Invalid request.', $json['message']);
    }

    #[Test]
    public function unknownFileIsIndistinguishableFromAForbiddenOne(): void
    {
        [$status, $json] = $this->decode(
            $this->controller($this->neverCalledProvider())->analyzeAction($this->post(['fileUid' => 9999]))
        );

        $this->assertSame(403, $status);
        $this->assertSame('accessDenied', $json['error']);
    }

    #[Test]
    public function analyzeStoresAndReturnsHtml(): void
    {
        [$status, $json] = $this->decode($this->controller()->analyzeAction($this->post(['fileUid' => self::G05_SCRIM])));

        $this->assertSame(200, $status);
        $this->assertSame('warning', $json['severity']);
        $this->assertStringContainsString('data-file-uid="' . self::G05_SCRIM . '"', $json['html']);
        $this->assertStringContainsString('data-view="full"', $json['html']);
        $this->assertStringContainsString('1.2 : 1', $json['html']);
        $this->assertStringContainsString('of sections too weak', $json['html']);
        $this->assertNotNull($this->get(TextContrastRepository::class)->findByFileUid(self::G05_SCRIM));
    }

    #[Test]
    public function analyzeAcceptsParametersFromTheQuery(): void
    {
        [$status] = $this->decode($this->controller()->analyzeAction(
            (new ServerRequest())->withMethod('POST')->withQueryParams(['fileUid' => (string)self::G05_SCRIM, 'view' => 'row'])
        ));

        $this->assertSame(200, $status);
    }

    #[Test]
    public function analyzeFailureReturns502WithoutProviderText(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->with(
            $this->anything(),
            $this->callback(static fn(array $context): bool => ($context['fileUid'] ?? null) === self::G05_SCRIM)
        );

        $response = $this->controller(
            static function (StructuredOutputProviderInterface&MockObject $provider): void {
                $provider->method('generateStructured')->willThrowException(new \RuntimeException('SECRET provider response body', 1797261007));
            },
            $logger,
        )->analyzeAction($this->post(['fileUid' => self::G05_SCRIM]));

        $this->assertSame(502, $response->getStatusCode());
        $body = (string)$response->getBody();
        $this->assertStringContainsString('analysisFailed', $body);
        $this->assertStringNotContainsString('SECRET', $body);
        $this->assertNull($this->get(TextContrastRepository::class)->findByFileUid(self::G05_SCRIM));
    }

    /**
     * GD and the measurement can fail with an \Error (e.g. a TypeError on a
     * broken image); the editor must still get the generic failure, not a 500.
     */
    #[Test]
    public function analyzeErrorReturns502AndIsLogged(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->with(
            $this->anything(),
            $this->callback(static fn(array $context): bool => ($context['fileUid'] ?? null) === self::G05_SCRIM)
        );

        $response = $this->controller(
            static function (StructuredOutputProviderInterface&MockObject $provider): void {
                $provider->method('generateStructured')->willThrowException(new \TypeError('SECRET internals', 1797261008));
            },
            $logger,
        )->analyzeAction($this->post(['fileUid' => self::G05_SCRIM]));

        $this->assertSame(502, $response->getStatusCode());
        $body = (string)$response->getBody();
        $this->assertStringContainsString('analysisFailed', $body);
        $this->assertStringNotContainsString('SECRET', $body);
    }

    #[Test]
    public function showReturnsStoredResultWithoutCallingProvider(): void
    {
        $this->controller()->analyzeAction($this->post(['fileUid' => self::G05_SCRIM]));

        [$status, $json] = $this->decode(
            $this->controller($this->neverCalledProvider())->showAction($this->get_(['fileUid' => (string)self::G05_SCRIM]))
        );

        $this->assertSame(200, $status);
        $this->assertSame('warning', $json['severity']);
        $this->assertStringContainsString('1.2 : 1', $json['html']);
    }

    #[Test]
    public function showWithoutStoredResultIsUnchecked(): void
    {
        [$status, $json] = $this->decode(
            $this->controller($this->neverCalledProvider())->showAction($this->get_(['fileUid' => self::DUMMY]))
        );

        $this->assertSame(200, $status);
        $this->assertNull($json['severity']);
        $this->assertStringContainsString('not checked yet', $json['html']);
    }

    #[Test]
    public function showRefusesUserOutsideFileMount(): void
    {
        $this->setUpBackendUser(4);
        $this->evaluateStoragePermissionsAsInABackendRequest(false);

        [$status, $json] = $this->decode(
            $this->controller($this->neverCalledProvider())->showAction($this->get_(['fileUid' => self::G05_SCRIM]))
        );

        $this->assertSame(403, $status);
        $this->assertSame('accessDenied', $json['error']);
    }

    #[Test]
    public function analyzeWithRowViewReturnsHintRow(): void
    {
        [$status, $json] = $this->decode($this->controller()->analyzeAction($this->post(['fileUid' => self::G05_SCRIM, 'view' => 'row'])));

        $this->assertSame(200, $status);
        $this->assertStringContainsString('data-view="row"', $json['html']);
        $this->assertStringNotContainsString('<img', $json['html']);
        $this->assertStringNotContainsString('of sections too weak', $json['html']);
        $this->assertStringContainsString('t3js-a11y-text-contrast-details', $json['html']);
    }

    #[Test]
    public function showForUserWithoutAnalyzeRightHasNoAnalyzeButton(): void
    {
        $this->setUpBackendUser(3);
        $this->evaluateStoragePermissionsAsInABackendRequest();

        foreach (['full', 'row'] as $view) {
            [$status, $json] = $this->decode(
                $this->controller($this->neverCalledProvider())->showAction($this->get_(['fileUid' => self::G05_SCRIM, 'view' => $view]))
            );

            $this->assertSame(200, $status);
            $this->assertStringNotContainsString('t3js-a11y-text-contrast-analyze', $json['html']);
        }
    }

    #[Test]
    public function showForAnalyzingUserHasAnalyzeButton(): void
    {
        [, $json] = $this->decode($this->controller($this->neverCalledProvider())->showAction($this->get_(['fileUid' => self::G05_SCRIM])));

        $this->assertStringContainsString('t3js-a11y-text-contrast-analyze', $json['html']);
    }
}
