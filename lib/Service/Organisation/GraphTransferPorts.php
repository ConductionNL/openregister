<?php

/**
 * OpenRegister Graph Transfer Ports
 *
 * The ports a graph transfer reads and saves the objects through.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Organisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-an-object-graph-moves-between-organisations-under-a-per-type-policy-req-sle-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Organisation;

use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Relation\RelationGraphServiceInterface;

/**
 * The read and save side of ObjectGraphTransfer.
 *
 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-an-object-graph-moves-between-organisations-under-a-per-type-policy-req-sle-002
 */
final class GraphTransferPorts {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface     $objects       Reads and saves the objects.
	 * @param RelationGraphServiceInterface $graphs        The bounded relation walk.
	 * @param OrganisationMapperInterface   $organisations Resolves the target organisation.
	 * @param SchemaMapperInterface         $schemas       The schema a copy is built for.
	 */
	public function __construct(
		public readonly ObjectOperationsInterface $objects,
		public readonly RelationGraphServiceInterface $graphs,
		public readonly OrganisationMapperInterface $organisations,
		public readonly SchemaMapperInterface $schemas,
	) {
	}//end __construct()
}//end class
