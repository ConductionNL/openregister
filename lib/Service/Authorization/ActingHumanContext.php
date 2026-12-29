<?php

/**
 * OpenRegister ActingHumanContext
 *
 * Carries the verified acting human of a machine write for the length of one request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Authorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-machine-write-names-its-acting-human-when-the-instance-or-schema-requires-it-req-sat-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Authorization;

use OCA\OpenRegister\Kernel\Contracts\ActingHumanRecordInterface;

/**
 * The human a machine caller was verified to act for, and the credential it came through.
 *
 * Request-scoped, the same shape as the token context the audit writer reads:
 * the guard runs at the write's entry and the audit row is built deep inside
 * the save, so the verified pair is handed over here rather than threaded
 * through every save signature. Only the guard records; only a verified pair
 * is ever held.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-machine-write-names-its-acting-human-when-the-instance-or-schema-requires-it-req-sat-006
 */
class ActingHumanContext implements ActingHumanRecordInterface {

	/**
	 * The verified acting user, or null when none was verified in this request.
	 *
	 * @var string|null
	 */
	private ?string $actingUser = null;

	/**
	 * The token or Consumer the write came through.
	 *
	 * @var string|null
	 */
	private ?string $actorVia = null;

	/**
	 * The uuid of the delegation grant the pair was verified against, when known.
	 *
	 * @var string|null
	 */
	private ?string $grant = null;

	/**
	 * Record a verified acting human.
	 *
	 * @param string $actingUser The user the caller acts for.
	 * @param string      $actorVia   The token or Consumer id the write came through.
	 * @param string|null $grant      The uuid of the delegation grant relied on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-machine-write-names-its-acting-human-when-the-instance-or-schema-requires-it-req-sat-006
	 * @spec openspec/specs/delegation-grants/spec.md#requirement-every-delegated-execution-must-be-auditable
	 */
	public function record(string $actingUser, string $actorVia, ?string $grant=null): void {
		$this->actingUser = $actingUser;
		$this->actorVia   = $actorVia;
		$this->grant      = $grant;
	}//end record()

	/**
	 * The sealed form written onto an audit row, or null when nothing was verified.
	 *
	 * The grant relied on is named as `delegationGrant` so the row alone answers
	 * who allowed the write (delegation-grants: every delegated execution).
	 *
	 * @return array{actingUser: string, actorVia: string, delegationGrant?: string}|null The pair.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-machine-write-names-its-acting-human-when-the-instance-or-schema-requires-it-req-sat-006
	 * @spec openspec/specs/delegation-grants/spec.md#requirement-every-delegated-execution-must-be-auditable
	 */
	#[\Override]
	public function toArray(): array|null {
		if ($this->actingUser === null || $this->actorVia === null) {
			return null;
		}

		$pair = ['actingUser' => $this->actingUser, 'actorVia' => $this->actorVia];
		if ($this->grant !== null && $this->grant !== '') {
			$pair['delegationGrant'] = $this->grant;
		}

		return $pair;
	}//end toArray()
}//end class
