<?php

/**
 * Folder ids and object counts across every magic table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use RuntimeException;

/**
 * The file folders of objects by organisation or uuid, and an organisation's object count.
 *
 * Every method is described on the implementation of MagicCrossTableReaderInterface.
 */
interface MagicFolderLookupInterface {

	/**
	 * The file ids of the object folders that belong to one organisation.
	 *
	 * Scans every magic table for live rows whose `_organisation` is the given
	 * uuid and returns their distinct numeric `_folder` values. Not narrowed to
	 * a caller: it measures the organisation, and the caller decides who may
	 * see the measurement.
	 *
	 * @param string $organisationUuid The organisation uuid.
	 *
	 * @return list<int> The folder file ids.
	 *
	 * @throws RuntimeException When a table could not be read: a sum over the tables that could be read would
	 *                           be too low and look measured, so the whole measurement fails (and is logged).
	 *
	 * @spec openspec/specs/organisation-usage-measured/spec.md
	 */
	public function findFolderIdsByOrganisation(string $organisationUuid): array;

	/**
	 * The stored folder file id of each live object, by uuid.
	 *
	 * @param string[] $uuids The object uuids.
	 *
	 * @return array<string, int> Uuid => folder file id; objects without a numeric folder are absent.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function findFolderIdsByUuids(array $uuids): array;

	/**
	 * Count an organisation's live objects across the magic tables, of the
	 * given schemas only when ids are given.
	 *
	 * A table that cannot be read fails the count after the scan, naming the
	 * tables, so a caller never shows a figure that is too low.
	 *
	 * @param string          $organisationUuid The organisation.
	 * @param array<int, int> $schemaIds        The schemas to count; empty counts every schema.
	 *
	 * @return int The number of live objects.
	 *
	 * @throws RuntimeException When a table could not be read.
	 *
	 * @spec openspec/specs/organisation-quota/spec.md#requirement-an-organisation-quota-limits-its-users-and-its-objects
	 */
	public function countObjectsByOrganisation(string $organisationUuid, array $schemaIds=[]): int;
}//end interface
