<?php

/**
 * RecordImportRequest: what a record import writes, and where.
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

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * The file, its format, the register and schema it goes into, and the confirmed mapping.
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */
final class RecordImportRequest {

	/**
	 * The record file.
	 *
	 * @var string
	 */
	public readonly string $path;

	/**
	 * One of the RecordFileReader format constants.
	 *
	 * @var string
	 */
	public readonly string $format;

	/**
	 * The register.
	 *
	 * @var Register
	 */
	public readonly Register $register;

	/**
	 * The schema.
	 *
	 * @var Schema
	 */
	public readonly Schema $schema;

	/**
	 * Constructor.
	 *
	 * @param RecordFile         $file        The record file and its format.
	 * @param RecordImportTarget $target      The register and schema the records go into.
	 * @param ConfirmedMapping   $mapping     The confirmed column mapping.
	 * @param string|null        $progressKey The ImportProgress key to report the rows read under, or null for none.
	 */
	public function __construct(
		RecordFile $file,
		RecordImportTarget $target,
		public readonly ConfirmedMapping $mapping,
		public readonly ?string $progressKey = null,
	) {
		$this->path     = $file->path;
		$this->format   = $file->format;
		$this->register = $target->register;
		$this->schema   = $target->schema;
	}//end __construct()
}//end class
