<?php

/**
 * CredentialFieldChanges: the fields to set and unset on a JSON-document credential.
 *
 * Some inject-only credentials store a JSON object rather than one value: an app
 * registration with its id, key and installation id, or a webhook secret per
 * event. Completing such a credential changes a few top-level fields and keeps
 * the rest, which this value object applies to the stored document. Untouched
 * fields, nested ones included, are written back exactly as they were read.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-updates-fields-of-a-json-document-credential-atomically
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use JsonException;
use stdClass;

/**
 * Top-level fields to set and unset, with the document version the caller read.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-updates-fields-of-a-json-document-credential-atomically
 */
final class CredentialFieldChanges {
	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $set             Fields to set, by name; a value may be any JSON value.
	 * @param list<string>         $unset           Fields to remove; an absent field is no error.
	 * @param string|null          $expectedVersion The version ({@see versionOf()}) the caller read; null skips the check.
	 *
	 * @throws CredentialAccessDeniedException When no field changes, a name is empty or a field is both set and unset.
	 */
	public function __construct(
		#[\SensitiveParameter]
		public readonly array $set = [],
		public readonly array $unset = [],
		public readonly ?string $expectedVersion = null,
	) {
		if ($set === [] && $unset === []) {
			throw new CredentialAccessDeniedException(message: 'A field update names no field.');
		}

		self::refuseBadNames(names: [...array_keys($set), ...$unset]);

		if (array_intersect(array_keys($set), $unset) !== []) {
			throw new CredentialAccessDeniedException(message: 'A field cannot be both set and unset.');
		}
	}//end __construct()

	/**
	 * Refuse a field name that is not a non-empty string.
	 *
	 * @param array<int, mixed> $names The names set and unset.
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When a name is empty or not a string.
	 */
	private static function refuseBadNames(array $names): void {
		foreach ($names as $name) {
			if (is_string($name) === false || trim($name) === '') {
				throw new CredentialAccessDeniedException(message: 'A field name must be a non-empty string.');
			}
		}
	}//end refuseBadNames()

	/**
	 * The names of the fields set, for an audit line; never their values.
	 *
	 * @return list<string>
	 *
	* @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-updates-fields-of-a-json-document-credential-atomically
	 */
	public function setNames(): array {
		return array_map('strval', array_keys($this->set));
	}//end setNames()

	/**
	 * The version of a stored document: its sha256, the empty string's for nothing stored.
	 *
	 * @param string|null $document The stored document.
	 *
	 * @return string The version.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-updates-fields-of-a-json-document-credential-atomically
	 */
	public function versionOf(#[\SensitiveParameter] ?string $document): string {
		return hash('sha256', (string)$document);
	}//end versionOf()

	/**
	 * Apply the changes to a stored document and return the new document.
	 *
	 * Nothing stored starts an empty object. A stored value that is not a JSON
	 * object is refused, so a plain secret is never overwritten by a field update.
	 *
	 * @param string|null $document The stored document.
	 *
	 * @return string The new document, a JSON object.
	 *
	 * @throws CredentialAccessDeniedException When the stored value is not a JSON object.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-updates-fields-of-a-json-document-credential-atomically
	 */
	public function apply(#[\SensitiveParameter] ?string $document): string {
		$object = $this->decode(document: $document);
		foreach ($this->set as $name => $value) {
			$object->{$name} = $value;
		}

		foreach ($this->unset as $name) {
			unset($object->{$name});
		}

		return json_encode($object, (JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
	}//end apply()

	/**
	 * The stored document as an object, keeping nested objects and arrays apart.
	 *
	 * @param string|null $document The stored document.
	 *
	 * @return stdClass The document.
	 *
	 * @throws CredentialAccessDeniedException When the stored value is not a JSON object.
	 */
	private function decode(#[\SensitiveParameter] ?string $document): stdClass {
		if ($document === null || trim($document) === '') {
			return new stdClass();
		}

		$decoded = self::jsonObject(document: $document);
		if ($decoded === null) {
			throw new CredentialAccessDeniedException(message: 'The credential does not hold a JSON object, so its fields cannot be updated.');
		}

		return $decoded;
	}//end decode()

	/**
	 * A document as a JSON object, or null when it is no valid JSON or not an object.
	 *
	 * @param string $document The stored document, not blank.
	 *
	 * @return stdClass|null The object.
	 */
	private static function jsonObject(#[\SensitiveParameter] string $document): ?stdClass {
		try {
			$decoded = json_decode($document, false, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException) {
			return null;
		}

		if ($decoded instanceof stdClass === false) {
			return null;
		}

		return $decoded;
	}//end jsonObject()
}//end class
