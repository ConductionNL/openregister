<?php

/**
 * OpenRegister sources domain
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

use OCA\OpenRegister\Kernel\Contracts\StoredFlowWriterInterface;
use OCA\OpenRegister\Service\Sync\SourceService;

/**
 * The domain services of the sources API.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
final class SourcesDomain {
	/**
	 * Bundle the services.
	 *
	 * @param SourcesHarvest                 $harvest       Resolves a source type's transport and runs the harvest pipeline
	 * @param SourcesDatabase                $database      Connects to, introspects and previews database sources
	 * @param SourceService|null             $sourceService Validates and writes sources and their flows (null: raw mapper writes)
	 * @param StoredFlowWriterInterface|null $flows         Starts a scheduled source's flow on "sync now" (null: inline run)
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function __construct(
		public readonly SourcesHarvest $harvest,
		public readonly SourcesDatabase $database,
		public readonly ?SourceService $sourceService = null,
		public readonly ?StoredFlowWriterInterface $flows = null,
	) {
	}//end __construct()
}//end class
