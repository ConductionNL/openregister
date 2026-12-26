<?php

/**
 * FlowOrganisationLookup: one flow by uuid within a named organisation, without a session.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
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
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Reads the flow row and checks it belongs to the named organisation; a flow of another
 * organisation answers the same "No such flow" as a missing one, so it is not an oracle.
 *
 * @spec openspec/changes/archive/2026-12-24-flow-lookup-without-session/specs/flow-engine/spec.md#requirement-a-flow-is-found-in-an-organisation-without-a-session
 */
final class FlowOrganisationLookup implements FlowOrganisationLookupInterface {

	/**
	 * Constructor.
	 *
	 * @param FlowMapperInterface $mapper Reads flow definitions.
	 */
	public function __construct(
		private readonly FlowMapperInterface $mapper,
	) {
	}//end __construct()

	/**
	 * The flow, when it exists and belongs to the organisation.
	 *
	 * @param string $uuid         The flow uuid.
	 * @param string $organisation The organisation uuid the flow must belong to.
	 *
	 * @return Flow The flow.
	 *
	 * @throws DoesNotExistException When there is no such flow in that organisation.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-lookup-without-session/specs/flow-engine/spec.md#requirement-a-flow-is-found-in-an-organisation-without-a-session
	 */
	#[\Override]
	public function findInOrganisation(string $uuid, string $organisation): Flow {
		$flow = $this->mapper->findByUuid($uuid);
		if ($flow->belongsTo($organisation) === false) {
			throw new DoesNotExistException('No such flow');
		}

		return $flow;
	}//end findInOrganisation()
}//end class
