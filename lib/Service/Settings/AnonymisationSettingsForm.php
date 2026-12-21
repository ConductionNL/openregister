<?php

/**
 * OpenRegister anonymisation settings form
 *
 * The anonymisation part of the file management settings: how a read
 * returns it and what a save stores, over the stored settings.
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
 */

namespace OCA\OpenRegister\Service\Settings;

use LogicException;
use OCA\OpenRegister\Exception\ConfidenceThresholdOutOfRangeException;
use OCA\OpenRegister\Exception\PersonRegisterPurposeMissingException;
use OCA\OpenRegister\Exception\UnknownMaskFormException;
use OCA\OpenRegister\Kernel\Contracts\BackendStatement;
use OCA\OpenRegister\Kernel\Contracts\CapacityPolicy;
use OCA\OpenRegister\Kernel\Contracts\Files\FileSettingRulesInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\RedactionSettingsInterface;
use OCA\OpenRegister\Service\Anonymisation\OfficialsSource;
use OCA\OpenRegister\Service\Anonymisation\PersonRegisterSource;

/**
 * The anonymisation settings of FileSettingsHandler, read from and saved over
 * the stored file management settings. Stateless beyond what it is built with.
 *
 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-the-confidence-threshold-is-an-organisation-setting-req-adi-007
 */
final class AnonymisationSettingsForm
{

	/**
	 * The file settings key holding the anonymisation settings.
	 *
	 * @var string
	 */
	public const ANONYMISATION_KEY = 'anonymisation';

	/**
	 * The anonymisation settings key holding the mask form per entity type.
	 *
	 * @var string
	 */
	public const MASK_FORMS_KEY = 'maskForms';

	/**
	 * The anonymisation setting that makes output wait for a person's check.
	 */
	public const REQUIRE_REVIEW_KEY = 'requireReview';

	/**
	 * The anonymisation settings a save that does not name them keeps from the stored ones (REQ-DKP-001).
	 *
	 * @var array<string, true>
	 */
	private const KEPT_ANONYMISATION_KEYS = [
		'capacityPolicy'               => true,
		'officialsSource'              => true,
		'personRegister'               => true,
		'personRegisterBoost'          => true,
		'placeRegister'                => true,
		self::REQUIRE_REVIEW_KEY       => true,
		RedactionSettingsInterface::FOUR_EYES_KEY            => true,
		RedactionSettingsInterface::ORIGINAL_RETENTION_KEY   => true,
		BackendStatement::SETTINGS_KEY => true,
	];

	/**
	 * Build the form over the stored settings.
	 *
	 * @param FileSettingRulesInterface|null $rules  The file setting rules (mask forms); needed only where mask forms are read.
	 * @param array<string, mixed>      $stored The stored file management settings.
	 */
	public function __construct(
		private readonly ?FileSettingRulesInterface $rules,
		private readonly array $stored,
	) {
	}//end __construct()

	/**
	 * The file setting rules, which the mask forms need.
	 *
	 * @return FileSettingRulesInterface
	 *
	 * @throws LogicException When the form was built without them.
	 */
	private function rules(): FileSettingRulesInterface {
		if ($this->rules === null) {
			throw new LogicException('FileSettingsHandler needs the file setting rules (FileSettingRulesInterface).');
		}

		return $this->rules;
	}//end rules()

	/**
	 * The stored confidence threshold, or the default when none is stored.
	 *
	 * @return float
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-the-confidence-threshold-is-an-organisation-setting-req-adi-007
	 */
	public function confidenceThreshold(): float {
		return $this->readableAnonymisation(stored: ($this->stored[self::ANONYMISATION_KEY] ?? null))['confidenceThreshold'];
	}//end confidenceThreshold()

	/**
	 * The stored mask forms per entity type, normalised; empty when none or unreadable.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md#requirement-a-detection-may-be-masked-in-part-with-the-form-set-per-entity-type-req-pis-010
	 */
	public function maskForms(): array {
		$stored = ($this->stored[self::ANONYMISATION_KEY][self::MASK_FORMS_KEY] ?? null);
		if (is_array($stored) === false) {
			return [];
		}

		try {
			return $this->rules()->normaliseMaskForms(maskForms: $stored);
		} catch (UnknownMaskFormException) {
			return [];
		}
	}//end maskForms()

	/**
	 * The anonymisation settings as a read returns them: a stored threshold
	 * between 0 and 1, else the default.
	 *
	 * @param mixed $stored The stored anonymisation settings.
	 *
	 * @return array<string, mixed> The settings, with confidenceThreshold a float.
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-the-confidence-threshold-is-an-organisation-setting-req-adi-007
	 */
	public function readableAnonymisation(mixed $stored): array {
		$settings = [];
		if (is_array($stored) === true) {
			$settings = $stored;
		}

		$settings['confidenceThreshold'] = $this->readableThreshold(value: ($settings['confidenceThreshold'] ?? null));
		$settings['capacityPolicy'] = CapacityPolicy::fromStored(stored: ($settings['capacityPolicy'] ?? null))->rules();
		$settings['officialsSource'] = OfficialsSource::normalise(value: ($settings['officialsSource'] ?? null));
		$settings['personRegister'] = PersonRegisterSource::personRegister(value: ($settings['personRegister'] ?? null));
		$settings['personRegisterBoost'] = PersonRegisterSource::boost(value: ($settings['personRegisterBoost'] ?? null));
		$settings['placeRegister'] = PersonRegisterSource::placeRegister(value: ($settings['placeRegister'] ?? null));

		return $this->withReadableOptionalKeys(settings: $settings);
	}//end readableAnonymisation()

