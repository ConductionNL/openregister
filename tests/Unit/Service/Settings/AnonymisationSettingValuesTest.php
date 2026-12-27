<?php

/**
 * AnonymisationSettingValues: the anonymisation settings as a read returns them and as a save stores them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Exception\ConfidenceThresholdOutOfRangeException;
use OCA\OpenRegister\Files\Service\FileSettingRules;
use OCA\OpenRegister\Kernel\Contracts\BackendStatement;
use OCA\OpenRegister\Kernel\Contracts\CapacityPolicy;
use OCA\OpenRegister\Kernel\Contracts\Files\RedactionSettingsInterface;
use OCA\OpenRegister\Service\Anonymisation\PersonRegisterSource;
use OCA\OpenRegister\Service\Settings\AnonymisationSettingsNormaliser;
use OCA\OpenRegister\Service\Settings\AnonymisationSettingValues;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Settings\AnonymisationSettingValues
 * @uses   \OCA\OpenRegister\Kernel\Contracts\CapacityPolicy
 * @uses   \OCA\OpenRegister\Service\Anonymisation\OfficialsSource
 * @uses   \OCA\OpenRegister\Service\Anonymisation\PersonRegisterSource
 * @uses   \OCA\OpenRegister\Service\Settings\AnonymisationSettingsNormaliser
 * @uses   \OCA\OpenRegister\Files\Service\FileSettingRules
 */
final class AnonymisationSettingValuesTest extends TestCase {

	/**
	 * Values and whether they are a threshold.
	 *
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function thresholds(): array {
		return [
			'zero'            => [0, true],
			'one'             => [1, true],
			'half'            => [0.5, true],
			'numeric string'  => ['0.25', true],
			'exponent string' => ['1e-1', true],
			'above one'       => [1.5, false],
			'string above'    => ['2', false],
			'negative'        => [-0.1, false],
			'true'            => [true, false],
			'null'            => [null, false],
			'empty string'    => ['', false],
			'word'            => ['high', false],
			'array'           => [[0.5], false],
		];
	}//end thresholds()

	/**
	 * Whether a value is a threshold.
	 *
	 * @param mixed $value    The value
	 * @param bool  $expected Whether it is a threshold
	 *
	 * @return void
	 */
	#[DataProvider('thresholds')]
	public function testIsThreshold(mixed $value, bool $expected): void {
		$this->assertSame($expected, AnonymisationSettingValues::isThreshold(value: $value));
	}//end testIsThreshold()

	/**
	 * The defaults state the shipped threshold, capacity policy and boost, and no sources.
	 *
	 * @return void
	 */
	public function testDefaults(): void {
		$defaults = (new AnonymisationSettingValues())->defaults();

		$this->assertSame(RedactionSettingsInterface::DEFAULT_CONFIDENCE_THRESHOLD, $defaults['confidenceThreshold']);
		$this->assertSame(CapacityPolicy::DEFAULT, $defaults['capacityPolicy']);
		$this->assertSame(PersonRegisterSource::DEFAULT_BOOST, $defaults['personRegisterBoost']);
		$this->assertNull($defaults['officialsSource']);
		$this->assertNull($defaults['personRegister']);
		$this->assertNull($defaults['placeRegister']);
	}//end testDefaults()

	/**
	 * A read adds the optional keys only when stored, and reads a stored threshold or falls back to the default.
	 *
	 * @return void
	 */
	public function testReadableKeepsOptionalKeysAbsent(): void {
		$values = new AnonymisationSettingValues();
		$read   = $values->readable(stored: ['confidenceThreshold' => '0.3']);

		$this->assertSame(0.3, $read['confidenceThreshold']);
		$this->assertArrayNotHasKey(AnonymisationSettingValues::REQUIRE_REVIEW_KEY, $read);
		$this->assertArrayNotHasKey('fourEyes', $read);
		$this->assertArrayNotHasKey('originalRetention', $read);
		$this->assertArrayNotHasKey(BackendStatement::SETTINGS_KEY, $read);

		$this->assertSame(RedactionSettingsInterface::DEFAULT_CONFIDENCE_THRESHOLD, $values->readable(stored: 'not an array')['confidenceThreshold']);
		$this->assertSame(RedactionSettingsInterface::DEFAULT_CONFIDENCE_THRESHOLD, $values->readable(stored: ['confidenceThreshold' => 5])['confidenceThreshold']);
	}//end testReadableKeepsOptionalKeysAbsent()

	/**
	 * A read states every source, normalised, and the capacity policy's rules.
	 *
	 * @return void
	 */
	public function testReadableStatesSources(): void {
		$read = (new AnonymisationSettingValues())->readable(stored: ['personRegisterBoost' => '0.4', 'officialsSource' => 'nonsense']);

		$this->assertSame(0.4, $read['personRegisterBoost']);
		$this->assertNull($read['officialsSource']);
		$this->assertNull($read['personRegister']);
		$this->assertNull($read['placeRegister']);
		$this->assertSame(CapacityPolicy::fromStored(stored: null)->rules(), $read['capacityPolicy']);
	}//end testReadableStatesSources()

