<?php

/**
 * DoriathRowFields: reads the named fields out of a duck-typed keepiq/Doriath secret row.
 *
 * Split from {@see DoriathCredentialStore} so the store keeps its complexity
 * budget: it holds the parts of the field-aware read (#4009) that need no
 * service, the string-column probe and the `additionalFields` member split.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use Throwable;

/**
 * Stateless helpers for one Doriath secret row.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-multi-field-credential-is-read-field-by-field
 */
final class DoriathRowFields {
	/**
	 * Split the decrypted `additionalFields` JSON object into secret fields.
	 *
	 * A scalar member becomes its string form, a nested value its JSON; a null
	 * member is skipped. A blob that is not a JSON object is kept whole under
	 * `additionalFields`, so nothing the filler sent is silently dropped.
	 *
	 * @param string $json The decrypted `additionalFields` plaintext.
	 *
	 * @return array<string, array{value: string, secret: bool}> The members by name.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-multi-field-credential-is-read-field-by-field
	 */
	public static function additionalMembers(string $json): array {
		$decoded = json_decode($json, true);
		if (is_array($decoded) === false || array_is_list($decoded) === true) {
			return ['additionalFields' => ['value' => $json, 'secret' => true]];
		}

		$members = [];
		foreach ($decoded as $name => $value) {
			if ($value === null) {
				continue;
			}

			$members[(string)$name] = ['value' => self::memberText(value: $value), 'secret' => true];
		}

		return $members;
	}//end additionalMembers()

	/**
	 * One member's value as text: a boolean as `true`/`false`, an array or object as JSON.
	 *
	 * @param mixed $value The decoded member value, never null.
	 *
	 * @return string The text.
	 */
	private static function memberText(mixed $value): string {
		if (is_bool($value) === true) {
			return var_export($value, true);
		} else if (is_scalar($value) === false) {
			return (string)json_encode($value);
		}

		return (string)$value;
	}//end memberText()

	/**
	 * Read one string column of a duck-typed Doriath row ('' when absent or unreadable).
	 *
	 * @param object $row    The Doriath secret entity.
	 * @param string $getter The getter name (Doriath entities answer it through `__call`).
	 *
	 * @return string The column value, or ''.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-multi-field-credential-is-read-field-by-field
	 */
	public static function stringOf(object $row, string $getter): string {
		try {
			$value = $row->$getter();
		} catch (Throwable) {
			return '';
		}

		if (is_string($value) === false) {
			return '';
		}

		return $value;
	}//end stringOf()
}//end class
