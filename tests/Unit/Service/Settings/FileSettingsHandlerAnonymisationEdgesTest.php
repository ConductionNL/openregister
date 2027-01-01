<?php

/**
 * FileSettingsHandler: review flags read as booleans, a refused pattern set, and the stored pattern sets kept.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Exception\UnknownPatternSetException;
use OCA\OpenRegister\Files\Service\FileSettingRules;
use OCA\OpenRegister\Service\Settings\EntityPatternSetSetting;
use OCA\OpenRegister\Service\Settings\AnonymisationSettingsForm;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Settings\FileSettingsHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\ReviewDefaultSetting::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\OpenAnonymiserPasswordStore::class)]
#[CoversClass(\OCA\OpenRegister\Service\Settings\AnonymisationSettingsForm::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\EntityPatternSetSetting::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\CapacityPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\OfficialsSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\PersonRegisterSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\AnonymisationSettingsNormaliser::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\ExtractionCeiling::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ArchiveBounds::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\JurisdictionPatternSets::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\FileSettingRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Settings\UploadSettingsValues::class)]
final class FileSettingsHandlerAnonymisationEdgesTest extends TestCase {

	/**
	 * Invoke a private method.
	 *
	 * @param FileSettingsHandler $handler The handler
	 * @param string              $method  The method
	 * @param array               $args    The arguments
	 *
	 * @return mixed
	 */
	private function call(FileSettingsHandler $handler, string $method, array $args): mixed {
		return (new \ReflectionMethod(FileSettingsHandler::class, $method))->invokeArgs($handler, $args);
	}//end call()

	/**
	 * Stored review and four-eyes flags read as strict booleans, the retention normalised.
	 *
	 * @return void
	 */
	public function testStoredFlagsReadAsBooleans(): void {
		$settings = (new AnonymisationSettingsForm(rules: new FileSettingRules(), stored: []))->readableAnonymisation(
			stored: [FileSettingsHandler::REQUIRE_REVIEW_KEY => 'yes', 'fourEyes' => true, 'originalRetention' => 'forever-ish']
		);

		$this->assertFalse($settings[FileSettingsHandler::REQUIRE_REVIEW_KEY]);
		$this->assertTrue($settings['fourEyes']);
		$this->assertSame(FileSettingsHandler::normaliseRetention('forever-ish'), $settings['originalRetention']);
	}//end testStoredFlagsReadAsBooleans()

	/**
	 * A save without pattern sets keeps the stored list.
	 *
	 * @return void
	 */
	public function testAStoredPatternSetListIsKept(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn(json_encode([EntityPatternSetSetting::SETTINGS_KEY => ['nl']]));

		$this->assertSame(['nl'], $this->call(new FileSettingsHandler($appConfig, rules: new FileSettingRules()), 'submittedPatternSets', [[]]));
	}//end testAStoredPatternSetListIsKept()

	/**
	 * A submitted pattern set list is part of the settings to store.
	 *
	 * @return void
	 */
	public function testASubmittedPatternSetListIsStored(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');

		$config = $this->call(new FileSettingsHandler($appConfig, rules: new FileSettingRules()), 'submittedFileSettings', [[EntityPatternSetSetting::SETTINGS_KEY => [' NL ']]]);

		$this->assertSame(['nl'], $config[EntityPatternSetSetting::SETTINGS_KEY]);
	}//end testASubmittedPatternSetListIsStored()

	/**
	 * A pattern set list that is no list is refused as such, not wrapped as a storage failure.
	 *
	 * @return void
	 */
	public function testARefusedPatternSetIsRethrown(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');
		$appConfig->expects($this->never())->method('setValueString');

		$this->expectException(UnknownPatternSetException::class);
		$this->expectExceptionMessage(EntityPatternSetSetting::SETTINGS_KEY . ' must be a list of pattern set codes.');
		(new FileSettingsHandler($appConfig, rules: new FileSettingRules()))->updateFileSettingsOnly([EntityPatternSetSetting::SETTINGS_KEY => 'nl']);
	}//end testARefusedPatternSetIsRethrown()
}//end class
