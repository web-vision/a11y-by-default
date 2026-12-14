<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\FormEngine;

use TYPO3\CMS\Backend\Form\NodeFactory;
use TYPO3\CMS\Backend\Form\NodeInterface;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

trait FormEngineTestTrait
{
    private function importScenario(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/ImageCheck/Database/PageReportScenario.csv');
        $path = Environment::getConfigPath() . '/sites/testing/config.yaml';
        GeneralUtility::mkdir_deep(dirname($path));
        GeneralUtility::writeFile($path, (string)file_get_contents(__DIR__ . '/../Fixtures/ImageCheck/Sites/testing/config.yaml'), true);
    }

    private function signIn(int $uid): void
    {
        $this->setUpBackendUser($uid);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($GLOBALS['BE_USER']);
    }

    private function request(): ServerRequest
    {
        // The tab menu and the view factory look up the backend template paths through the route.
        return (new ServerRequest('https://example.com/typo3/record/edit'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', new Route('/record/edit', ['packageName' => 'typo3/cms-backend']));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function createNode(array $data): NodeInterface
    {
        return GeneralUtility::makeInstance(NodeFactory::class)->create($data);
    }
}
