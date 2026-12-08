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

namespace Mediadreams\MdSaml\Tests\Unit\Configuration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Static checks for Configuration/Sets/MdSamlBase/settings.definitions.yaml,
 * which makes the settings editable in the backend module "Settings".
 *
 * The definitions duplicate the defaults of settings.yaml, so both files must
 * be kept in sync. Whether TYPO3 actually accepts the definitions is covered by
 * Tests/Functional/Configuration/SettingsDefinitionsTest.php.
 */
#[CoversNothing]
final class SettingsDefinitionsTest extends UnitTestCase
{
    private const SET_PATH = __DIR__ . '/../../../Configuration/Sets/MdSamlBase/';

    /**
     * Setting types available in TYPO3 v13.4 and v14.3.
     */
    private const SUPPORTED_TYPES = ['string', 'text', 'int', 'number', 'bool', 'color', 'stringlist'];

    /**
     * @return array<string, mixed>
     */
    private static function definitions(): array
    {
        $definitions = Yaml::parseFile(self::SET_PATH . 'settings.definitions.yaml');
        self::assertIsArray($definitions);

        return $definitions;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function settingDefinitions(): array
    {
        $settings = self::definitions()['settings'] ?? null;
        self::assertIsArray($settings);

        return $settings;
    }

    /**
     * Default settings of the set, flattened to dot notation like the keys
     * in settings.definitions.yaml.
     *
     * @return array<string, mixed>
     */
    private function flatDefaultSettings(): array
    {
        $settings = Yaml::parseFile(self::SET_PATH . 'settings.yaml');
        self::assertIsArray($settings);

        return self::flatten($settings);
    }

    /**
     * @param array<mixed> $array
     * @return array<string, mixed>
     */
    private static function flatten(array $array, string $prefix = ''): array
    {
        $result = [];
        foreach ($array as $key => $value) {
            $path = $prefix . $key;
            if (is_array($value) && $value !== []) {
                $result = [...$result, ...self::flatten($value, $path . '.')];
            } else {
                $result[$path] = $value;
            }
        }

        return $result;
    }

    /**
     * @return array<string, array{string}>
     */
    public static function definedSettingKeysDataProvider(): array
    {
        $keys = [];
        foreach (array_keys(self::settingDefinitions()) as $key) {
            $keys[$key] = [$key];
        }

        return $keys;
    }

    #[Test]
    public function definitionsFileContainsCategoriesAndSettings(): void
    {
        $definitions = self::definitions();

        self::assertSame(['categories', 'settings'], array_keys($definitions));
        self::assertNotEmpty($definitions['categories']);
        self::assertNotEmpty($definitions['settings']);
    }

    #[Test]
    #[DataProvider('definedSettingKeysDataProvider')]
    public function definedSettingExistsInSettingsYamlWithSameDefault(string $key): void
    {
        $defaults = $this->flatDefaultSettings();

        self::assertArrayHasKey($key, $defaults, 'Setting is not part of settings.yaml');
        self::assertSame($defaults[$key], self::settingDefinitions()[$key]['default'] ?? null);
    }

    #[Test]
    #[DataProvider('definedSettingKeysDataProvider')]
    public function definedSettingHasLabelSupportedTypeAndKnownCategory(string $key): void
    {
        $definition = self::settingDefinitions()[$key];
        $categories = self::definitions()['categories'];

        self::assertStringStartsWith('md_saml.', $key);
        self::assertIsString($definition['label'] ?? null);
        self::assertNotSame('', $definition['label']);
        self::assertContains($definition['type'] ?? null, self::SUPPORTED_TYPES);
        self::assertArrayHasKey($definition['category'] ?? '', $categories);
    }

    #[Test]
    #[DataProvider('definedSettingKeysDataProvider')]
    public function defaultValueMatchesSettingType(string $key): void
    {
        $definition = self::settingDefinitions()[$key];

        match ($definition['type']) {
            'bool' => self::assertIsBool($definition['default']),
            'int' => self::assertIsInt($definition['default']),
            'string', 'text', 'color' => self::assertIsString($definition['default']),
            default => self::assertArrayHasKey('default', $definition),
        };
    }

    #[Test]
    public function everyCategoryHasALabelAndAKnownParent(): void
    {
        $categories = self::definitions()['categories'];

        foreach ($categories as $identifier => $category) {
            self::assertIsString($category['label'] ?? null, $identifier . ' has no label');
            if (isset($category['parent'])) {
                self::assertArrayHasKey($category['parent'], $categories, $identifier . ' has an unknown parent');
            }
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function intentionallyUndefinedSettingKeysDataProvider(): array
    {
        return [
            // Secret: keep it out of the backend form
            'private key' => ['md_saml.saml.sp.privateKey'],
            // Always overridden by `mdsamlSpBaseUrl` in SettingsService
            'saml base url' => ['md_saml.saml.baseurl'],
            // Always overridden by the be_users / fe_users values in SettingsService
            'generic SP entity ID' => ['md_saml.saml.sp.entityId'],
            'generic SP ACS URL' => ['md_saml.saml.sp.assertionConsumerService.url'],
        ];
    }

    #[Test]
    #[DataProvider('intentionallyUndefinedSettingKeysDataProvider')]
    public function settingIsIntentionallyNotEditableInBackend(string $key): void
    {
        self::assertArrayNotHasKey($key, self::settingDefinitions());
    }
}
