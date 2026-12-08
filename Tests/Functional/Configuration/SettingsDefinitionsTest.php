<?php

declare(strict_types=1);

/*
 * This file is part of the Extension "md_saml" for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * (c) 2022 Christoph Daecke <typo3@mediadreams.org>
 */

namespace Mediadreams\MdSaml\Tests\Functional\Configuration;

use Mediadreams\MdSaml\Service\SettingsService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Site\Set\SetRegistry;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Site\SiteSettingsService;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Covers the integration of Configuration/Sets/MdSamlBase/settings.definitions.yaml
 * with TYPO3's settings handling and the backend module "Settings".
 *
 * The site fixture uses a settings.yaml as the backend module writes it:
 * defined settings as flat keys, settings without definition as legacy tree.
 */
#[CoversClass(SettingsService::class)]
final class SettingsDefinitionsTest extends FunctionalTestCase
{
    private const SET_NAME = 'mediadreams/md_saml';

    private const SITE_IDENTIFIER = 'md-saml-settings-editor';

    protected array $testExtensionsToLoad = ['mediadreams/md_saml'];

    protected array $pathsToLinkInTestInstance = [
        // Link the whole folder, see SamlMiddlewareTest for the reason.
        'typo3conf/ext/md_saml/Tests/Functional/Configuration/Fixtures/Sites' => 'typo3conf/sites',
    ];

    /**
     * @var array<string, mixed>
     */
    private array $serverBackup;

    protected function setUp(): void
    {
        parent::setUp();

        $this->serverBackup = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->serverBackup;
        GeneralUtility::flushInternalRuntimeCaches();

        parent::tearDown();
    }

    #[Test]
    public function setIsValidAndProvidesAllSettingDefinitions(): void
    {
        $setRegistry = $this->get(SetRegistry::class);

        self::assertArrayNotHasKey(self::SET_NAME, $setRegistry->getInvalidSets());

        $set = $setRegistry->getSet(self::SET_NAME);
        self::assertNotNull($set);

        $definitionsFile = Yaml::parseFile(
            __DIR__ . '/../../../Configuration/Sets/MdSamlBase/settings.definitions.yaml'
        );
        $definedKeys = array_map(static fn($definition): string => $definition->key, $set->settingsDefinitions);
        self::assertEqualsCanonicalizing(array_keys($definitionsFile['settings']), $definedKeys);
    }

    #[Test]
    public function settingsServiceResolvesSettingsWrittenByBackendModule(): void
    {
        // SettingsService resolves the site via GeneralUtility::getIndpEnv('TYPO3_REQUEST_URL')
        $_SERVER['HTTPS'] = 'on';
        $_SERVER['HTTP_HOST'] = 'settings-editor.local';
        $_SERVER['SERVER_PORT'] = '443';
        $_SERVER['REQUEST_URI'] = '/typo3/index.php';
        GeneralUtility::flushInternalRuntimeCaches();

        $settings = $this->get(SettingsService::class)->getSettings('BE');

        // Flat keys written by the backend module
        self::assertTrue($settings['saml']['debug']);
        self::assertSame('https://idp.example.com/entity', $settings['saml']['idp']['entityId']);
        self::assertSame('mail', $settings['be_users']['transformationArr']['username']);
        self::assertSame(
            'https://settings-editor.local/typo3/index.php?loginProvider=1648123062&mdsamlmetadata',
            $settings['saml']['sp']['entityId']
        );

        // Defaults of the set
        self::assertTrue($settings['saml']['strict']);
        self::assertTrue($settings['be_users']['createIfNotExist']);
        self::assertSame(
            'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress',
            $settings['be_users']['transformationArr']['email']
        );

        // Settings without definition from the legacy tree
        self::assertSame(3, $settings['be_users']['databaseDefaults']['usergroup']);
        self::assertSame('de', $settings['be_users']['databaseDefaults']['lang']);
        self::assertSame(
            'http://schemas.microsoft.com/ws/2008/06/identity/claims/primarysid',
            $settings['be_users']['transformationArr']['md_saml_identity']
        );
        self::assertSame('SP MdSaml', $settings['saml']['sp']['attributeConsumingService']['serviceName']);
    }

    #[Test]
    public function savingUnchangedBackendFormDoesNotChangeSettings(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier(self::SITE_IDENTIFIER);
        $siteSettingsService = $this->get(SiteSettingsService::class);

        // The backend module submits the current value of every defined setting.
        // The site only depends on the md_saml set, so these are all md_saml settings.
        $currentSettings = $siteSettingsService->getUncachedSettings($site);
        $formData = [];
        foreach ($siteSettingsService->getDefinitions($site) as $definition) {
            $formData[$definition->key] = $currentSettings->get($definition->key);
        }

        self::assertNotEmpty($formData);

        $newSettings = $siteSettingsService->createSettingsFromFormData($site, $formData);
        $diff = $siteSettingsService->computeSettingsDiff($site, $newSettings);

        self::assertSame([], $diff->changes);
        self::assertSame([], $diff->deletions);
    }
}
