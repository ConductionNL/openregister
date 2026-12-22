<?php

/**
 * The schemas a register links.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * Loads the schemas a register links, in link order, skipping the ones that no longer exist.
 *
 * @spec openspec/specs/upgrade-performance/spec.md#requirement-reading-many-schemas-by-id-loads-them-in-one-query
 */
final class RegisterLinkedSchemas {

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemaMapper The schema mapper the linked schemas are read from.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
	) {
	}//end __construct()

	/**
	 * Fetch each schema a register links, skipping the ones that no longer exist.
	 *
	 * Uses $_multitenancy=false to bypass the organisation filter: the register
	 * has already passed access checks, so schemas linked to an accessible
	 * register can always be found.
	 *
	 * @param array $schemaIds The register's schema ids.
	 * @param bool  $rbac      Whether to apply RBAC filtering to each schema.
	 *
	 * @return Schema[] The schemas found, in link order.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-reading-many-schemas-by-id-loads-them-in-one-query
	 */
	public function find(array $schemaIds, bool $rbac): array {
		$this->schemaMapper->preloadUnfiltered(ids: array_map('intval', $schemaIds));
		$schemas = [];
		foreach ($schemaIds as $schemaId) {
			try {
				$schemas[] = $this->schemaMapper->find(id: (int)$schemaId, _extend: [], _rbac: $rbac, _multitenancy: false);
			} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
				// Schema not found, skip it (similar to RegistersController behavior).
				continue;
			}
		}

		return $schemas;
	}//end find()
}//end class
