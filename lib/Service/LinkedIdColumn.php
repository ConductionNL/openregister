<?php

/**
 * LinkedIdColumn: the linked ids of one type, as an entity column holds them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * The ids of one linked entity type that {@see LinkedEntityService} writes into
 * an object's, register's or schema's column of that type.
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */
final class LinkedIdColumn {

	/**
	 * Name the column and its ids.
	 *
	 * @param string             $type The linked entity type (e.g. 'mail', 'notes'), the column it lives in.
	 * @param array<int, string> $ids  The linked ids the column holds.
	 */
	public function __construct(
		public readonly string $type,
		public readonly array $ids,
	) {
	}//end __construct()

	/**
	 * Write the ids into the entity's column of this type, through its setter.
	 *
	 * @param object $entity The object, register or schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md#requirement-metadata-columns-on-entity-tables
	 */
	public function storeOn(object $entity): void {
		$setter = 'set' . ucfirst($this->type);
		$entity->$setter($this->ids);
	}//end storeOn()
}//end class