	/**
	 * A stored threshold between 0 and 1 as a float, else the default.
	 *
	 * @param mixed $value The stored threshold.
	 *
	 * @return float
	 */
	private function readableThreshold(mixed $value): float {
		if ($this->isThreshold(value: $value) === true) {
			return (float) $value;
		}

		return RedactionSettingsInterface::DEFAULT_CONFIDENCE_THRESHOLD;
	}//end readableThreshold()

	/**
	 * Normalise the optional anonymisation keys a stored value names; absent ones stay absent.
	 *
	 * @param array<string, mixed> $settings The anonymisation settings.
	 *
	 * @return array<string, mixed>
	 */
	private function withReadableOptionalKeys(array $settings): array {
		$normalisers = [
			self::REQUIRE_REVIEW_KEY       => static fn (mixed $value): bool => ($value === true),
			RedactionSettingsInterface::FOUR_EYES_KEY            => static fn (mixed $value): bool => ($value === true),
			RedactionSettingsInterface::ORIGINAL_RETENTION_KEY   => static fn (mixed $value): string
				=> AnonymisationSettingsNormaliser::normaliseRetention(value: $value),
			BackendStatement::SETTINGS_KEY => static fn (mixed $value): array => AnonymisationSettingsNormaliser::statedBackends(statements: $value),
		];
		foreach (array_intersect_key($normalisers, $settings) as $key => $normalise) {
			$settings[$key] = $normalise($settings[$key]);
		}

		return $settings;
	}//end withReadableOptionalKeys()

	/**
	 * The stored anonymisation settings, as stored.
	 *
	 * @return array<string, mixed> Empty when none are stored.
	 *
	 * @spec openspec/specs/settings-management/spec.md#requirement-per-domain-settings-must-follow-a-sliced-typed-getupdate-pattern-persisted-as-json-in-iappconfig
	 */
	public function storedAnonymisation(): array {
		$stored = ($this->stored[self::ANONYMISATION_KEY] ?? null);
		if (is_array($stored) === false) {
			return [];
		}

		return $stored;
	}//end storedAnonymisation()

	/**
	 * The anonymisation settings to store from a save: the submitted ones, or the
	 * stored ones when the save does not name them.
	 *
	 * @param array<string, mixed> $fileData The settings being saved.
	 *
	 * @return array<string, mixed> The settings to store.
	 *
	 * @throws ConfidenceThresholdOutOfRangeException When the threshold is not a number between 0 and 1.
	 * @throws UnknownMaskFormException                When a mask form is unknown or its n is below 1.
	 * @throws PersonRegisterPurposeMissingException   When a persons register is named without a purpose.
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-the-confidence-threshold-is-an-organisation-setting-req-adi-007
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md#requirement-a-detection-may-be-masked-in-part-with-the-form-set-per-entity-type-req-pis-010
	 */
	public function submittedAnonymisation(array $fileData): array {
		$submitted = $this->anonymisationSubmission(fileData: $fileData);
		if (array_key_exists('confidenceThreshold', $submitted) === false) {
			$submitted['confidenceThreshold'] = $this->confidenceThreshold();
		}

		// What is kept is normalised, so an unknown capacity or decision never reaches a run.
		$submitted += array_intersect_key($this->storedAnonymisation(), self::KEPT_ANONYMISATION_KEYS);
		$submitted  = AnonymisationSettingsNormaliser::normalised(settings: $submitted);

		if ($this->isThreshold(value: $submitted['confidenceThreshold']) === false) {
			throw new ConfidenceThresholdOutOfRangeException(message: 'anonymisation.confidenceThreshold must be a number between 0 and 1');
		}

		$submitted['confidenceThreshold'] = (float) $submitted['confidenceThreshold'];

		return $submitted;
	}//end submittedAnonymisation()

	/**
	 * The anonymisation settings the save names, or only the current threshold when it names none,
	 * with their mask forms normalised or, when not named, the stored ones.
	 *
	 * @param array<string, mixed> $fileData The settings being saved.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws UnknownMaskFormException When a mask form is unknown or its n is below 1.
	 */
	private function anonymisationSubmission(array $fileData): array {
		$submitted = ($fileData[self::ANONYMISATION_KEY] ?? null);
		if (is_array($submitted) === false) {
			$submitted = ['confidenceThreshold' => $this->confidenceThreshold()];
		}

		if (array_key_exists(self::MASK_FORMS_KEY, $submitted) === true) {
			$submitted[self::MASK_FORMS_KEY] = $this->rules()->normaliseMaskForms(maskForms: $submitted[self::MASK_FORMS_KEY]);
			return $submitted;
		}

		return $this->withStoredMaskForms(settings: $submitted);
	}//end anonymisationSubmission()

	/**
	 * The anonymisation settings with the stored mask forms kept, when there are any.
	 *
	 * @param array<string, mixed> $settings The anonymisation settings being stored.
	 *
	 * @return array<string, mixed> The settings.
	 */
	private function withStoredMaskForms(array $settings): array {
		$maskForms = $this->maskForms();
		if ($maskForms !== []) {
			$settings[self::MASK_FORMS_KEY] = $maskForms;
		}

		return $settings;
	}//end withStoredMaskForms()

	/**
	 * Whether a value is a number between 0 and 1, bounds included.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private function isThreshold(mixed $value): bool {
		if (is_numeric($value) === false) {
			return false;
		}

		$number = (float) $value;

		return $number >= 0.0 && $number <= 1.0;
	}//end isThreshold()
}//end class
