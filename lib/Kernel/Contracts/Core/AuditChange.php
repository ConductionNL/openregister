<?php
/**
 * AuditChange: what an audit entry records as having happened.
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

use DateTimeImmutable;

/**
 * The action, what it changed, when, and the object it happened to.
 *
 * @spec openspec/specs/audit-hash-chain/spec.md
 */
final class AuditChange {

	/**
	 * Constructor.
	 *
	 * @param string               $action     What happened, for example 'organisation.status'.
	 * @param array<string, mixed> $changed    What changed.
	 * @param DateTimeImmutable    $created    When it happened.
	 * @param string|null          $objectUuid The uuid of what it happened to, when there is one.
	 */
	public function __construct(
		public readonly string $action,
		public readonly array $changed,
		public readonly DateTimeImmutable $created,
		public readonly ?string $objectUuid = null,
	) {
	}//end __construct()
}//end class
