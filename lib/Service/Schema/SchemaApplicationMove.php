<?php

/**
 * SchemaApplicationMove: moves schemas and registers from one application id to another.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

use OCA\OpenRegister\Kernel\Contracts\Core\SchemaApplicationMoveInterface;
use OCA\OpenRegister\Service\SchemaApplicationMigratorInterface;

/**
 * The application-move role of schema evolution: each method calls the application migrator
 * with the same arguments, so order, checks and failures stay the migrator's.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
final class SchemaApplicationMove implements SchemaApplicationMoveInterface {

	/**
	 * Constructor.
	 *
	 * @param SchemaApplicationMigratorInterface $applications Moves schemas and registers to another application id.
	 */
	public function __construct(
		private readonly SchemaApplicationMigratorInterface $applications,
	) {
	}//end __construct()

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
	#[\Override]
	public function countOwnedBy(string $table, string $application): int {
		return $this->applications->countFor(table: $table, application: $application);
	}//end countOwnedBy()

	/**
	 * The slugs that would collide if the schemas of one application moved to another.
	 *
	 * @param string $from The current application id.
	 * @param string $to   The new application id.
	 *
	 * @return string[]
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function collidingSlugsOnRename(string $from, string $to): array {
		return $this->applications->collidingSlugs(from: $from, to: $to);
	}//end collidingSlugsOnRename()

	/**
	 * Move the schemas and registers of one application id to another.
	 *
	 * @param string $from The current application id.
	 * @param string $to   The new application id.
	 *
	 * @return array{ok: bool, reason: string, collisions: string[], schemas: int, registers: int}
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function moveApplication(string $from, string $to): array {
		return $this->applications->migrate(from: $from, to: $to);
	}//end moveApplication()
}//end class
