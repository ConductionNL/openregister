<?php

/**
 * What an entity-read step asks a reader: which entity, and on whose behalf.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * One read of one entity.
 *
 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
 */
final class FlowEntityReadRequest {

	/**
	 * Constructor.
	 *
	 * @param string $entityType The entity type, like `integriq.source`.
	 * @param string $reference  The entity's reference: a slug, uuid or whatever the owning app resolves.
	 * @param string $actor      The account the run acts as (`runAs`, else who triggered it); empty for a run that acts as nobody.
	 */
	public function __construct(
		public readonly string $entityType,
		public readonly string $reference,
		public readonly string $actor,
	) {
	}//end __construct()
}//end class
