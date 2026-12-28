<?php

/**
 * OpenRegister database-source services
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

use OCA\OpenRegister\Kernel\Contracts\Core\DatabaseIntrospectionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DbalConnectionsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\QueryPreviewInterface;

/**
 * The services the sources API reads a database source with: its connection, its introspection and the query preview.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
final class SourcesDatabase {
	/**
	 * Bundle the services.
	 *
	 * @param DbalConnectionsInterface       $connectionFactory    Opens read-only DBAL connections for database sources
	 * @param DatabaseIntrospectionInterface $introspectionService Introspects a database source into a virtual register
	 * @param QueryPreviewInterface          $queryPreview         Previews a query-backed schema's SQL
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function __construct(
		public readonly DbalConnectionsInterface $connectionFactory,
		public readonly DatabaseIntrospectionInterface $introspectionService,
		public readonly QueryPreviewInterface $queryPreview,
	) {
	}//end __construct()
}//end class
