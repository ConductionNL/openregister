<?php

/**
 * SchemaDiffInterface: the diff of two schema definitions, classified.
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

use OCA\OpenRegister\Service\Schema\SchemaChangeSet;

/**
 * Diff two schema definitions and classify what changed.
 *
 * Implemented by Service/Schema/SchemaDiffService, a pure function of its arguments.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface SchemaDiffInterface {

	/**
	 * The classified changes between two definitions.
	 *
	 * @param array<string, mixed>  $old     Previous definition: `properties` and optional `required`.
	 * @param array<string, mixed>  $new     New definition.
	 * @param array<string, string> $renames Declared renames (old name => new name).
	 *
	 * @return SchemaChangeSet The typed, classified change set.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function diff(array $old, array $new, array $renames = []): SchemaChangeSet;
}//end interface
