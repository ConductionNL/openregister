<?php

/**
 * ExportRunParts - the writing and the reading side of the export run record
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export;

use OCA\OpenRegister\Db\ExportRunMapperInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\IRootFolder;
use Psr\Log\LoggerInterface;

/**
 * Builds the writer and the reader of the export run record from the recorder's dependencies.
 */
class ExportRunParts {

	/**
	 * Writes the run records.
	 *
	 * @var ExportRunWriter
	 */
	public readonly ExportRunWriter $writer;

	/**
	 * Reads, hands out and sweeps the run records.
	 *
	 * @var ExportRunReader
	 */
	public readonly ExportRunReader $reader;

	/**
	 * Constructor.
	 *
	 * @param ExportRunMapperInterface $mapper     The runs.
	 * @param IRootFolder     $rootFolder Resolves a produced file.
	 * @param ITimeFactory    $time       The clock.
	 * @param LoggerInterface $logger     Logger.
	 */
	public function __construct(ExportRunMapperInterface $mapper, IRootFolder $rootFolder, ITimeFactory $time, LoggerInterface $logger) {
		$this->writer = new ExportRunWriter(mapper: $mapper, time: $time);
		$this->reader = new ExportRunReader(mapper: $mapper, rootFolder: $rootFolder, time: $time, logger: $logger);
	}//end __construct()
}//end class
