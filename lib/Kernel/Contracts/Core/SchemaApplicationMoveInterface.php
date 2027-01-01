<?php

/**
 * SchemaApplicationMoveInterface: one role of SchemaEvolutionInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Count, check and move the schemas an application owns.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\Core\SchemaEvolutionInterface}, which extends it.
 */
interface SchemaApplicationMoveInterface {

	/**
	 * How many rows of a schema or register table an application owns.
	 *
	 * @param string $table       The table to count in (`openregister_schemas` or `openregister_registers`).
	 * @param string $application The owning application id.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function countOwnedBy(string $table, string $application): int;

	/**
	 * The schema slugs that would collide when an application's schemas move to another application id.
	 *
	 * @param string $from The current application id.
	 * @param string $to   The new application id.
	 *
	 * @return string[]
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function collidingSlugsOnRename(string $from, string $to): array;

	/**
	 * Move every schema and register of one application id to another, refused on a slug collision.
	 *
	 * @param string $from The current application id.
	 * @param string $to   The new application id.
	 *
	 * @return array{ok: bool, reason: string, collisions: string[], schemas: int, registers: int}
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function moveApplication(string $from, string $to): array;
}//end interface
