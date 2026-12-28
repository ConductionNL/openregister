<?php

/**
 * Anonymisation Setting Values
 *
 * Reads and checks the organisation's anonymisation settings: the confidence
 * threshold, the capacity policy, the registers a person detection is matched
 * against and the optional review keys.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-the-confidence-threshold-is-an-organisation-setting-req-adi-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Settings;

use OCA\OpenRegister\Exception\ConfidenceThresholdOutOfRangeException;
use OCA\OpenRegister\Kernel\Contracts\BackendStatement;
use OCA\OpenRegister\Kernel\Contracts\CapacityPolicy;
use OCA\OpenRegister\Exception\UnknownMaskFormException;
use OCA\OpenRegister\Kernel\Contracts\Files\FileSettingRulesInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\RedactionSettingsInterface as RedactionSettings;
use OCA\OpenRegister\Service\Anonymisation\OfficialsSource;
use OCA\OpenRegister\Service\Anonymisation\PersonRegisterSource;

/**
 * The anonymisation settings as a read returns them and as a save stores them.
 *
 * Every method takes the anonymisation settings as stored (or as submitted), so
 * the file settings handler keeps reading and writing app config while the rules
 * of each value live here.
 *
 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-1-1
 */
final class AnonymisationSettingValues {

	/**
	 * The anonymisation setting that makes output wait for a person's check.
	 *
	 * @var string
	 */
	public const REQUIRE_REVIEW_KEY = 'requireReview';

	/**
	 * The anonymisation settings key holding the mask form per entity type.
	 *
	 * @var string
	 */
	public const MASK_FORMS_KEY = 'maskForms';

	/**
	 * The anonymisation settings a save that does not name them keeps from the stored ones (REQ-DKP-001).
	 *
	 * @var array<string, true>
	 */
	private const KEPT_KEYS = [
		'capacityPolicy'                         => true,
		'officialsSource'                        => true,
		'personRegister'                         => true,
		'personRegisterBoost'                    => true,
		'placeRegister'                          => true,
		self::REQUIRE_REVIEW_KEY                => true,
		RedactionSettings::FOUR_EYES_KEY         => true,
		RedactionSettings::ORIGINAL_RETENTION_KEY => true,
		BackendStatement::SETTINGS_KEY           => true,
	];

	/**
	 * The anonymisation settings returned when none are stored.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-1-1
	 */
	public function defaults(): array {
		return [
			'confidenceThreshold' => RedactionSettings::DEFAULT_CONFIDENCE_THRESHOLD,
			'capacityPolicy'      => CapacityPolicy::DEFAULT,
			'officialsSource'     => null,
			'personRegister'      => null,
			'personRegisterBoost' => PersonRegisterSource::DEFAULT_BOOST,
			'placeRegister'       => null,
		];
	}//end defaults()

	/**
	 * The anonymisation settings as a read returns them: a stored threshold
	 * between 0 and 1, else the default, and every source normalised.
	 *
	 * @param mixed $stored The stored anonymisation settings.
	 *
	 * @return array<string, mixed> The settings, with confidenceThreshold a float.
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-the-confidence-threshold-is-an-organisation-setting-req-adi-007
	 */
	public function readable(mixed $stored): array {
		$settings = [];
		if (is_array($stored) === true) {
			$settings = $stored;
		}

		$settings['confidenceThreshold'] = self::readableThreshold(value: ($settings['confidenceThreshold'] ?? null));
		$settings['capacityPolicy']      = CapacityPolicy::fromStored(stored: ($settings['capacityPolicy'] ?? null))->rules();
		$settings['officialsSource']     = $this->officialsSource(stored: $settings);
		$settings['personRegister']      = $this->personRegister(stored: $settings);
		$settings['personRegisterBoost'] = $this->personRegisterBoost(stored: $settings);
		$settings['placeRegister']       = $this->placeRegister(stored: $settings);

		return self::withReadableOptionalKeys(settings: $settings);
	}//end readable()

	/**
	 * The anonymisation settings to store: the submitted ones, with every kept key
	 * the save does not name taken from the stored ones, normalised.
	 *
	 * @param array<string, mixed> $submitted The anonymisation settings the save names; confidenceThreshold is set.
	 * @param array<string, mixed> $stored    The stored anonymisation settings.
	 *
	 * @return array<string, mixed> The settings to store, with confidenceThreshold a float.
	 *
	 * @throws ConfidenceThresholdOutOfRangeException When the threshold is not a number between 0 and 1.
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-the-confidence-threshold-is-an-organisation-setting-req-adi-007
	 */
	public function toStore(array $submitted, array $stored): array {
		// What is kept is normalised, so an unknown capacity or decision never reaches a run.
		$submitted += array_intersect_key($stored, self::KEPT_KEYS);
		$submitted  = AnonymisationSettingsNormaliser::normalised(settings: $submitted);

		if (self::isThreshold(value: ($submitted['confidenceThreshold'] ?? null)) === false) {
			throw new ConfidenceThresholdOutOfRangeException(message: 'anonymisation.confidenceThreshold must be a number between 0 and 1');
		}

		$submitted['confidenceThreshold'] = (float) $submitted['confidenceThreshold'];

		return $submitted;
	}//end toStore()

