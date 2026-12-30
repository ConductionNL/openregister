<?php

/**
 * The checks an object-write step applies besides its own: the save's validation and the owner assignment.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriteValidationInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RecordOwnerAssignmentInterface;

/**
 * The validation a dry run's simulated write passes and the rules for assigning an owner, each
 * null when this OpenRegister does not have it.
 *
 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
 */
final class ObjectWriteChecks {
	/**
	 * Bundle the services.
	 *
	 * @param ObjectWriteValidationInterface|null $validator Validates a dry run's simulated write as the real save does.
	 * @param RecordOwnerAssignmentInterface|null $ownership Decides who may assign an owner, and moves an existing object to one.
	 */
	public function __construct(
		public readonly ObjectWriteValidationInterface|null $validator = null,
		public readonly RecordOwnerAssignmentInterface|null $ownership = null,
	) {
	}//end __construct()
}//end class
