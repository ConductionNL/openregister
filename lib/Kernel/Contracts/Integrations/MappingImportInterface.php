<?php

/**
 * MappingImportInterface: the mapping writes a configuration import needs.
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

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * Finds, creates and updates mappings for a configuration import.
 *
 * Configuration's import handler writes the mappings a configuration carries;
 * Integrations stores them. The mapping mapper interface extends this port, so
 * every mapping mapper is one.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
interface MappingImportInterface {

	/**
	 * One mapping by id, uuid or slug.
	 *
	 * @param int|string $id             The mapping id, uuid or slug.
	 * @param bool       $includeNullOrg Whether a mapping without an organisation counts.
	 *
	 * @return Entity&JsonSerializable The mapping entity.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function find(int|string $id, bool $includeNullOrg = true): Entity&JsonSerializable;

	/**
	 * Create a mapping from its array form.
	 *
	 * @param array<string, mixed> $data The mapping.
	 *
	 * @return Entity&JsonSerializable The created mapping entity.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function createFromArray(array $data): Entity&JsonSerializable;

	/**
	 * Update a mapping from its array form.
	 *
	 * @param int                  $id   The mapping id.
	 * @param array<string, mixed> $data The new values.
	 *
	 * @return Entity&JsonSerializable The updated mapping entity.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function updateFromArray(int $id, array $data): Entity&JsonSerializable;

	/**
	 * Every mapping slug with its id.
	 *
	 * @param bool $includeNullOrg Include mappings with no organisation set.
	 *
	 * @return array<string,string> The mapping slugs with their ids.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flag, passed by name.
	 */
	public function getSlugToIdMap(bool $includeNullOrg = true): array;
}//end interface
