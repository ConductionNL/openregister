<?php
/**
 * DestructionLogInterface: read the destruction entries the audit trail holds.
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
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Kernel\Contracts\Value\DestructionQuery;

/**
 * The destruction entries of the audit trail, for the incremental-sync tombstones.
 *
 * The audit trail mapper answers it (Audit\RetentionInterface extends this one, and the
 * mapper's interface extends that).
 *
 * @spec openspec/specs/incremental-sync/spec.md#requirement-destroyed-objects-are-reported-as-tombstones-req-sync-003
 */
interface DestructionLogInterface {

	/**
	 * Destruction entries created since a moment, oldest first, one page.
	 *
	 * @param DestructionQuery $query The moment, register, schema, actor and page.
	 *
	 * @return array<int, AuditTrail> The matching destruction entries, oldest first.
	 *
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-destroyed-objects-are-reported-as-tombstones-req-sync-003
	 */
	public function findDestructions(DestructionQuery $query): array;

	/**
	 * How many destruction entries a query matches, ignoring its page.
	 *
	 * @param DestructionQuery $query The moment, register, schema and actor.
	 *
	 * @return int The number of matching destruction entries.
	 *
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-destroyed-objects-are-reported-as-tombstones-req-sync-003
	 */
	public function countDestructions(DestructionQuery $query): int;

	/**
	 * When the oldest destruction entry still held was written, or null when none is held.
	 *
	 * The audit trail has its own retention, so a destruction older than this
	 * moment may no longer be on record.
	 *
	 * @return DateTimeImmutable|null The oldest destruction entry's `created`.
	 *
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-destroyed-objects-are-reported-as-tombstones-req-sync-003
	 */
	public function oldestDestruction(): ?DateTimeImmutable;
}//end interface
