<?php

/**
 * TagPorts — the object path the tag step runs under and the check that it may update each object.
 *
 * Both answer for the run's identity, so the person's rights apply.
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
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectUpdateRightsInterface;

/**
 * The object path and the update-rights check of the tag step.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class TagPorts {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface   $objects Runs the step as the run identity, RBAC-enforcing.
	 * @param ObjectUpdateRightsInterface $rights  Answers whether the run identity may update a target.
	 */
	public function __construct(
		public readonly ObjectOperationsInterface $objects,
		public readonly ObjectUpdateRightsInterface $rights,
	) {
	}//end __construct()
}//end class
