<?php
/**
 * WriteValidationException: a registered write validator refused an object write.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Exception
 * @package  OCA\OpenRegister\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-the-validator-is-an-adapter-of-the-magic-engines-write-path-req-shv-017
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

use Exception;

/**
 * Thrown when at least one write validator refused the write; answered with 422.
 *
 * The body carries every validator's entries, in registration order, in the
 * error entry shape JSON Schema uses, so a client marks them up the same way.
 */
class WriteValidationException extends Exception {

	/**
	 * The status a refused write answers with (ADR-105: a well-formed request the rules refuse).
	 */
	public const HTTP_STATUS = 422;

	/**
	 * Constructor.
	 *
	 * @param string                           $error   The machine-readable error code, as `<validator key>_violation`.
	 * @param array<int, array<string, mixed>> $entries The entries of every validator, refusing or not.
	 */
	public function __construct(
		private readonly string $error,
		private readonly array $entries
	) {
		parent::__construct(message: self::firstMessage(entries: $entries));
	}//end __construct()

	/**
	 * The machine-readable error code.
	 *
	 * @return string The code.
	 */
	public function getError(): string {
		return $this->error;
	}//end getError()

	/**
	 * The entries of every validator.
	 *
	 * @return array<int, array<string, mixed>> The entries.
	 */
	public function getEntries(): array {
		return $this->entries;
	}//end getEntries()

	/**
	 * The 422 body: `message`, `error` and `errors`.
	 *
	 * @return array{message: string, error: string, errors: array<int, array<string, mixed>>} The body.
	 */
	public function toResponseBody(): array {
		return ['message' => $this->getMessage(), 'error' => $this->error, 'errors' => $this->entries];
	}//end toResponseBody()

	/**
	 * The first entry's message, or a generic one when no entry has one.
	 *
	 * @param array<int, array<string, mixed>> $entries The entries.
	 *
	 * @return string The message.
	 */
	private static function firstMessage(array $entries): string {
		foreach ($entries as $entry) {
			if (is_string($entry['message'] ?? null) === true && $entry['message'] !== '') {
				return $entry['message'];
			}
		}

		return 'The object was refused by a write validator.';
	}//end firstMessage()
}//end class
