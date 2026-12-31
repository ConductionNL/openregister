<?php

/**
 * ExportProfileValidator — what a submitted profile has to say before it is one.
 *
 * Split out of `ExportProfileService` for the same reason the renderer was
 * split out of the writer: administering a profile and judging a submission are
 * different jobs. This one refuses, in sentences an administrator can act on,
 * and knows nothing about persistence.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Export
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ExportProfile;

/**
 * Refuses a submitted export profile that does not make sense.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
class ExportProfileValidator {

	/**
	 * The longest retention a profile may declare, matching ExportRunRecorder's cap.
	 *
	 * @var int
	 */
	public const MAX_RETENTION_DAYS = 90;

	/**
	 * Validate a submitted profile.
	 *
	 * @param array<string, mixed> $data    The submission.
	 * @param bool                 $partial Whether absent keys are allowed.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the submission does not make sense.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) A partial update validates
	 *     the same rules over fewer keys, which is one rule set, not two.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function validate(array $data, bool $partial): void {
		if ($partial === false) {
			$this->validateRequired(data: $data);
		}

		$this->validateFields(data: $data);
		$this->validateChoices(data: $data);
		$this->validateRetention(data: $data);
	}//end validate()

	/**
	 * Every key a new profile cannot be created without.
	 *
	 * @param array<string, mixed> $data The submission.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When one is missing.
	 */
	private function validateRequired(array $data): void {
		foreach (['name', 'registerId', 'fields'] as $required) {
			if (isset($data[$required]) === false) {
				throw new InvalidArgumentException('An export profile needs a ' . $required . '.');
			}
		}
	}//end validateRequired()

	/**
	 * The field set: a non-empty list of non-empty names.
	 *
	 * @param array<string, mixed> $data The submission.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the field set does not make sense.
	 */
	private function validateFields(array $data): void {
		if (isset($data['fields']) === false) {
			return;
		}

		if (is_array($data['fields']) === false || $data['fields'] === []) {
			throw new InvalidArgumentException('An export profile needs at least one field.');
		}

		self::assertFieldNames(fields: $data['fields']);
	}//end validateFields()

	/**
	 * Refuse a field list with an entry that is not a non-blank name.
	 *
	 * @param array $fields The fields.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a field is not a name.
	 */
	private static function assertFieldNames(array $fields): void {
		foreach ($fields as $field) {
			if (self::isFieldName(field: $field) === false) {
				throw new InvalidArgumentException('Every field in an export profile is a non-empty name.');
			}
		}
	}//end assertFieldNames()

	/**
	 * Whether a field is a non-blank name.
	 *
	 * @param mixed $field The field.
	 *
	 * @return bool True for a usable field name.
	 */
	private static function isFieldName(mixed $field): bool {
		return is_string($field) === true && trim($field) !== '';
	}//end isFieldName()

	/**
	 * The value mode, the format and the shape of the filter.
	 *
	 * @param array<string, mixed> $data The submission.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When one of the three is not a value this writes.
	 */
	private function validateChoices(array $data): void {
		self::validateValueMode(data: $data);
		self::validateFormat(data: $data);

		if (isset($data['filters']) === true && is_array($data['filters']) === false) {
			throw new InvalidArgumentException('The filter of an export profile is a map.');
		}
	}//end validateChoices()

	/**
	 * A submitted value mode must be one the profile knows.
	 *
	 * @param array<string, mixed> $data The submission.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it is not.
	 */
	private static function validateValueMode(array $data): void {
		if (isset($data['valueMode']) === true
			&& in_array($data['valueMode'], ExportProfile::MODES, true) === false
		) {
			throw new InvalidArgumentException(
				'An export profile writes stored values or rendered ones, and names which.'
			);
		}
	}//end validateValueMode()

	/**
	 * A submitted format must be one the profile writes.
	 *
	 * @param array<string, mixed> $data The submission.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it is not.
	 */
	private static function validateFormat(array $data): void {
		if (isset($data['format']) === true
			&& in_array($data['format'], ExportProfile::FORMATS, true) === false
		) {
			throw new InvalidArgumentException(
				'An export profile writes ' . implode(' or ', ExportProfile::FORMATS) . '.'
			);
		}
	}//end validateFormat()

	/**
	 * The file retention: whole days from 1 to the cap, or absent to keep the files.
	 *
	 * @param array<string, mixed> $data The submission.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the retention is not such a number.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-export-expires-and-the-row-outlives-the-file
	 */
	private function validateRetention(array $data): void {
		$retention = ($data['retentionDays'] ?? null);
		if ($retention === null) {
			return;
		}

		if (is_int($retention) === false || $retention < 1 || $retention > self::MAX_RETENTION_DAYS) {
			throw new InvalidArgumentException(
				'An export profile keeps its files for 1 to ' . self::MAX_RETENTION_DAYS
				. ' days, or keeps them when no retention is given.'
			);
		}
	}//end validateRetention()
}//end class
