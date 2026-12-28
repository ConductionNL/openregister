<?php
/**
 * MappingWritesInterface: creates and updates the stored mappings a configuration import carries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

use OCP\AppFramework\Db\Entity;

/**
 * Writes the stored mappings of a configuration import.
 *
 * The import (Configuration) creates and updates mappings; Integrations keeps
 * them and binds its mapper in its own map. Each method returns the stored
 * mapping as an Entity; the Db mapper interface narrows it to Mapping.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
interface MappingWritesInterface {

	/**
	 * Store a new mapping.
	 *
	 * @param array<string, mixed> $data The mapping fields.
	 *
	 * @return Entity The stored mapping.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function createFromArray(array $data): Entity;

	/**
	 * Update a stored mapping.
	 *
	 * @param int                  $id   The mapping id.
	 * @param array<string, mixed> $data The fields to change.
	 *
	 * @return Entity The updated mapping.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function updateFromArray(int $id, array $data): Entity;

	/**
	 * Find a stored mapping by id.
	 *
	 * @param int|string $id             The mapping id.
	 * @param bool       $includeNullOrg Whether mappings without an organisation count.
	 *
	 * @return Entity The mapping.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flag (tenancy), passed by name.
	 */
	public function find(int|string $id, bool $includeNullOrg = true): Entity;

	/**
	 * Every stored mapping's slug with its id.
	 *
	 * @param bool $includeNullOrg Whether mappings without an organisation count.
	 *
	 * @return array<string,string> Slug => id.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flag (tenancy), passed by name.
	 */
	public function getSlugToIdMap(bool $includeNullOrg = true): array;
}//end interface
