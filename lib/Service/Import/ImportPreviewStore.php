<?php

/**
 * OpenRegister Import Preview Store
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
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

namespace OCA\OpenRegister\Service\Import;

use OCA\OpenRegister\Db\ImportPreviewMapperInterface;
use OCA\OpenRegister\Db\ImportPreviewRowMapperInterface;
use Psr\Log\LoggerInterface;

/**
 * Where a preview lives: the preview record, its per-row decisions, the source file it reads and the log.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */
final readonly class ImportPreviewStore {

	/**
	 * The file reader. It holds no state, so the store builds it itself.
	 *
	 * @var SourceRowReader
	 */
	public SourceRowReader $reader;

	/**
	 * Bundle the collaborators.
	 *
	 * @param ImportPreviewMapperInterface    $previewMapper Preview persistence.
	 * @param ImportPreviewRowMapperInterface $rowMapper     Per-row decision persistence.
	 * @param LoggerInterface                 $logger        Logger.
	 * @param ImportJobTracker|null           $tracker       The bulk job a running phase reports its progress to.
	 */
	public function __construct(
		public ImportPreviewMapperInterface $previewMapper,
		public ImportPreviewRowMapperInterface $rowMapper,
		public LoggerInterface $logger,
		public ?ImportJobTracker $tracker=null,
	) {
		$this->reader = new SourceRowReader();
	}//end __construct()
}//end class
