<?php

/**
 * Core port: the changes between two schema definitions.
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
 * What a caller outside Core asks of schema diffing: the changes, as plain data.
 *
 * Implemented by Service/Schema/SchemaDrift over Service/Schema/SchemaDiffService.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface SchemaDriftInterface {

	/**
	 * The changes that turn the old definition into the new one; empty when they match.
	 *
	 * @param array<string, mixed> $old Previous definition (`properties`, optional `required`).
	 * @param array<string, mixed> $new New definition.
	 *
	 * @return array<int, array<string, mixed>> The typed changes.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function changesBetween(array $old, array $new): array;
}//end interface
