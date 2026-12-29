<?php

/**
 * OpenRegister object export lookups
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The container the object export API resolves its collaborators from, and the logger of a failed lookup.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/configuration.md
 */
final class ObjectExportLookups {
	/**
	 * Bundle the services.
	 *
	 * @param ContainerInterface $container Resolves the right service, the recorders and the public export.
	 * @param LoggerInterface    $logger    Logs an unresolvable collaborator.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/configuration.md
	 */
	public function __construct(
		public readonly ContainerInterface $container,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
