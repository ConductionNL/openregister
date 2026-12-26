<?php

/**
 * FlowOrganisationLookupInterface: find one flow in a named organisation, without a session.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Find a flow by uuid within the organisation the caller names, for background callers
 * (occ, cron, a scheduled flow) that have no session and so no active organisation.
 *
 * {@see FlowCatalogueInterface::find()} scopes to the session's active organisation and
 * answers "No such flow" without one. This lookup is scoped to the organisation the caller
 * passes instead, typically the organisation of the object that references the flow. It is
 * for background paths only: a request must go through the catalogue, which applies the
 * caller's own access.
 *
 * @spec openspec/changes/archive/2026-12-24-flow-lookup-without-session/specs/flow-engine/spec.md#requirement-a-flow-is-found-in-an-organisation-without-a-session
 */
interface FlowOrganisationLookupInterface {

	/**
	 * The flow, when it exists and belongs to the organisation.
	 *
	 * @param string $uuid         The flow uuid.
	 * @param string $organisation The organisation uuid the flow must belong to.
	 *
	 * @return Flow The flow.
	 *
	 * @throws DoesNotExistException When there is no such flow in that organisation.
	 */
	public function findInOrganisation(string $uuid, string $organisation): Flow;
}//end interface
