<?php

/**
 * OpenRegister sources harvesting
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

/**
 * The harvest side of the sources API: fetching a source and writing it.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
final class SourcesHarvesting {
	/**
	 * Bundle the services.
	 *
	 * @param SourcesFetching $fetching The transport lookup and the harvest pipeline
	 * @param SourcesWriting  $writing  The source writer and the flow starter
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function __construct(
		public readonly SourcesFetching $fetching,
		public readonly SourcesWriting $writing,
	) {
	}//end __construct()
}//end class
