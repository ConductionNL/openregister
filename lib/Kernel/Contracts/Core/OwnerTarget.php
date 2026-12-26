<?php

/**
 * OwnerTarget: the object whose owner a caller outside Core asks about or changes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;

/**
 * An object with its register and schema, as {@see RecordOwnerAssignmentInterface} takes it.
 *
 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
 */
final class OwnerTarget {

	/**
	 * Constructor.
	 *
	 * @param RegisterSchema $scope  The object's register and schema.
	 * @param ObjectEntity   $object The stored object, or the object a create would write.
	 */
	public function __construct(
		public readonly RegisterSchema $scope,
		public readonly ObjectEntity $object,
	) {
	}//end __construct()
}//end class
