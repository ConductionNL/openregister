<?php

/**
 * OpenRegister Referenced Value Reader
 *
 * Reads what a referenced-address mailing needs out of stored values: the
 * email address a path ends on, the id a reference names, a property's `$ref`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-an-email-recipient-reads-its-address-through-a-reference-req-ero-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Notification;

/**
 * The value reads behind {@see ReferencedAddressNotifier}; no lookups, no side effects.
 *
 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-an-email-recipient-reads-its-address-through-a-reference-req-ero-007
 */
final class ReferencedValueReader {
	/**
	 * The email address a path's last value holds, or why it holds none.
	 *
	 * @param mixed $value The value the path's last segment reads.
	 *
	 * @return array{address: string|null, reason: string|null}
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-an-email-recipient-reads-its-address-through-a-reference-req-ero-007
	 */
	public function address(mixed $value): array {
		if (is_string($value) === false || trim($value) === '') {
			return ['address' => null, 'reason' => ReferencedAddressNotifier::REASON_NO_REFERENCE];
		}

		$address = trim($value);
		if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
			return ['address' => null, 'reason' => ReferencedAddressNotifier::REASON_NOT_AN_ADDRESS];
		}

		return ['address' => $address, 'reason' => null];
	}//end address()


	/**
	 * The id a stored reference value names, or null.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-an-email-recipient-reads-its-address-through-a-reference-req-ero-007
	 */
	public function reference(mixed $value): ?string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value['uuid'] ?? null));
		}

		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return trim($value);
	}//end reference()


	/**
	 * The `$ref` of a property declaration, or null when the declaration is not an array.
	 *
	 * @param mixed $declared The property declaration.
	 *
	 * @return mixed The `$ref` as declared.
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-an-email-recipient-reads-its-address-through-a-reference-req-ero-007
	 */
	public function declaredRef(mixed $declared): mixed {
		if (is_array($declared) === false) {
			return null;
		}

		return ($declared['$ref'] ?? null);
	}//end declaredRef()

}//end class
