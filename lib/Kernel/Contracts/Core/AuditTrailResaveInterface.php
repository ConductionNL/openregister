<?php

/**
 * AuditTrailResaveInterface: listing audit trail rows and re-saving one.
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

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\Entity;

/**
 * The audit trail as a size recalculation walks it: the rows a listing matches,
 * and the re-save that recomputes a row's size.
 *
 * Core's AuditTrailMapperInterface extends this port, so the shared audit trail
 * mapper serves it; the dashboard's size recalculation (Search) types against it.
 *
 * @spec exclude Contract for the dashboard size recalculation; no behaviour of its own
 */
interface AuditTrailResaveInterface {

	/**
	 * The audit trails a listing matches.
	 *
	 * @param ListQuery $query The limit, offset, filters, sort and search.
	 *
	 * @return AuditTrail[]
	 *
	 * @psalm-return list<AuditTrail>
	 *
	 * @spec exclude Contract for the dashboard size recalculation; no behaviour of its own
	 */
	public function findTrail(ListQuery $query): array;

	/**
	 * Update an audit trail row.
	 *
	 * @param Entity $entity The audit trail to update.
	 *
	 * @return AuditTrail The updated entity.
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 *
	 * @spec exclude Contract for the dashboard size recalculation; no behaviour of its own
	 */
	public function update(Entity $entity): AuditTrail;
}//end interface
