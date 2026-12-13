<?php

/**
 * What an assembled upload passes through on its way to the object: the scan, then the file writer.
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
 * Bundles the file writer and the malware check an assembled upload goes through.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-large-file-uploads-in-parts-with-stated-boundaries-req-lfh-002
 */
final class ChunkedUploadOutput {

	/**
	 * Bundle the writer and the check.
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
