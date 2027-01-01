<?php

/**
 * MagicTableResaveInterface: walking every magic table and re-saving its objects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaPairsInterface;
use OCP\AppFramework\Db\Entity;

/**
 * The magic tables as a size recalculation walks them: every register/schema pair,
 * the objects of one pair's table, and the re-save that recomputes an object's size.
 *
 * Core's MagicMapperInterface extends this port, so the MagicMapper binding serves it;
 * the dashboard's size recalculation (Search) types against it.
 *
 * @spec exclude Contract for the dashboard size recalculation; no behaviour of its own
 */
interface MagicTableResaveInterface extends RegisterSchemaPairsInterface {

	/**
	 * Find all objects in a register+schema table.
	 *
	 * @param RegisterSchema $table   The register and schema whose table to use.
	 * @param ListQuery      $listing The limit (unbounded, the default, for all rows), offset, filters and sort.
	 *
	 * @return ObjectEntity[]
	 *
	 * @psalm-return list<ObjectEntity>
	 *
	 * @spec exclude Contract for the dashboard size recalculation; no behaviour of its own
	 */
	public function findAllInRegisterSchemaTable(RegisterSchema $table, ListQuery $listing=new ListQuery(limit: ListQuery::UNBOUNDED)): array;

	/**
	 * Update an object entity with event dispatching.
	 *
	 * @param Entity            $entity    The entity to update.
	 * @param Register|null     $register  Optional register for routing.
	 * @param Schema|null       $schema    Optional schema for routing.
	 * @param ObjectEntity|null $oldEntity Old entity for comparison.
	 *
	 * @return Entity The updated entity.
	 *
	 * @spec exclude Contract for the dashboard size recalculation; no behaviour of its own
	 */
	public function update(Entity $entity, ?Register $register = null, ?Schema $schema = null, ?ObjectEntity $oldEntity = null): Entity;
}//end interface
