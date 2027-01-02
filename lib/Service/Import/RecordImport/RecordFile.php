<?php

/**
 * RecordFile: the record file a record import reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import\RecordImport
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import\RecordImport;

/**
 * The record file and its format.
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */
final class RecordFile {

	/**
	 * Constructor.
	 *
	 * @param string $path   The record file.
	 * @param string $format One of the RecordFileReader format constants.
	 */
	public function __construct(
		public readonly string $path,
		public readonly string $format,
	) {
	}//end __construct()
}//end class
