<?php

/**
 * How an assembled upload becomes a file on its object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-large-file-uploads-in-parts-with-stated-boundaries-req-lfh-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Kernel\Contracts\UploadMalwareCheckInterface;
use OCA\OpenRegister\Service\FileWriterInterface;

/**
 * Bundles the file writer and the malware check the assembled bytes pass first.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-large-file-uploads-in-parts-with-stated-boundaries-req-lfh-002
 */
final class ChunkedUploadWriter {

	/**
	 * Bundle the services.
	 *
	 * @param FileWriterInterface              $files        Creates the assembled file on the object.
	 * @param UploadMalwareCheckInterface|null $malwareCheck Scans the assembled file before it is written; without it the upload is refused.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-large-file-uploads-in-parts-with-stated-boundaries-req-lfh-002
	 */
	public function __construct(
		public readonly FileWriterInterface $files,
		public readonly ?UploadMalwareCheckInterface $malwareCheck = null,
	) {
	}//end __construct()
}//end class
