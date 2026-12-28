<?php

/**
 * UrlFileIntake
 *
 * What UrlFileSource takes a file in with: the guarded fetch, the upload checks and the upload ceiling.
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

use OCA\OpenRegister\Kernel\Contracts\UploadCeilingInterface;

/**
 * What UrlFileSource takes a file in with: the guarded fetch, the upload checks and the upload ceiling.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final readonly class UrlFileIntake {
	/**
	 * Bundle the collaborators.
	 *
	 * @param UrlFileFetcher         $fetcher       The shared fetch behind the address guard.
	 * @param FileValidationHandler  $validator     The upload checks every file passes.
	 * @param UploadCeilingInterface $uploadCeiling The instance's upload ceiling.
	 */
	public function __construct(
		public UrlFileFetcher $fetcher,
		public FileValidationHandler $validator,
		public UploadCeilingInterface $uploadCeiling,
	) {
	}//end __construct()
}//end class
