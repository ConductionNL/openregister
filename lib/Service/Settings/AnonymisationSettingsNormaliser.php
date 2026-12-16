<?php

/**
 * Normalises the anonymisation settings a save stores.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

namespace OCA\OpenRegister\Service\Settings;

use DateInterval;
use OCA\OpenRegister\Exception\PersonRegisterPurposeMissingException;
use OCA\OpenRegister\Kernel\Contracts\AnonymisationMethodsInterface;
use OCA\OpenRegister\Kernel\Contracts\BackendStatement;
use OCA\OpenRegister\Kernel\Contracts\CapacityPolicy;
use OCA\OpenRegister\Service\Anonymisation\OfficialsSource;
use OCA\OpenRegister\Service\Anonymisation\PersonRegisterSource;
use Throwable;

/**
 * Normalises the anonymisation settings a save stores, so an unknown capacity,
 * decision, register or backend statement never reaches a run.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-training-use-and-retention-are-stated-per-backend-req-adi-003
 */
final class AnonymisationSettingsNormaliser
{
	/**
	 * The settings with every kept value normalised: the review, four-eyes and
	 * original-retention values where present, then the capacity policy, officials
	 * source, person and place registers and backend statements.
	 *
	 * @param array<string, mixed> $settings The settings to store.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws PersonRegisterPurposeMissingException When a persons register is named without a purpose.
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-training-use-and-retention-are-stated-per-backend-req-adi-003
	 */
	public static function normalised(array $settings): array {
		return self::withNormalisedSources(settings: self::withNormalisedFlags(settings: $settings));
	}//end normalised()

	/**
	 * The administrators' statements, per backend an administrator can state.
	 *
	 * The pattern backend is always the product's and is never stored. An
	 * OpenAnonymiser statement is kept for when the source is external.
	 *
	 * @param mixed $statements The stored or submitted statements.
	 *
	 * @return array<string, array{trainingUse: string, retention: string}>
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-training-use-and-retention-are-stated-per-backend-req-adi-003
	 */
	public static function statedBackends(mixed $statements): array {
		if (is_array($statements) === false) {
			return [];
		}

		$stated = [];
		foreach (AnonymisationMethodsInterface::METHODS as $backend) {
			if ($backend === AnonymisationMethodsInterface::METHOD_REGEX || array_key_exists($backend, $statements) === false) {
				continue;
			}

			$stated[$backend] = BackendStatement::stated(stored: $statements[$backend])->toStored();
		}

		return $stated;
	}//end statedBackends()

	/**
	 * The settings with the review, four-eyes and original-retention values normalised where present.
	 *
	 * @param array<string, mixed> $settings The settings to store.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	private static function withNormalisedFlags(array $settings): array {
		if (array_key_exists(FileSettingsHandler::REQUIRE_REVIEW_KEY, $settings) === true) {
			$settings[FileSettingsHandler::REQUIRE_REVIEW_KEY] = ($settings[FileSettingsHandler::REQUIRE_REVIEW_KEY] === true);
		}

		if (array_key_exists(FileSettingsHandler::FOUR_EYES_KEY, $settings) === true) {
			$settings[FileSettingsHandler::FOUR_EYES_KEY] = ($settings[FileSettingsHandler::FOUR_EYES_KEY] === true);
		}

		if (array_key_exists(FileSettingsHandler::ORIGINAL_RETENTION_KEY, $settings) === true) {
			$retention = $settings[FileSettingsHandler::ORIGINAL_RETENTION_KEY];
			$settings[FileSettingsHandler::ORIGINAL_RETENTION_KEY] = self::normaliseRetention(value: $retention);
		}

		return $settings;
	}//end withNormalisedFlags()

	/**
	 * The settings with the capacity policy, officials source, person and place
	 * registers and backend statements normalised.
	 *
	 * @param array<string, mixed> $settings The settings to store.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws PersonRegisterPurposeMissingException When a persons register is named without a purpose.
	 */
	private static function withNormalisedSources(array $settings): array {
		$settings['capacityPolicy']      = CapacityPolicy::fromStored(stored: ($settings['capacityPolicy'] ?? null))->rules();
		$settings['officialsSource']     = OfficialsSource::normalise(value: ($settings['officialsSource'] ?? null));
		$settings['personRegister']      = PersonRegisterSource::submittedPersonRegister(value: ($settings['personRegister'] ?? null));
		$settings['personRegisterBoost'] = PersonRegisterSource::boost(value: ($settings['personRegisterBoost'] ?? null));
		$settings['placeRegister']       = PersonRegisterSource::placeRegister(value: ($settings['placeRegister'] ?? null));
		// Training use and retention per backend (REQ-ADI-003): kept when a save
		// does not name them; the product's own statements are never stored.
		$settings[BackendStatement::SETTINGS_KEY] = self::statedBackends(statements: ($settings[BackendStatement::SETTINGS_KEY] ?? null));
		if ($settings[BackendStatement::SETTINGS_KEY] === []) {
			unset($settings[BackendStatement::SETTINGS_KEY]);
		}

		return $settings;
	}//end withNormalisedSources()

	/**
	 * A retention as stored: an ISO 8601 duration that reads, else `keep`,
	 * so a value that cannot be read never deletes anything.
	 *
	 * @param mixed $value The submitted or stored value.
	 *
	 * @return string `keep` or the duration.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function normaliseRetention(mixed $value): string {
		if (is_string($value) === false || preg_match('/^P(?!$)(\d+Y)?(\d+M)?(\d+W)?(\d+D)?(T(?=\d)(\d+H)?(\d+M)?(\d+S)?)?$/', $value) !== 1) {
			return FileSettingsHandler::ORIGINAL_RETENTION_KEEP;
		}

		try {
			new DateInterval($value);
		} catch (Throwable $unreadable) {
			return FileSettingsHandler::ORIGINAL_RETENTION_KEEP;
		}

		return $value;
	}//end normaliseRetention()
}//end class
