<?php

/**
 * What the upload-in-parts API reads and answers with.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Files\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-large-file-handling/tasks.md#task-2-2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller\Support;

use OCA\OpenRegister\Service\FileReaderInterface;

/**
 * Bundles the raw body reader and the file formatter of ChunkedUploadController.
 *
 * @spec openspec/changes/archive/2026-12-05-large-file-handling/tasks.md#task-2-2
 */
final class ChunkedUploadIoServices {

	/**
	 * Bundle the services.
	 *
	 * @param RawRequestBody      $body       The raw body of a part.
	 * @param FileReaderInterface $fileReader Formats the created file as the file API does.
	 *
	 * @spec openspec/changes/archive/2026-12-05-large-file-handling/tasks.md#task-2-2
	 */
	public function __construct(
		public readonly RawRequestBody $body,
		public readonly FileReaderInterface $fileReader,
	) {
	}//end __construct()
}//end class
