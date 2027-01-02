<?php

/**
 * The persons register, its boost and the place register settings (REQ-DKP-003):
 * a source without a purpose is refused, a saved register is read back, a save
 * that does not name them keeps them, and the default boost.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/person-aware-detection/spec.md#requirement-a-person-detection-is-checked-against-the-organisations-own-registers-before-it-is-proposed-req-dkp-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Files\Service\FileSettingRules;
use OCA\OpenRegister\Exception\PersonRegisterPurposeMissingException;
use OCA\OpenRegister\Kernel\Contracts\CapacityPolicy;
use OCA\OpenRegister\Service\Anonymisation\OfficialsSource;
use OCA\OpenRegister\Service\Anonymisation\PersonRegisterSource;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use OCA\OpenRegister\Service\Settings\RedactionSettingsReader;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The person register settings.
 */
#[CoversClass(FileSettingsHandler::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Settings\ReviewDefaultSetting::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Settings\OpenAnonymiserPasswordStore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Settings\AnonymisationSettingsForm::class)]
#[CoversClass(PersonRegisterSource::class)]
#[UsesClass(CapacityPolicy::class)]
#[UsesClass(OfficialsSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ArchiveBounds::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\AnonymisationSettingsNormaliser::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\EntityPatternSetSetting::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\FileSettingRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\ExtractionCeiling::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Settings\UploadSettingsValues::class)]
class PersonRegisterSettingTest extends TestCase {

	private IAppConfig&MockObject $appConfig;

	private string $stored = '';

	protected function setUp(): void {
		$this->stored = '';
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($key === 'fileManagement' && $this->stored !== '' ? $this->stored : $default)
		);
		$this->appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				if ($key === 'fileManagement') {
					$this->stored = $value;
				}

				return true;
			}
		);
	}//end setUp()

	/**
	 * A persons register named without a purpose is refused and nothing is stored.
	 *
	 * @return void
	 */
	public function testASourceWithoutAPurposeIsRefused(): void {
		$handler = new FileSettingsHandler($this->appConfig, rules: new FileSettingRules());

		try {
			$handler->updateFileSettingsOnly(
				['anonymisation' => ['personRegister' => ['type' => 'schema', 'register' => 'brp', 'schema' => 'personen', 'purpose' => '  ']]]
			);
			$this->fail('A persons register without a purpose was accepted');
		} catch (PersonRegisterPurposeMissingException $e) {
			$this->assertStringContainsString('anonymisation.personRegister needs a purpose', $e->getMessage());
		}

		$this->assertSame('', $this->stored);
		$this->assertNull($this->reader()->personRegister());
	}//end testASourceWithoutAPurposeIsRefused()

	/**
	 * A saved register, boost and place register are read back normalised.
	 *
	 * @return void
	 */
	public function testASavedRegisterIsReadBack(): void {
		$handler = new FileSettingsHandler($this->appConfig, rules: new FileSettingRules());

		$handler->updateFileSettingsOnly(
			[
				'anonymisation' => [
					'personRegister' => ['type' => 'contacts', 'addressBook' => ' inwoners ', 'purpose' => 'Woo-verzoek anonimiseren'],
					'personRegisterBoost' => 0.3,
					'placeRegister' => ['type' => 'schema', 'register' => 'bag', 'schema' => 'straten', 'nameProperty' => 'straatnaam'],
				],
			]
		);

		$this->assertSame(
			['type' => 'contacts', 'addressBook' => 'inwoners', 'purpose' => 'Woo-verzoek anonimiseren'],
			$this->reader()->personRegister()
		);
		$this->assertSame(0.3, $this->reader()->personRegisterBoost());
		$this->assertSame(
			['type' => 'schema', 'register' => 'bag', 'schema' => 'straten', 'nameProperty' => 'straatnaam'],
			$this->reader()->placeRegister()
		);
		$anonymisation = $handler->getFileSettingsOnly()['anonymisation'];
		$this->assertSame('inwoners', $anonymisation['personRegister']['addressBook']);
		$this->assertSame(0.3, $anonymisation['personRegisterBoost']);
	}//end testASavedRegisterIsReadBack()

	/**
	 * A save that does not name the registers keeps the stored ones.
	 *
	 * @return void
	 */
	public function testASaveWithoutTheRegistersKeepsThem(): void {
		$handler = new FileSettingsHandler($this->appConfig, rules: new FileSettingRules());
		$handler->updateFileSettingsOnly(
			['anonymisation' => ['personRegister' => ['type' => 'schema', 'register' => 'brp', 'schema' => 'personen', 'purpose' => 'anonimiseren'], 'personRegisterBoost' => 0.1]]
		);

		$handler->updateFileSettingsOnly(['anonymisation' => ['confidenceThreshold' => 0.7]]);

		$this->assertSame(
			['type' => 'schema', 'register' => 'brp', 'schema' => 'personen', 'nameProperty' => 'name', 'purpose' => 'anonimiseren'],
			$this->reader()->personRegister()
		);
		$this->assertSame(0.1, $this->reader()->personRegisterBoost());
		$this->assertNull($this->reader()->placeRegister());
	}//end testASaveWithoutTheRegistersKeepsThem()

	/**
	 * Without a stored register: none, and the boost is the shipped 0.2; an out-of-range boost is the default.
	 *
	 * @return void
	 */
	public function testTheDefaults(): void {
		$handler = new FileSettingsHandler($this->appConfig, rules: new FileSettingRules());

		$this->assertNull($this->reader()->personRegister());
		$this->assertNull($this->reader()->placeRegister());
		$this->assertSame(0.2, $this->reader()->personRegisterBoost());
		$this->assertSame(0.2, PersonRegisterSource::boost(value: 1.5));
		$this->assertSame(0.2, PersonRegisterSource::boost(value: 'x'));
		$this->assertSame(0.5, PersonRegisterSource::boost(value: '0.5'));
		$this->assertNull(PersonRegisterSource::placeRegister(value: ['type' => 'contacts', 'addressBook' => 'a']));
		$this->assertNull(PersonRegisterSource::personRegister(value: ['type' => 'schema', 'register' => 'brp', 'schema' => 'personen']));
		$this->assertSame('contacts:inwoners', PersonRegisterSource::label(source: ['type' => 'contacts', 'addressBook' => 'inwoners']));
		$this->assertSame('schema:brp/personen', PersonRegisterSource::label(source: ['type' => 'schema', 'register' => 'brp', 'schema' => 'personen', 'nameProperty' => 'name']));
	}//end testTheDefaults()

	/**
	 * The redaction and person-detection reads over the same app config.
	 *
	 * @return RedactionSettingsReader
	 */
	private function reader(): RedactionSettingsReader {
		return new RedactionSettingsReader($this->appConfig, rules: new FileSettingRules());
	}//end reader()
}//end class
