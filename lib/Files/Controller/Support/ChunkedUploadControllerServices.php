<?php

/**
 * The service bundle of the upload-in-parts API.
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

use OCA\OpenRegister\Service\File\ChunkedUploadService;
use Psr\Log\LoggerInterface;

/**
 * Bundles what ChunkedUploadController needs.
 *
 * @spec openspec/changes/archive/2026-12-05-large-file-handling/tasks.md#task-2-2
 */
final class ChunkedUploadControllerServices {

	/**
	 * Bundle the services.
	 *
	 * @param ChunkedUploadService        $uploads The upload sessions.
	 * @param ChunkedUploadAccessServices $guards  The object rule, the write guard and the signed-in caller.
	 * @param ChunkedUploadIoServices     $io      The raw body reader and the file formatter.
	 * @param LoggerInterface             $logger  Logger.
	 *
	 * @spec openspec/changes/archive/2026-12-05-large-file-handling/tasks.md#task-2-2
	 */
	public function __construct(
		public readonly ChunkedUploadService $uploads,
		public readonly ChunkedUploadAccessServices $guards,
		public readonly ChunkedUploadIoServices $io,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
