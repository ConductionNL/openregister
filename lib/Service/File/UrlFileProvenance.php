<?php

/**
 * UrlFileProvenance
 *
 * Where UrlFileSource keeps a fetched file's origin: the metadata store and the clock.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\FilesMetadata\IFilesMetadataManager;

/**
 * Where UrlFileSource keeps a fetched file's origin: the metadata store and the clock.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final readonly class UrlFileProvenance {
	/**
	 * Bundle the collaborators.
	 *
	 * @param IFilesMetadataManager $metadataManager Where the provenance is kept.
	 * @param ITimeFactory          $timeFactory     The clock.
	 */
	public function __construct(
		public IFilesMetadataManager $metadataManager,
		public ITimeFactory $timeFactory,
	) {
	}//end __construct()
}//end class
