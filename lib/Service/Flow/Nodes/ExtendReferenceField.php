<?php

/**
 * One configured field of an extend-references run, and the identity its references are read as.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCP\IUser;

/**
 * The field path being extended and the acting identity whose rights bound the reads.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */
final class ExtendReferenceField
{

	/**
	 * Constructor.
	 *
	 * @param IUser  $owner    The acting identity.
	 * @param string $property The field path, for messages.
	 */
	public function __construct(
		public readonly IUser $owner,
		public readonly string $property,
	) {
	}//end __construct()
}//end class
