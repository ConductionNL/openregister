<?php

/**
 * LinkPorts — the object write path and the handoff engine the link step writes through.
 *
 * Both act as the run's identity, so the person's rights apply.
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
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-two-built-in-nodes-cover-transitions-and-linked-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectHandoffInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

/**
 * The two write paths of the link step.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-two-built-in-nodes-cover-transitions-and-linked-objects
 */
final class LinkPorts {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects  The object write path.
	 * @param ObjectHandoffInterface    $handoffs The handoff engine.
	 */
	public function __construct(
		public readonly ObjectOperationsInterface $objects,
		public readonly ObjectHandoffInterface $handoffs,
	) {
	}//end __construct()
}//end class
