<?php

/**
 * OpenRegister flow definitions services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowVersionMapperInterface;

/**
 * The flow store and version services FlowDefinitions composes.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
final class FlowDefinitionsServices {
	/**
	 * Bundle the services.
	 *
	 * @param FlowMapperInterface         $mapper    Stores the flows.
	 * @param FlowServiceInterface        $flows     Reads a flow as the caller's organisation may, deletes one with its triggers.
	 * @param FlowVersionServiceInterface $versions  Publishes a flow's head.
	 * @param FlowVersionMapperInterface  $published Reads a flow's published version.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function __construct(
		public readonly FlowMapperInterface $mapper,
		public readonly FlowServiceInterface $flows,
		public readonly FlowVersionServiceInterface $versions,
		public readonly FlowVersionMapperInterface $published,
	) {
	}//end __construct()
}//end class
