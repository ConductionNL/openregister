<?php

/**
 * Upload Settings Values
 *
 * Reads and checks the organisation's upload settings: the part size and the
 * upload session's lifetime.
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
 * @spec openspec/specs/file-actions/spec.md#requirement-a-large-file-uploads-in-parts-with-stated-boundaries-req-lfh-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Settings;

use DateInterval;
use Exception;
use OCA\OpenRegister\Exception\UploadPartSizeOutOfRangeException;
use OCA\OpenRegister\Kernel\Contracts\UploadSettingsReaderInterface as UploadSettings;

/**
 * The upload settings as a read returns them and as a save stores them.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-large-file-uploads-in-parts-with-stated-boundaries-req-lfh-002
 */
final class UploadSettingsValues {

	/**
	 * The upload settings as a read returns them: a stored part size within the
	 * bounds and a stored duration that parses, else the defaults.
	 *
	 * @param mixed $stored The stored upload settings.
	 *
	 * @return array{partSizeBytes: int, sessionTtl: string}
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-large-file-uploads-in-parts-with-stated-boundaries-req-lfh-002
	 */
	public function readableUpload(mixed $stored): array {
		$settings = ['partSizeBytes' => UploadSettings::DEFAULT_PART_SIZE, 'sessionTtl' => UploadSettings::DEFAULT_SESSION_TTL];
		if (is_array($stored) === false) {
			return $settings;
		}

		$partSize = $this->partSizeOrNull(value: ($stored['partSizeBytes'] ?? null));
		if ($partSize !== null) {
			$settings['partSizeBytes'] = $partSize;
		}

		if ($this->isDuration(value: ($stored['sessionTtl'] ?? null)) === true) {
			$settings['sessionTtl'] = (string) $stored['sessionTtl'];
		}

		return $settings;
	}//end readableUpload()

	/**
	 * The upload settings to store; a part size outside 1 MiB to 100 MiB is refused.
	 *
	 * @param mixed $submitted The submitted upload settings.
	 *
	 * @return array{partSizeBytes: int, sessionTtl: string}
	 *
	 * @throws UploadPartSizeOutOfRangeException When the part size is outside the bounds.
	 */
	private function submittedUpload(mixed $submitted): array {
		if (is_array($submitted) === true
			&& array_key_exists('partSizeBytes', $submitted) === true
			&& $this->partSizeOrNull(value: $submitted['partSizeBytes']) === null
		) {
			throw new UploadPartSizeOutOfRangeException(
				message: sprintf(
					'upload.partSizeBytes must be a whole number of bytes between %d and %d.',
					UploadSettings::MIN_PART_SIZE,
					UploadSettings::MAX_PART_SIZE
				)
			);
		}

		return $this->readableUpload(stored: $submitted);
	}//end submittedUpload()

	/**
	 * A part size within the bounds, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-large-file-uploads-in-parts-with-stated-boundaries-req-lfh-002
	 */
	public function partSizeOrNull(mixed $value): ?int {
		$value = $this->wholeNumber(value: $value);
		if (is_int($value) === false || $value < UploadSettings::MIN_PART_SIZE || $value > UploadSettings::MAX_PART_SIZE) {
			return null;
		}

		return $value;
	}//end partSizeOrNull()

	/**
	 * A string of digits as the integer it spells; any other value unchanged.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed
	 */
	private function wholeNumber(mixed $value): mixed {
		if (is_string($value) === true && ctype_digit($value) === true) {
			return (int) $value;
		}

		return $value;
	}//end wholeNumber()

	/**
	 * Whether a value is an ISO 8601 duration DateInterval reads.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private function isDuration(mixed $value): bool {
		if (is_string($value) === false || $value === '') {
			return false;
		}

		try {
			new DateInterval($value);
			return true;
		} catch (Exception) {
			return false;
		}
	}//end isDuration()

	/**
	 * The upload settings to store: only a save that names them changes them (PATCH semantics).
	 *
	 * @param array<string, mixed> $fileData The submitted settings.
	 * @param array<string, mixed> $stored   The stored settings.
	 *
	 * @return array{partSizeBytes: int, sessionTtl: string}
	 *
	 * @throws UploadPartSizeOutOfRangeException When a named part size is outside the bounds.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-large-file-uploads-in-parts-with-stated-boundaries-req-lfh-002
	 */
	public function uploadToStore(array $fileData, array $stored): array {
		if (array_key_exists(FileSettingsHandler::UPLOAD_KEY, $fileData) === true) {
			return $this->submittedUpload(submitted: $fileData[FileSettingsHandler::UPLOAD_KEY]);
		}

		return $this->readableUpload(stored: ($stored[FileSettingsHandler::UPLOAD_KEY] ?? null));
	}//end uploadToStore()
}//end class
