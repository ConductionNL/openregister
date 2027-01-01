<?php

/**
 * The recorded renewals of a token grant.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface;

/**
 * Renewing a grant is a recorded act (REQ-SAT-003).
 *
 * A changed end date appends one entry (`by`, `at`, `from`, `expiresAt`) to
 * the renewals a grant already carries; an unchanged end date or a first
 * grant appends nothing. Only the last {@see self::MAX} entries are kept.
 * Used for a Consumer's grant, which keeps its renewals next to the grant
 * in its authorization configuration under {@see self::KEY}. One instance
 * records one write: who made it and when.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
 */
final class TokenGrantRenewals {

	/**
	 * The key the renewals are carried under, next to the grant.
	 *
	 * @var string
	 */
	public const KEY = 'grantRenewals';

	/**
	 * How many renewals are kept; the oldest drop off first.
	 *
	 * @var int
	 */
	public const MAX = 20;

	/**
	 * The renewals of one write.
	 *
	 * @param string $actor Who wrote the grant.
	 * @param string $at    When, as an ATOM date.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
	 */
	public function __construct(
		private readonly string $actor,
		private readonly string $at
	) {
	}//end __construct()

	/**
	 * The renewals after a grant was written.
	 *
	 * @param array<string, mixed> $stored The stored configuration: the grant before, under
	 *                                     ObjectGrantsInterface::TOKEN_GRANT_KEY, and the
	 *                                     renewals before, under self::KEY.
	 * @param array<string, mixed> $grant  The grant being written.
	 *
	 * @return array<int, array<string, mixed>> The renewals to store.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
	 */
	public function after(array $stored, array $grant): array {
		$previousGrant = ($stored[ObjectGrantsInterface::TOKEN_GRANT_KEY] ?? null);
		$kept          = $this->keptRenewals(stored: $stored);

		if (is_array($previousGrant) === false) {
			return $kept;
		}

		$oldEnd = ($previousGrant['expiresAt'] ?? null);
		$newEnd = ($grant['expiresAt'] ?? null);
		if ($oldEnd === $newEnd) {
			return $kept;
		}

		$kept[] = ['by' => $this->actor, 'at' => $this->at, 'from' => $oldEnd, 'expiresAt' => $newEnd];

		return array_values(array_slice($kept, -self::MAX));
	}//end after()

	/**
	 * The renewals already stored, without any entry that is not a list of fields.
	 *
	 * @param array<string, mixed> $stored The stored configuration.
	 *
	 * @return array<int, array<string, mixed>> The renewals before this write.
	 */
	private function keptRenewals(array $stored): array {
		$renewals = ($stored[self::KEY] ?? null);
		if (is_array($renewals) === false) {
			return [];
		}

		return array_values(array_filter($renewals, 'is_array'));
	}//end keptRenewals()
}//end class
