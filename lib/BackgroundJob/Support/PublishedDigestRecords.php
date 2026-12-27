<?php

/**
 * OpenRegister published digest records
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

use OCA\OpenRegister\Db\FileDigestMapper;
use OCA\OpenRegister\Service\File\PublishedDigestService;

/**
 * The recorded digests of published files and the service that verifies them.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class PublishedDigestRecords {
	/**
	 * Bundle the services.
	 *
	 * @param FileDigestMapper       $digests The recorded file digests.
	 * @param PublishedDigestService $service Verifies a file against its recorded digest.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly FileDigestMapper $digests,
		public readonly PublishedDigestService $service,
	) {
	}//end __construct()
}//end class
