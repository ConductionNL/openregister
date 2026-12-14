<?php

/**
 * The services the import preview job runs its preview and commit phases with.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\Db\ImportPreviewFinderInterface;
use OCA\OpenRegister\Service\Import\ImportJobTracker;
use OCA\OpenRegister\Service\Import\ImportPreviewServiceInterface;
use Psr\Log\LoggerInterface;

/**
 * Where the previews are, the preview lifecycle, the logger and the bulk job each phase runs as.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final readonly class ImportPreviewJobServices {
	/**
	 * Bundle the services.
	 *
	 * @param ImportPreviewFinderInterface  $previewMapper Preview persistence.
	 * @param ImportPreviewServiceInterface $service       The preview lifecycle.
	 * @param LoggerInterface               $logger        Logger.
	 * @param ImportJobTracker|null         $tracker       The bulk job each phase runs as.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function __construct(
		public ImportPreviewFinderInterface $previewMapper,
		public ImportPreviewServiceInterface $service,
		public LoggerInterface $logger,
		public ?ImportJobTracker $tracker=null,
	) {
	}//end __construct()
}//end class
