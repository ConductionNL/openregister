<?php
/**
 * FlowDefinitionVersions: the version services FlowDefinitions publishes and reads through.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowVersionMapperInterface;

/**
 * The flow version service and the published-version reader, as one readonly bundle.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
final class FlowDefinitionVersions {
	/**
	 * Bundle the services.
	 *
	 * @param FlowVersionServiceInterface $service   Publishes a flow's head.
	 * @param FlowVersionMapperInterface  $published Reads a flow's published version.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly FlowVersionServiceInterface $service,
		public readonly FlowVersionMapperInterface $published,
	) {
	}//end __construct()
}//end class
