<?php
/**
 * MappingImportStoreInterface: what a configuration import needs of the stored mappings.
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
 * Create, update, find and list mappings by slug for a configuration import.
 *
 * The mappings belong to Integrations; Configuration imports them through this
 * port, so it names no mapping entity of its own. A mapping comes back as an
 * entity that serialises to its JSON (`id`, `slug`, `version`, ...).
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
interface MappingImportStoreInterface {

	/**
	 * Store a new mapping from its imported fields.
	 *
	 * @param array<string, mixed> $data The mapping fields.
	 *
	 * @return Entity&JsonSerializable The stored mapping.
	 *
	 * @throws \Exception When it cannot be stored.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function createFromArray(array $data): Entity&JsonSerializable;

	/**
	 * Overwrite a stored mapping with imported fields.
	 *
	 * @param int                  $id   The mapping id.
	 * @param array<string, mixed> $data The mapping fields.
	 *
	 * @return Entity&JsonSerializable The updated mapping.
	 *
	 * @throws \Exception When it cannot be updated.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function updateFromArray(int $id, array $data): Entity&JsonSerializable;

	/**
	 * The mapping with this id, uuid or slug.
	 *
	 * @param int|string $id             The id, uuid or slug.
	 * @param bool       $includeNullOrg Whether mappings without an organisation count.
	 *
	 * @return Entity&JsonSerializable The mapping.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no mapping matches.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function find(int|string $id, bool $includeNullOrg = true): Entity&JsonSerializable;

	/**
	 * Every mapping's slug with its id.
	 *
	 * @param bool $includeNullOrg Whether mappings without an organisation count.
	 *
	 * @return array<string, string> Slug to id.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function getSlugToIdMap(bool $includeNullOrg = true): array;
}//end interface