	/**
	 * Where the register of officials is read from, or null when none is configured (REQ-DKP-001).
	 *
	 * @param array<string, mixed> $stored The stored anonymisation settings.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-1-1
	 */
	public function officialsSource(array $stored): ?array {
		return OfficialsSource::normalise(value: ($stored['officialsSource'] ?? null));
	}//end officialsSource()

	/**
	 * The persons register a person detection is matched against, or null when none is configured (REQ-DKP-003).
	 *
	 * @param array<string, mixed> $stored The stored anonymisation settings.
	 *
	 * @return array<string, string>|null The source and its purpose.
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-3.1
	 */
	public function personRegister(array $stored): ?array {
		return PersonRegisterSource::personRegister(value: ($stored['personRegister'] ?? null));
	}//end personRegister()

	/**
	 * The confidence a persons register match adds (REQ-DKP-003), default 0.2.
	 *
	 * @param array<string, mixed> $stored The stored anonymisation settings.
	 *
	 * @return float
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-3.1
	 */
	public function personRegisterBoost(array $stored): float {
		return PersonRegisterSource::boost(value: ($stored['personRegisterBoost'] ?? null));
	}//end personRegisterBoost()

	/**
	 * The street or place register a person detection is checked against, or null when none is configured (REQ-DKP-003).
	 *
	 * @param array<string, mixed> $stored The stored anonymisation settings.
	 *
	 * @return array<string, string>|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-3.1
	 */
	public function placeRegister(array $stored): ?array {
		return PersonRegisterSource::placeRegister(value: ($stored['placeRegister'] ?? null));
	}//end placeRegister()

	/**
	 * The stored mask form per entity type, as Files' rules read them.
	 *
	 * A stored value that no longer validates masks nothing: the placeholder is
	 * the form that reveals least.
	 *
	 * @param FileSettingRulesInterface $rules  Files' rules for the mask forms.
	 * @param mixed                     $stored The stored anonymisation settings.
	 *
	 * @return array<string, array{form: string, n?: int}> Entity type to form; empty when none is set.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md#requirement-a-detection-may-be-masked-in-part-with-the-form-set-per-entity-type-req-pis-010
	 */
	public function storedMaskForms(FileSettingRulesInterface $rules, mixed $stored): array {
		$maskForms = null;
		if (is_array($stored) === true) {
			$maskForms = ($stored[self::MASK_FORMS_KEY] ?? null);
		}

		if (is_array($maskForms) === false) {
			return [];
		}

		try {
			return $rules->normaliseMaskForms(maskForms: $maskForms);
		} catch (UnknownMaskFormException) {
			return [];
		}
	}//end storedMaskForms()

	/**
	 * Whether a value is a number between 0 and 1, bounds included.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-the-confidence-threshold-is-an-organisation-setting-req-adi-007
	 */
	public static function isThreshold(mixed $value): bool {
		if (is_numeric($value) === false) {
			return false;
		}

		$number = (float) $value;

		return $number >= 0.0 && $number <= 1.0;
	}//end isThreshold()

	/**
	 * A stored threshold between 0 and 1 as a float, else the default.
	 *
	 * @param mixed $value The stored threshold.
	 *
	 * @return float
	 */
	private static function readableThreshold(mixed $value): float {
		if (self::isThreshold(value: $value) === true) {
			return (float) $value;
		}

		return RedactionSettings::DEFAULT_CONFIDENCE_THRESHOLD;
	}//end readableThreshold()

	/**
	 * Normalise the optional anonymisation keys a stored value names; absent ones stay absent.
	 *
	 * @param array<string, mixed> $settings The anonymisation settings.
	 *
	 * @return array<string, mixed>
	 */
	private static function withReadableOptionalKeys(array $settings): array {
		$retention   = static fn (mixed $value): string => AnonymisationSettingsNormaliser::normaliseRetention(value: $value);
		$backends    = static fn (mixed $value): array => AnonymisationSettingsNormaliser::statedBackends(statements: $value);
		$normalisers = [
			self::REQUIRE_REVIEW_KEY                  => static fn (mixed $value): bool => ($value === true),
			RedactionSettings::FOUR_EYES_KEY          => static fn (mixed $value): bool => ($value === true),
			RedactionSettings::ORIGINAL_RETENTION_KEY => $retention,
			BackendStatement::SETTINGS_KEY            => $backends,
		];
		foreach (array_intersect_key($normalisers, $settings) as $key => $normalise) {
			$settings[$key] = $normalise($settings[$key]);
		}

		return $settings;
	}//end withReadableOptionalKeys()
}//end class
