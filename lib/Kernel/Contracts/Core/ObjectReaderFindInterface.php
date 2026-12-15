<?php

/**
 * Core port role: one object by id, uuid, slug or uri, scoped or unscoped, in one table or across all of them.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;

/**
 * One object by id, uuid, slug or uri, scoped or unscoped, in one table or across all of them.
 *
 * A role of ObjectReaderInterface, implemented by Db/MagicMapper; type a caller
 * against the role it uses instead of the whole reader.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ObjectReaderFindInterface {

	/**
	 * One object across every source, with the register and schema it was found in.
	 *
	 * @param string|int $identifier     The id, uuid, slug or uri.
	 * @param bool       $includeDeleted Whether a soft-deleted object counts.
	 * @param bool       $_rbac          Whether the caller's object rights narrow the lookup.
	 * @param bool       $_multitenancy  Whether the active organisation narrows the lookup.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findAcrossAllSources(string|int $identifier, bool $includeDeleted=false, bool $_rbac=true, bool $_multitenancy=true): array; // phpcs:ignore Generic.Files.LineLength.MaxExceeded -- the mapper's own signature, on one line.

	/**
	 * One object by id, uuid, slug or uri: the mapper's own timed find().
	 *
	 * Without a register and schema it searches every table. `$_rbac` and `$_multitenancy`
	 * false is a trusted internal read (an export, a sweep), as on the mapper.
	 *
	 * @param string|int    $identifier     The id, uuid, slug or uri.
	 * @param Register|null $register       The register whose table to search, if known.
	 * @param Schema|null   $schema         The schema whose table to search, if known.
	 * @param bool          $includeDeleted Whether a soft-deleted object counts.
	 * @param bool          $_rbac          Whether to apply the RBAC read check.
	 * @param bool          $_multitenancy  Whether to apply the tenant filter.
	 *
	 * @return ObjectEntity
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no object matches.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flags mirror the mapper-wide `_rbac` / `_multitenancy` convention.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function find(string|int $identifier, ?Register $register=null, ?Schema $schema=null, bool $includeDeleted=false, bool $_rbac=true, bool $_multitenancy=true): ObjectEntity; // phpcs:ignore Generic.Files.LineLength.MaxExceeded -- the mapper's own signature, on one line.

	/**
	 * Find one live object by id, uuid or slug, in its table when given, else across the tables.
	 *
	 * With the RBAC and multitenancy filters: the mapper's own timed find().
	 *
	 * @param string|int          $identifier The id, uuid or slug.
	 * @param RegisterSchema|null $table      The register and schema whose table to search, or null to scan.
	 *
	 * @return ObjectEntity
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findOne(string|int $identifier, ?RegisterSchema $table=null): ObjectEntity;

	/**
	 * The same lookup as findOne() without the RBAC and multitenancy filters, for system work (sweeps, jobs, review outcomes).
	 *
	 * @param string|int          $identifier The id, uuid or slug.
	 * @param RegisterSchema|null $table      The register and schema whose table to search, or null to scan.
	 *
	 * @return ObjectEntity
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findUnscoped(string|int $identifier, ?RegisterSchema $table=null): ObjectEntity;
}//end interface
