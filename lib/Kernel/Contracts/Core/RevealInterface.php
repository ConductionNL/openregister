<?php

/**
 * Core port: masking of explicit-reveal properties.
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

use OCA\OpenRegister\Db\Schema;

/**
 * What a caller outside Core asks of explicit reveal (core.md section 3.2).
 *
 * Implemented by Service/Rbac/ExplicitReveal. maskAll(), explicitProperties() and maskChanges()
 * are static there, as callers use them today; through the port they are called
 * on the bound instance.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface RevealInterface {

	/**
	 * The object with every explicit-reveal value masked.
	 *
	 * @param ?Schema $schema The schema.
	 * @param array   $object The object data.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public static function maskAll(?Schema $schema, array $object): array;

	/**
	 * The names of the explicit-reveal properties of a schema.
	 *
	 * @param ?Schema $schema The schema.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public static function explicitProperties(?Schema $schema): array;

	/**
	 * The masked form of one explicit-reveal value, as an export shows it.
	 *
	 * @param mixed $value The value to mask.
	 *
	 * @return string The mask.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public static function mask(mixed $value): string;

	/**
	 * A history entry's change set with every explicit-reveal value masked.
	 *
	 * @param ?Schema $schema  The object's schema.
	 * @param array   $changed The change set: `{prop: {old, new}}` or `{prop: value}`.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public static function maskChanges(?Schema $schema, array $changed): array;

	/**
	 * Whether every object was revealed for the property in this request.
	 *
	 * @param array  $objectIds The object ids.
	 * @param string $property  The property.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function isGranted(array $objectIds, string $property): bool;

	/**
	 * Run an operation during which revealed values are trusted.
	 *
	 * @param callable $operation The operation.
	 *
	 * @return mixed What the operation returned.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function trustedDuring(callable $operation): mixed;
}//end interface
