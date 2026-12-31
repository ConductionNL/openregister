<?php

/**
 * OpenRegister entity relation decision store
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCP\IDBConnection;

/**
 * The relation row store and the connection whose transaction spans the row and its audit entry.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class EntityRelationDecisionStore {
	/**
	 * Bundle the store.
	 *
	 * @param EntityRelationMapper $mapper Stores the relation row.
	 * @param IDBConnection        $db     The connection whose transaction spans the row and its audit entry.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function __construct(
		public readonly EntityRelationMapper $mapper,
		public readonly IDBConnection $db,
	) {
	}//end __construct()
}//end class
