<?php

/**
 * FourEyesSettingTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-nothing-is-written-until-a-person-has-checked-it-req-rrs-002-carried-from-filinq-req-rwb-02
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Files\Service\FileSettingRules;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use OCA\OpenRegister\Service\Settings\RedactionSettingsReader;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The four-eyes setting is off unless an administrator stored `true`, and a save that does not name it keeps it.
 */
#[CoversClass(\OCA\OpenRegister\Service\Settings\FileSettingsHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\ReviewDefaultSetting::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\OpenAnonymiserPasswordStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\AnonymisationSettingsForm::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\OfficialsSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\PersonRegisterSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ArchiveBounds::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\AnonymisationSettingsNormaliser::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\EntityPatternSetSetting::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\ExtractionCeiling::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\CapacityPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\FileSettingRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Settings\UploadSettingsValues::class)]
final class FourEyesSettingTest extends TestCase {

	/**
	 * A handler over the given stored anonymisation settings, recording what a save stores.
	 *
	 * @param array<string, mixed>|null $anonymisation The stored `anonymisation` block; null stores nothing.
	 * @param string|null               $saved         Receives the JSON a save stores.
	 *
	 * @return FileSettingsHandler
	 */
	private function handler(?array $anonymisation, ?string &$saved = null): FileSettingsHandler {
		$stored = '';
		if ($anonymisation !== null) {
			$stored = (string) json_encode(['anonymisation' => $anonymisation]);
		}

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($stored): string {
				if ($key === 'fileManagement') {
					return $stored;
				}

				return $default;
			}
		);
		$appConfig->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$saved): bool {
				if ($key === 'fileManagement') {
					$saved = $value;
				}

				return true;
			}
		);

		return new FileSettingsHandler($appConfig, rules: new FileSettingRules());
	}//end handler()

	/**
	 * A handler over the given stored anonymisation settings, recording what a save stores.
	 *
	 * @param array<string, mixed>|null $anonymisation The stored `anonymisation` block; null stores nothing.
	 * @param string|null               $saved         Receives the JSON a save stores.
	 *
	 * @return FileSettingsHandler
	 */
	private function reader(?array $anonymisation, ?string &$saved = null): RedactionSettingsReader {
		$stored = '';
		if ($anonymisation !== null) {
			$stored = (string) json_encode(['anonymisation' => $anonymisation]);
		}

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($stored): string {
				if ($key === 'fileManagement') {
					return $stored;
				}

				return $default;
			}
		);
		$appConfig->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$saved): bool {
				if ($key === 'fileManagement') {
					$saved = $value;
				}

				return true;
			}
		);

		return new RedactionSettingsReader($appConfig, rules: new FileSettingRules());
	}//end reader()

	public function testOnlyTrueSwitchesFourEyesOn(): void {
		$this->assertFalse($this->reader(anonymisation: null)->fourEyes());
		$this->assertFalse($this->reader(anonymisation: ['fourEyes' => 'true'])->fourEyes());
		$this->assertFalse($this->reader(anonymisation: ['fourEyes' => 1])->fourEyes());
		$this->assertFalse($this->reader(anonymisation: ['fourEyes' => false])->fourEyes());
		$this->assertTrue($this->reader(anonymisation: ['fourEyes' => true])->fourEyes());
	}//end testOnlyTrueSwitchesFourEyesOn()

	public function testASaveThatDoesNotNameFourEyesKeepsIt(): void {
		$saved = null;
		$this->handler(anonymisation: ['fourEyes' => true, 'confidenceThreshold' => 0.5], saved: $saved)
			->updateFileSettingsOnly(fileData: ['anonymisation' => ['confidenceThreshold' => 0.7]]);

		$this->assertIsString($saved);
		$this->assertTrue(json_decode($saved, true)['anonymisation']['fourEyes']);
	}//end testASaveThatDoesNotNameFourEyesKeepsIt()

	public function testASubmittedFourEyesIsStoredAsABoolean(): void {
		$saved = null;
		$this->handler(anonymisation: null, saved: $saved)
			->updateFileSettingsOnly(fileData: ['anonymisation' => ['fourEyes' => 'yes', 'confidenceThreshold' => 0.5]]);

		$this->assertIsString($saved);
		$this->assertFalse(json_decode($saved, true)['anonymisation']['fourEyes']);
	}//end testASubmittedFourEyesIsStoredAsABoolean()
}//end class
