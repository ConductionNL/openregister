<?php

/**
 * FlowLookupInterface: one role of FlowMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Flow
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

namespace OCA\OpenRegister\Db\Flow;

use OCA\OpenRegister\Db\Flow;

/**
 * Find flows by uuid, by declared name, or by the trigger they listen to.
 *
 * A role of {@see \OCA\OpenRegister\Db\FlowMapperInterface}, which extends it.
 */
interface FlowLookupInterface {

	/**
	 * Find a flow by its public uuid. Not organisation-scoped.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return Flow The flow.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no such flow exists.
	 */
	public function findByUuid(string $uuid): Flow;

	/**
	 * The stored flow a schema declares under this name.
	 *
	 * @param string $name       The declared flow's name.
	 * @param string $schemaSlug The declaring schema's slug.
	 *
	 * @return Flow|null The flow, or null when none is stored.
	 */
	public function findDeclared(string $name, string $schemaSlug): ?Flow;

	/**
	 * The enabled flows wired to one trigger.
	 *
	 * @param TriggerLookup $lookup The catalog trigger id, the subject's register and schema slugs when
	 *                              object-scoped, and the organisation uuid to restrict to.
	 *
	 * @return array<int, Flow> The candidate flows.
	 */
	public function findByTrigger(TriggerLookup $lookup): array;
}//end interface
