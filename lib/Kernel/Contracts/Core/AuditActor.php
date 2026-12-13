<?php
/**
 * AuditActor: who an audit entry names as having acted.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The acting user and the organisation they acted in.
 *
 * @spec openspec/specs/audit-hash-chain/spec.md
 */
final class AuditActor {

	/**
	 * Constructor.
	 *
	 * @param string      $user           The acting user's uid, or 'system'.
	 * @param string      $userName       The acting user's display name.
	 * @param string|null $organisationId The active organisation it happened in, when one is recorded.
	 */
	public function __construct(
		public readonly string $user,
		public readonly string $userName,
		public readonly ?string $organisationId = null,
	) {
	}//end __construct()
}//end class
