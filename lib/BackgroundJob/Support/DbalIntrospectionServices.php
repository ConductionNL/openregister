<?php

/**
 * OpenRegister database introspection services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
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

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\Kernel\Contracts\Core\ConnectedSourcesInterface;
use OCA\OpenRegister\Service\Dbal\DatabaseIntrospectionServiceInterface;

/**
 * The connected database sources and the service that introspects them.
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */
final class DbalIntrospectionServices {
	/**
	 * Bundle the services.
	 *
	 * @param ConnectedSourcesInterface             $sources              Loads database sources.
	 * @param DatabaseIntrospectionServiceInterface $introspectionService Re-introspects a source and applies diffs.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function __construct(
		public readonly ConnectedSourcesInterface $sources,
		public readonly DatabaseIntrospectionServiceInterface $introspectionService,
	) {
	}//end __construct()
}//end class
