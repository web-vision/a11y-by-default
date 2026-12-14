<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Controller;

use FGTCLB\A11yByDefault\AltText\AltTextAccess;
use FGTCLB\A11yByDefault\AltText\AltTextGenerator;
use FGTCLB\A11yByDefault\AltText\AltTextPromptBuilder;
use FGTCLB\A11yByDefault\AltText\AltTextRequestResolver;
use FGTCLB\A11yByDefault\AltText\RecordLanguageResolver;
use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Controller\AiAltTextController;
use FGTCLB\A11yByDefault\Imaging\GdImagePreprocessor;
use FGTCLB\A11yByDefault\Vision\ImageDescriptionResult;
use FGTCLB\A11yByDefault\Vision\VisionProviderInterface;
use FGTCLB\A11yByDefault\Vision\VisionServiceFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * As in GenerateAltTextCommandTest, the vision provider is faked -- these
 * tests cover the AJAX endpoint's own request validation, FAL lookup and
 * response shaping, not a real vision API.
 */
final class AiAltTextControllerTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected array $pathsToProvideInTestInstance = [
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/Images/dummy.jpg' => 'fileadmin/dummy.jpg',
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/Files/document.txt' => 'fileadmin/document.txt',
    ];

    protected array $configurationToUseInTestInstance = [
        'GFX' => [
            'processor_enabled' => false,
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['a11y_by_default']['features']['aiAltText'] = '1';
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/AiAltTextControllerScenario.csv');
        // The endpoint is a backend route and refuses to run without an
        // authenticated user; be_user 1 is an admin, see the fixture.
        $this->setUpBackendUser(1);
    }

    /**
     * @param (callable(VisionProviderInterface&MockObject): void)|null $configureProvider
     *        Overrides the default "just return $description" stub, e.g. to assert on the
     *        prompt actually passed to describeImage().
     */
    private function buildController(
        string $description = 'A generated description.',
        ?callable $configureProvider = null,
        ?LoggerInterface $logger = null,
    ): AiAltTextController {
        /** @var VisionProviderInterface&MockObject $provider */
        $provider = $this->createMock(VisionProviderInterface::class);
        if ($configureProvider !== null) {
            $configureProvider($provider);
        } else {
            $provider->method('describeImage')->willReturn(
                new ImageDescriptionResult($description, 'fake', 'fake-model', 1)
            );
        }

        $provider->method('getProviderName')->willReturn('ollama');
        $provider->method('isAvailable')->willReturn(true);

        $altTextGenerator = new AltTextGenerator(
            new VisionServiceFactory([$provider], $this->get(FeatureToggles::class)),
            $this->get(RecordLanguageResolver::class),
            $this->get(AltTextPromptBuilder::class),
            // These tests run without a graphics processor, so the file processing has nothing to do here. The
            // GD implementation is what runs.
            $this->get(GdImagePreprocessor::class),
        );

        return new AiAltTextController(
            $this->get(FeatureToggles::class),
            new AltTextRequestResolver(
                $this->get(ResourceFactory::class),
                $this->get(ConnectionPool::class),
                $logger ?? new NullLogger(),
                $this->get(AltTextAccess::class),
            ),
            $altTextGenerator,
            $logger ?? new NullLogger(),
        );
    }

    private function writeTestSiteConfiguration(): void
    {
        $path = Environment::getConfigPath() . '/sites/testing/config.yaml';
        GeneralUtility::mkdir_deep(dirname($path));

        $configuration = <<<'YAML'
rootPageId: 1
base: 'http://localhost/'
languages:
  -
    title: English
    enabled: true
    languageId: 0
    base: /
    locale: en_US.UTF-8
    navigationTitle: English
    flag: us
  -
    title: Deutsch
    enabled: true
    languageId: 1
    base: /de/
    locale: de_DE.UTF-8
    navigationTitle: Deutsch
    flag: de
YAML;

        GeneralUtility::writeFile($path, $configuration, true);
    }

    /**
     * The functional test storage does not evaluate permissions, so the file
     * mount check would refuse every non-admin and hide whether a page or
     * language check refused them first. This sets the storage up the way a
     * backend request does, with the whole storage mounted.
     */
    private function evaluateStoragePermissionsAsInABackendRequest(): void
    {
        $storage = $this->get(StorageRepository::class)->findByUid(1);
        $this->assertNotNull($storage);
        $storage->setEvaluatePermissions(true);
        $storage->setUserPermissions(['readFile' => true]);
        $storage->addFileMount('/');
    }

    private function evaluateStoragePermissions(): void
    {
        $storage = $this->get(StorageRepository::class)->findByUid(1);
        $this->assertNotNull($storage);
        $storage->setEvaluatePermissions(true);
    }

    /**
     * @param array<string, mixed> $queryParams
     */
    private function requestWith(array $queryParams): ServerRequest
    {
        return (new ServerRequest())->withQueryParams($queryParams);
    }

    #[Test]
    public function generatesAltTextForAnImageReferencedViaSysFileMetadata(): void
    {
        $response = $this->buildController('A generated description.')->generateAction(
            $this->requestWith(['recordUid' => 1, 'recordTable' => 'sys_file_metadata'])
        );

        $this->assertSame(200, $response->getStatusCode());
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($body['success']);
        $this->assertSame('A generated description.', $body['altText']);
        $this->assertSame('fake', $body['provider']);
        $this->assertSame('fake-model', $body['model']);
    }

    #[Test]
    public function generatesAltTextForAnImageReferencedViaSysFileReference(): void
    {
        $response = $this->buildController('Another description.')->generateAction(
            $this->requestWith(['recordUid' => 1, 'recordTable' => 'sys_file_reference'])
        );

        $this->assertSame(200, $response->getStatusCode());
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($body['success']);
        $this->assertSame('Another description.', $body['altText']);
    }

    /**
     * A new reference has no UID yet, but it cannot be saved without the alt
     * text it is waiting for -- the wizard sends the selected file and the
     * page it will be stored on instead.
     */
    #[Test]
    public function generatesAltTextForAnUnsavedReferenceFromTheSelectedFile(): void
    {
        $response = $this->buildController('A description before saving.')->generateAction(
            $this->requestWith(['recordTable' => 'sys_file_reference', 'fileUid' => 1, 'pid' => 1, 'languageUid' => 0])
        );

        $this->assertSame(200, $response->getStatusCode());
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($body['success']);
        $this->assertSame('A description before saving.', $body['altText']);
    }

    #[Test]
    public function resolvesTheLanguageOfAnUnsavedReferenceFromItsPage(): void
    {
        $this->writeTestSiteConfiguration();

        $response = $this->buildController(
            configureProvider: function (VisionProviderInterface&MockObject $provider): void {
                $provider->expects(self::once())
                    ->method('describeImage')
                    ->with(self::anything(), 'image/jpeg', self::stringContains('ISO 639-1 code "de"'))
                    ->willReturn(new ImageDescriptionResult('Eine Beschreibung.', 'fake', 'fake-model', 1));
            }
        )->generateAction(
            $this->requestWith(['recordTable' => 'sys_file_reference', 'fileUid' => 1, 'pid' => 1, 'languageUid' => 1])
        );

        $this->assertSame(200, $response->getStatusCode());
    }

    /**
     * Without a stored record the page and language come from the client, so
     * they must pass the same checks a stored reference would.
     */
    #[Test]
    public function deniesAnUnsavedReferenceOnAPageTheUserCannotReach(): void
    {
        $this->setUpBackendUser(2);
        $this->evaluateStoragePermissionsAsInABackendRequest();

        $response = $this->buildController()->generateAction(
            $this->requestWith(['recordTable' => 'sys_file_reference', 'fileUid' => 1, 'pid' => 2, 'languageUid' => 0])
        );

        $this->assertSame(403, $response->getStatusCode());
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('aiAltText.error.accessDenied', $body['errorKey']);
    }

    #[Test]
    public function deniesAnUnsavedReferenceInALanguageTheUserMayNotEdit(): void
    {
        $this->setUpBackendUser(4);
        $this->evaluateStoragePermissionsAsInABackendRequest();

        $response = $this->buildController()->generateAction(
            $this->requestWith(['recordTable' => 'sys_file_reference', 'fileUid' => 1, 'pid' => 1, 'languageUid' => 1])
        );

        $this->assertSame(403, $response->getStatusCode());
    }

    /**
     * A page is mandatory: pid 0 would skip the page permission check, which
     * only sys_file_metadata may do.
     */
    #[Test]
    public function rejectsAnUnsavedReferenceWithoutAPage(): void
    {
        $this->setUpBackendUser(2);

        $response = $this->buildController()->generateAction(
            $this->requestWith(['recordTable' => 'sys_file_reference', 'fileUid' => 1, 'pid' => 0, 'languageUid' => 0])
        );

        $this->assertSame(400, $response->getStatusCode());
    }

    #[Test]
    public function deniesAnUnsavedReferenceToAFileOutsideTheUsersFileMounts(): void
    {
        $this->setUpBackendUser(2);
        $this->evaluateStoragePermissions();

        $response = $this->buildController()->generateAction(
            $this->requestWith(['recordTable' => 'sys_file_reference', 'fileUid' => 1, 'pid' => 1, 'languageUid' => 0])
        );

        $this->assertSame(403, $response->getStatusCode());
    }

    /**
     * The read check only covers file mounts on a storage that evaluates
     * permissions, which the core switches on while a backend request
     * initializes it. A client-supplied file uid must not slip through a
     * storage where that did not happen.
     */
    #[Test]
    public function deniesAnUnsavedReferenceWhenTheStorageDoesNotEvaluatePermissions(): void
    {
        $this->setUpBackendUser(2);

        $response = $this->buildController()->generateAction(
            $this->requestWith(['recordTable' => 'sys_file_reference', 'fileUid' => 1, 'pid' => 1, 'languageUid' => 0])
        );

        $this->assertSame(403, $response->getStatusCode());
    }

    #[Test]
    public function grantsAnUnsavedReferenceToAFileInsideTheUsersFileMounts(): void
    {
        $this->setUpBackendUser(2);
        $this->evaluateStoragePermissionsAsInABackendRequest();

        $response = $this->buildController()->generateAction(
            $this->requestWith(['recordTable' => 'sys_file_reference', 'fileUid' => 1, 'pid' => 1, 'languageUid' => 0])
        );

        $this->assertSame(200, $response->getStatusCode());
    }

    /**
     * A malformed request is the client's fault, not a missing image.
     */
    #[Test]
    public function rejectsAnUnsavedReferenceWithoutAFile(): void
    {
        $response = $this->buildController()->generateAction(
            $this->requestWith(['recordTable' => 'sys_file_reference', 'pid' => 1, 'languageUid' => 0])
        );

        $this->assertSame(400, $response->getStatusCode());
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('aiAltText.error.invalidRequest', $body['errorKey']);
    }

    #[Test]
    public function returnsNotFoundForAnUnsavedReferenceToAMissingFile(): void
    {
        $response = $this->buildController()->generateAction(
            $this->requestWith(['recordTable' => 'sys_file_reference', 'fileUid' => 999, 'pid' => 1, 'languageUid' => 0])
        );

        $this->assertSame(404, $response->getStatusCode());
    }

    /**
     * Metadata records are created by FAL, never unsaved in a form, so the
     * file-based lookup stays limited to references.
     */
    #[Test]
    public function rejectsTheUnsavedLookupForMetadata(): void
    {
        $response = $this->buildController()->generateAction(
            $this->requestWith(['recordTable' => 'sys_file_metadata', 'fileUid' => 1, 'pid' => 1, 'languageUid' => 0])
        );

        $this->assertSame(400, $response->getStatusCode());
    }

    #[Test]
    public function rejectsAMissingRecordUid(): void
    {
        $response = $this->buildController()->generateAction(
            $this->requestWith(['recordUid' => 0, 'recordTable' => 'sys_file_metadata'])
        );

        $this->assertSame(400, $response->getStatusCode());
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertFalse($body['success']);
        $this->assertSame('aiAltText.error.invalidRequest', $body['errorKey']);
    }

    #[Test]
    public function rejectsAnUnsupportedRecordTable(): void
    {
        $response = $this->buildController()->generateAction(
            $this->requestWith(['recordUid' => 1, 'recordTable' => 'tt_content'])
        );

        $this->assertSame(400, $response->getStatusCode());
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertFalse($body['success']);
        $this->assertSame('aiAltText.error.invalidRequest', $body['errorKey']);
    }

    #[Test]
    public function returnsNotFoundForARecordThatDoesNotExist(): void
    {
        $response = $this->buildController()->generateAction(
            $this->requestWith(['recordUid' => 999, 'recordTable' => 'sys_file_metadata'])
        );

        $this->assertSame(404, $response->getStatusCode());
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertFalse($body['success']);
        $this->assertSame('aiAltText.error.notFound', $body['errorKey']);
    }

    #[Test]
    public function rejectsAFileThatIsNotAnImage(): void
    {
        $response = $this->buildController()->generateAction(
            $this->requestWith(['recordUid' => 2, 'recordTable' => 'sys_file_metadata'])
        );

        $this->assertSame(400, $response->getStatusCode());
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertFalse($body['success']);
        $this->assertSame('aiAltText.error.notAnImage', $body['errorKey']);
    }

    #[Test]
    public function deniesAccessWhenNoBackendUserIsAuthenticated(): void
    {
        unset($GLOBALS['BE_USER']);

        $response = $this->buildController()->generateAction(
            $this->requestWith(['recordUid' => 1, 'recordTable' => 'sys_file_metadata'])
        );

        $this->assertSame(403, $response->getStatusCode());
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertFalse($body['success']);
    }

    #[Test]
    public function deniesAccessWhenTheUserMayNotModifyTheTable(): void
    {
        // be_user 3 is in a group without any tables_modify entry.
        $this->setUpBackendUser(3);

        $response = $this->buildController()->generateAction(
            $this->requestWith(['recordUid' => 1, 'recordTable' => 'sys_file_metadata'])
        );

        $this->assertSame(403, $response->getStatusCode());
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertFalse($body['success']);
        $this->assertSame('aiAltText.error.accessDenied', $body['errorKey']);
    }

    #[Test]
    public function deniesAccessWhenTheUserMayNotOpenTheAccessibilityModule(): void
    {
        // be_user 5 may edit the record like be_user 2, but its group lacks the module.
        $this->setUpBackendUser(5);

        $response = $this->buildController()->generateAction(
            $this->requestWith(['recordUid' => 1, 'recordTable' => 'sys_file_reference'])
        );

        $this->assertSame(403, $response->getStatusCode());
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertFalse($body['success']);
        $this->assertSame('aiAltText.error.accessDenied', $body['errorKey']);
    }

    #[Test]
    public function grantsANonAdminAccessToARecordOnAPageItCanReach(): void
    {
        $this->setUpBackendUser(2);

        $response = $this->buildController()->generateAction(
            // Reference uid 1 sits on page 1, which grants perms_everybody = 31.
            $this->requestWith(['recordUid' => 1, 'recordTable' => 'sys_file_reference'])
        );

        $this->assertSame(200, $response->getStatusCode());
    }

    #[Test]
    public function deniesAccessToARecordOnAPageTheUserCannotReach(): void
    {
        $this->setUpBackendUser(2);

        $response = $this->buildController()->generateAction(
            // Reference uid 3 sits on page 2, which grants nothing to be_user 2.
            $this->requestWith(['recordUid' => 3, 'recordTable' => 'sys_file_reference'])
        );

        $this->assertSame(403, $response->getStatusCode());
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('aiAltText.error.accessDenied', $body['errorKey']);
    }

    /**
     * The core does not check the file when a reference is saved, so an editor could store a reference to any file
     * uid and have it described.
     */
    #[Test]
    public function deniesAStoredReferenceToAFileTheUserMayNotRead(): void
    {
        $this->setUpBackendUser(2);
        $this->evaluateStoragePermissions();

        $response = $this->buildController('A description.')->generateAction(
            $this->requestWith(['recordUid' => 1, 'recordTable' => 'sys_file_reference'])
        );

        $this->assertSame(403, $response->getStatusCode());
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('aiAltText.error.accessDenied', $body['errorKey']);
    }

    #[Test]
    public function deniesAStoredReferenceToAFileOutsideTheUsersFileMountsOnAPageTheUserCannotReach(): void
    {
        $this->setUpBackendUser(2);
        $this->evaluateStoragePermissions();

        $response = $this->buildController()->generateAction(
            // Reference uid 3 sits on page 2, which grants nothing to be_user 2.
            $this->requestWith(['recordUid' => 3, 'recordTable' => 'sys_file_reference'])
        );

        $this->assertSame(403, $response->getStatusCode());
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('aiAltText.error.accessDenied', $body['errorKey']);
    }

    #[Test]
    public function deniesAccessToARecordInALanguageTheUserMayNotEdit(): void
    {
        // be_user 4 is limited to allowed_languages = "0".
        $this->setUpBackendUser(4);

        $response = $this->buildController()->generateAction(
            // Reference uid 2 has sys_language_uid = 1.
            $this->requestWith(['recordUid' => 2, 'recordTable' => 'sys_file_reference'])
        );

        $this->assertSame(403, $response->getStatusCode());
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('aiAltText.error.accessDenied', $body['errorKey']);
    }

    #[Test]
    public function deniesAccessToAFileOutsideTheUsersFileMounts(): void
    {
        $this->setUpBackendUser(2);
        // sys_file_metadata carries no page context, so file mounts are the only
        // boundary left for it. Functional tests do not run the backend request
        // middleware that would normally switch this on for non-admins.
        $this->evaluateStoragePermissions();

        $response = $this->buildController()->generateAction(
            $this->requestWith(['recordUid' => 1, 'recordTable' => 'sys_file_metadata'])
        );

        $this->assertSame(403, $response->getStatusCode());
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('aiAltText.error.accessDenied', $body['errorKey']);
    }

    #[Test]
    public function doesNotFindDeletedRecords(): void
    {
        $response = $this->buildController()->generateAction(
            // Reference uid 4 is flagged deleted.
            $this->requestWith(['recordUid' => 4, 'recordTable' => 'sys_file_reference'])
        );

        $this->assertSame(404, $response->getStatusCode());
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('aiAltText.error.notFound', $body['errorKey']);
    }

    /**
     * Editors legitimately maintain alt text on hidden records, so tightening
     * the query for deleted rows must not reintroduce frontend visibility
     * restrictions.
     */
    #[Test]
    public function stillFindsHiddenRecords(): void
    {
        $response = $this->buildController()->generateAction(
            // Reference uid 5 is flagged hidden.
            $this->requestWith(['recordUid' => 5, 'recordTable' => 'sys_file_reference'])
        );

        $this->assertSame(200, $response->getStatusCode());
    }

    #[Test]
    public function passesTheDefaultBitvAlignedPromptToTheVisionProvider(): void
    {
        $response = $this->buildController(
            configureProvider: function (VisionProviderInterface&MockObject $provider): void {
                $provider->expects(self::once())
                    ->method('describeImage')
                    ->with(self::anything(), 'image/jpeg', self::stringContains('BITV 2.0'))
                    ->willReturn(new ImageDescriptionResult('A generated description.', 'fake', 'fake-model', 1));
            }
        )->generateAction(
            $this->requestWith(['recordUid' => 1, 'recordTable' => 'sys_file_metadata'])
        );

        $this->assertSame(200, $response->getStatusCode());
    }

    #[Test]
    public function passesALanguageInstructionResolvedFromTheReferencesPageToTheVisionProvider(): void
    {
        $this->writeTestSiteConfiguration();

        $response = $this->buildController(
            configureProvider: function (VisionProviderInterface&MockObject $provider): void {
                $provider->expects(self::once())
                    ->method('describeImage')
                    ->with(self::anything(), 'image/jpeg', self::stringContains('ISO 639-1 code "de"'))
                    ->willReturn(new ImageDescriptionResult('Eine Beschreibung.', 'fake', 'fake-model', 1));
            }
        )->generateAction(
            // uid 2 is the sys_language_uid=1 reference on pid 1, see AiAltTextControllerScenario.csv.
            $this->requestWith(['recordUid' => 2, 'recordTable' => 'sys_file_reference'])
        );

        $this->assertSame(200, $response->getStatusCode());
    }

    /**
     * The providers embed the third party's raw response in their exception
     * messages -- useful in a log, wrong in a backend notification, where it
     * shows editors another system's internals and can carry request IDs or
     * organisation data.
     */
    #[Test]
    public function doesNotLeakTheProvidersRawResponseToTheClient(): void
    {
        $rawApiBody = '{"error":{"message":"rate limited","request_id":"req_secret_123"}}';

        $failure = new \RuntimeException('OpenAI API returned HTTP 429: ' . $rawApiBody, 1797253407);
        $response = $this->buildController(
            configureProvider: function (VisionProviderInterface&MockObject $provider) use ($failure): void {
                $provider->method('describeImage')->willThrowException($failure);
            }
        )->generateAction($this->requestWith(['recordUid' => 1, 'recordTable' => 'sys_file_metadata']));

        $this->assertSame(500, $response->getStatusCode());

        $body = (string)$response->getBody();
        $this->assertStringNotContainsString('req_secret_123', $body);
        $this->assertStringNotContainsString('rate limited', $body);
        $this->assertStringContainsString((string)$failure->getCode(), $body);
    }

    /**
     * An unsaved reference has no UID to look up, so the log has to carry the
     * page and language the request came with for support to retrace it.
     */
    #[Test]
    public function logsThePageAndLanguageOfAFailedGeneration(): void
    {
        /** @var LoggerInterface&MockObject $logger */
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('error')
            ->with('Alt text generation failed.', $this->callback(
                static fn(array $context): bool => $context['recordUid'] === 0
                    && $context['fileUid'] === 1
                    && $context['pid'] === 1
                    && $context['languageUid'] === 1
            ));

        $this->buildController(
            configureProvider: function (VisionProviderInterface&MockObject $provider): void {
                $provider->method('describeImage')->willThrowException(new \RuntimeException('down', 1797253408));
            },
            logger: $logger,
        )->generateAction(
            $this->requestWith(['recordTable' => 'sys_file_reference', 'fileUid' => 1, 'pid' => 1, 'languageUid' => 1])
        );
    }

    /**
     * The controller is resolved from the container by the AJAX route, so a
     * constructor argument the container cannot autowire would only surface at
     * runtime -- the tests above build it by hand.
     */
    #[Test]
    public function isResolvableFromTheContainer(): void
    {
        $this->assertInstanceOf(AiAltTextController::class, $this->get(AiAltTextController::class));
    }
}