	/**
	 * Stored flags read as booleans, and a retention that does not parse reads as the safe value.
	 *
	 * @return void
	 */
	public function testStoredFlagsReadAsBooleans(): void {
		$settings = (new AnonymisationSettingValues())->readable(
			stored: [AnonymisationSettingValues::REQUIRE_REVIEW_KEY => 'yes', 'fourEyes' => true, 'originalRetention' => 'forever-ish']
		);

		$this->assertFalse($settings[AnonymisationSettingValues::REQUIRE_REVIEW_KEY]);
		$this->assertTrue($settings['fourEyes']);
		$this->assertSame(AnonymisationSettingsNormaliser::normaliseRetention(value: 'forever-ish'), $settings['originalRetention']);
	}//end testStoredFlagsReadAsBooleans()

	/**
	 * The handler's key and this class's key are the same setting.
	 *
	 * @return void
	 */
	public function testRequireReviewKeyMatchesTheHandler(): void {
		$this->assertSame('requireReview', AnonymisationSettingValues::REQUIRE_REVIEW_KEY);
		$this->assertSame(AnonymisationSettingValues::REQUIRE_REVIEW_KEY, FileSettingsHandler::REQUIRE_REVIEW_KEY);
	}//end testRequireReviewKeyMatchesTheHandler()

	/**
	 * A save keeps the stored keys it does not name, and only those on the kept list.
	 *
	 * @return void
	 */
	public function testToStoreKeepsStoredKeysTheSaveDoesNotName(): void {
		$stored = ['fourEyes' => true, 'personRegisterBoost' => 0.3, 'confidenceThreshold' => 0.9, 'somethingElse' => 'x'];
		$stores = (new AnonymisationSettingValues())->toStore(submitted: ['confidenceThreshold' => '0.4'], stored: $stored);

		$this->assertSame(0.4, $stores['confidenceThreshold']);
		$this->assertTrue($stores['fourEyes']);
		$this->assertSame(0.3, $stores['personRegisterBoost']);
		$this->assertArrayNotHasKey('somethingElse', $stores);
	}//end testToStoreKeepsStoredKeysTheSaveDoesNotName()

	/**
	 * A key the save names wins over the stored one.
	 *
	 * @return void
	 */
	public function testToStorePrefersTheSubmittedValue(): void {
		$stores = (new AnonymisationSettingValues())->toStore(
			submitted: ['confidenceThreshold' => 0.5, 'fourEyes' => false],
			stored: ['fourEyes' => true]
		);

		$this->assertFalse($stores['fourEyes']);
	}//end testToStorePrefersTheSubmittedValue()

	/**
	 * A threshold outside 0 to 1 is refused.
	 *
	 * @return void
	 */
	public function testToStoreRefusesAThresholdOutOfRange(): void {
		$this->expectException(ConfidenceThresholdOutOfRangeException::class);
		(new AnonymisationSettingValues())->toStore(submitted: ['confidenceThreshold' => 7], stored: []);
	}//end testToStoreRefusesAThresholdOutOfRange()

	/**
	 * A save without a threshold is refused rather than storing none.
	 *
	 * @return void
	 */
	public function testToStoreRefusesAMissingThreshold(): void {
		$this->expectException(ConfidenceThresholdOutOfRangeException::class);
		(new AnonymisationSettingValues())->toStore(submitted: [], stored: []);
	}//end testToStoreRefusesAMissingThreshold()

	/**
	 * The readers fall back to their defaults when nothing usable is stored.
	 *
	 * @return void
	 */
	public function testReadersFallBack(): void {
		$values = new AnonymisationSettingValues();

		$this->assertNull($values->officialsSource(stored: []));
		$this->assertNull($values->personRegister(stored: ['personRegister' => 'not a source']));
		$this->assertNull($values->placeRegister(stored: []));
		$this->assertSame(PersonRegisterSource::DEFAULT_BOOST, $values->personRegisterBoost(stored: []));
		$this->assertSame(PersonRegisterSource::DEFAULT_BOOST, $values->personRegisterBoost(stored: ['personRegisterBoost' => 3]));
		$this->assertSame(0.7, $values->personRegisterBoost(stored: ['personRegisterBoost' => 0.7]));
	}//end testReadersFallBack()

	/**
	 * Stored mask forms read normalised; none stored, or one that no longer validates, masks nothing.
	 *
	 * @return void
	 */
	public function testStoredMaskForms(): void {
		$values = new AnonymisationSettingValues();
		$rules  = new FileSettingRules();

		$this->assertSame(
			['IBAN' => ['form' => 'last', 'n' => 4]],
			$values->storedMaskForms(rules: $rules, stored: [AnonymisationSettingValues::MASK_FORMS_KEY => ['IBAN' => ['form' => 'last', 'n' => '4']]])
		);
		$this->assertSame([], $values->storedMaskForms(rules: $rules, stored: [AnonymisationSettingValues::MASK_FORMS_KEY => ['IBAN' => ['form' => 'middle']]]));
		$this->assertSame([], $values->storedMaskForms(rules: $rules, stored: [AnonymisationSettingValues::MASK_FORMS_KEY => 'not a list']));
		$this->assertSame([], $values->storedMaskForms(rules: $rules, stored: null));
		$this->assertSame('maskForms', FileSettingsHandler::MASK_FORMS_KEY);
	}//end testStoredMaskForms()
}//end class
