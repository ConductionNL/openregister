<?php

/**
 * What the record import endpoint reads an upload and maps its columns with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Import\RecordImport\ColumnMapper;
use OCA\OpenRegister\Service\Import\RecordImport\RecordFileReader;

/**
 * Bundles the file reader and the column mapper: reading an upload and proposing or confirming its mapping.
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */
final class RecordImportReading {

	/**
	 * Constructor.
	 *
	 * @param RecordFileReader $reader Reads the file's columns and format.
	 * @param ColumnMapper     $mapper Proposes and confirms the column mapping.
	 *
	 * @spec openspec/specs/widget-record-import/spec.md
	 */
	public function __construct(
		public readonly RecordFileReader $reader,
		public readonly ColumnMapper $mapper,
	) {
	}//end __construct()
}//end class
