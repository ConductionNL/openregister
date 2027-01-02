<?php

/**
 * Configuration's file settings ask Files' rules through their port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Kernel
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel;

use LogicException;
use OCA\OpenRegister\Exception\UnknownPatternSetException;
use OCA\OpenRegister\Kernel\Contracts\Files\FileSettingRulesInterface;
use OCA\OpenRegister\Service\File\ArchiveBounds;
use OCA\OpenRegister\Service\Settings\EntityPatternSetSetting;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use OCA\OpenRegister\Service\Settings\RedactionSettingsReader;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;
use RuntimeException;

/**
 * FileSettingsHandler and EntityPatternSetSetting take the port, ask it, and name no Files class.
 */
#[CoversClass(\OCA\OpenRegister\Service\Settings\FileSettingsHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\ReviewDefaultSetting::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\OpenAnonymiserPasswordStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\AnonymisationSettingsForm::class)]
#[CoversClass(\OCA\OpenRegister\Service\Settings\EntityPatternSetSetting::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\ExtractionCeiling::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\CapacityPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\OfficialsSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\PersonRegisterSource::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Settings\UploadSettingsValues::class)]
final class FileSettingRulesCallersTest extends TestCase {

	public function testTheArchiveKeyIsTheKeyTheArchiveBoundsAreReadFrom(): void {
		$this->assertSame('archive', FileSettingsHandler::ARCHIVE_KEY);
		$this->assertSame(ArchiveBounds::SETTINGS_KEY, FileSettingsHandler::ARCHIVE_KEY);
	}

	public function testBothTakeThePortFromTheContainer(): void {
		foreach ([FileSettingsHandler::class, EntityPatternSetSetting::class] as $class) {
			$types = [];
			foreach ((new ReflectionClass($class))->getConstructor()->getParameters() as $parameter) {
				$type = $parameter->getType();
				$this->assertInstanceOf(ReflectionNamedType::class, $type);
				$types[$parameter->getName()] = $type->getName();
			}

			$this->assertSame(FileSettingRulesInterface::class, $types['rules'], $class);
		}
	}

	public function testNeitherNamesAFilesClass(): void {
		foreach (['lib/Service/Settings/FileSettingsHandler.php', 'lib/Service/Settings/EntityPatternSetSetting.php'] as $file) {
			$source = (string) file_get_contents(dirname(__DIR__, 3) . '/' . $file);
			$this->assertStringNotContainsString('MaskForm::', $source, $file);
			$this->assertStringNotContainsString('ArchiveBounds', $source, $file);
			$this->assertStringNotContainsString('JurisdictionPatternSets', $source, $file);
		}
	}

	public function testTheDefaultsAndTheStoredSettingsTakeTheArchiveBoundsFromThePort(): void {
		$rules = $this->createMock(FileSettingRulesInterface::class);
		$rules->method('archiveDefaults')->willReturn(['maxMembers' => 1]);
		$rules->expects($this->once())->method('archiveBounds')->with(['archive' => ['maxMembers' => 3]])->willReturn(['maxMembers' => 3, 'maxDepth' => 9]);
		$rules->method('patternSetCodes')->willReturn([]);

		$empty = new FileSettingsHandler(appConfig: $this->appConfig(stored: ''), rules: $rules);
		$this->assertSame(['maxMembers' => 1], $empty->getFileSettingsOnly()['archive']);

		$stored = new FileSettingsHandler(appConfig: $this->appConfig(stored: '{"archive":{"maxMembers":3}}'), rules: $rules);
		$this->assertSame(['maxMembers' => 3, 'maxDepth' => 9], $stored->getFileSettingsOnly()['archive']);
	}

	public function testTheMaskFormsAreNormalisedByThePort(): void {
		$rules = $this->createMock(FileSettingRulesInterface::class);
		$rules->expects($this->once())->method('normaliseMaskForms')->with(['person' => 'first'])->willReturn(['PERSON' => ['form' => 'first', 'n' => 1]]);

		$reader = new RedactionSettingsReader(appConfig: $this->appConfig(stored: '{"anonymisation":{"maskForms":{"person":"first"}}}'), rules: $rules);

		$this->assertSame(['PERSON' => ['form' => 'first', 'n' => 1]], $reader->maskForms());
	}

	public function testThePatternSetsAreCheckedByThePort(): void {
		$rules = $this->createMock(FileSettingRulesInterface::class);
		$rules->method('patternSetCodes')->willReturn(['nl', 'de']);
		$rules->method('unknownPatternSets')->willReturnCallback(fn (array $codes) => array_values(array_diff($codes, ['nl', 'de'])));
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturn('DE');
		$setting = new EntityPatternSetSetting(config: $config, rules: $rules);

		$this->assertSame(['de'], $setting->defaultCodes());
		$this->assertSame(['nl'], $setting->submitted(codes: [' NL ', 'nl']));
		$this->expectException(UnknownPatternSetException::class);
		$this->expectExceptionMessage('Unknown pattern set: zz. Known: nl, de.');
		$setting->submitted(codes: ['zz']);
	}

	public function testWithoutThePortTheyRefuseToGuess(): void {
		$handler = new FileSettingsHandler(appConfig: $this->appConfig(stored: '{"anonymisation":{"maskForms":{"person":"first"}}}'));
		try {
			$handler->getFileSettingsOnly();
			$this->fail('A read without the rules answered.');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString('FileSettingRulesInterface', $e->getMessage());
		}

		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturn('NL');
		$this->expectException(LogicException::class);
		(new EntityPatternSetSetting(config: $config))->defaultCodes();
	}

	private function appConfig(string $stored): IAppConfig {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = '') => ($key === 'fileManagement' ? $stored : $default)
		);

		return $appConfig;
	}
}
