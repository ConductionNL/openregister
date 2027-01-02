<?php

/**
 * A token grant read from its stored form.
 *
 * Split out of TokenGrant so the classes that only parse a stored grant (the
 * personal-token store and binder, the Consumer grant source, the validator,
 * the preview endpoint and the lapse job) depend on this reader instead of on
 * the grant value itself. The grant keeps the questions asked of it: permits,
 * covers, isExpired, daysLeft and toArray.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use DateTimeImmutable;

/**
 * Reads a TokenGrant from stored configuration.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
final class StoredTokenGrant {

	/**
	 * A grant read from stored configuration, or null when there is none.
	 *
	 * 🔴 A MALFORMED GRANT IS NOT AN ABSENT ONE. Absent means the token carries
	 * the holder's full rights, which is the documented behaviour for a token
	 * issued before this existed. Malformed means somebody meant to narrow and
	 * the narrowing cannot be read, and answering that with "full rights" would
	 * turn a typo into an escalation. So this returns a grant that permits
	 * NOTHING, and the caller can tell the two apart by asking
	 * {@see TokenGrant::isEmpty()}.
	 *
	 * @param mixed  $stored  The stored grant.
	 * @param string $tokenId The token the grant belongs to.
	 *
	 * @return TokenGrant|null The grant, or null when none is declared.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public static function read(mixed $stored, string $tokenId = ''): ?TokenGrant {
		if ($stored === null) {
			return null;
		}

		$verbs = self::storedVerbs(stored: $stored);
		if ($verbs === null) {
			return new TokenGrant(verbs: [], tokenId: $tokenId);
		}

		return new TokenGrant(
			verbs: $verbs,
			reach: self::storedReach(stored: $stored),
			terms: self::storedTerms(stored: $stored),
			tokenId: $tokenId
		);
	}//end read()

	/**
	 * The stored verbs as strings, or null when the grant or its verb list is malformed.
	 *
	 * @param mixed $stored The stored grant.
	 *
	 * @return array<int, string>|null The verbs.
	 */
	private static function storedVerbs(mixed $stored): ?array {
		if (is_array($stored) === false) {
			return null;
		}

		$verbs = ($stored['verbs'] ?? null);
		if (is_array($verbs) === false) {
			return null;
		}

		return array_values(array_map(static fn (mixed $v): string => (string)$v, $verbs));
	}//end storedVerbs()

	/**
	 * Where a stored grant reaches: its registers, schemas and match; each null when absent or malformed.
	 *
	 * @param array<string, mixed> $stored The stored grant.
	 *
	 * @return TokenGrantReach The reach.
	 */
	private static function storedReach(array $stored): TokenGrantReach {
		$match = null;
		if (is_array(($stored['match'] ?? null)) === true) {
			$match = $stored['match'];
		}

		return new TokenGrantReach(
			registers: self::listOrNull(value: ($stored['registers'] ?? null)),
			schemas: self::listOrNull(value: ($stored['schemas'] ?? null)),
			match: $match
		);
	}//end storedReach()

	/**
	 * Until when and how often a stored grant may be used; each null when absent or malformed.
	 *
	 * @param array<string, mixed> $stored The stored grant.
	 *
	 * @return TokenGrantTerms The terms.
	 */
	private static function storedTerms(array $stored): TokenGrantTerms {
		$rateLimit = null;
		if (is_numeric(($stored['rateLimit'] ?? null)) === true) {
			$rateLimit = (int)$stored['rateLimit'];
		}

		return new TokenGrantTerms(expiresAt: self::dateOrNull(value: ($stored['expiresAt'] ?? null)), rateLimit: $rateLimit);
	}//end storedTerms()

	/**
	 * A list of strings, or null when the axis is absent.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return array<int, string>|null The list.
	 */
	private static function listOrNull(mixed $value): ?array {
		if (is_array($value) === false) {
			return null;
		}

		return array_values(array_map(static fn (mixed $v): string => (string)$v, $value));
	}//end listOrNull()

	/**
	 * A date, or null when it cannot be read.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return DateTimeImmutable|null The date.
	 */
	private static function dateOrNull(mixed $value): ?DateTimeImmutable {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (\Exception $e) {
			return null;
		}
	}//end dateOrNull()
}//end class
