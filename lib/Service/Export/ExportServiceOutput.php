<?php

/**
 * The optional output services of ExportService: office conversion, reveal audit, house style and redaction.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export;

use OCA\OpenRegister\Kernel\Contracts\Files\OfficeDocumentConversionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AnonymousRedactionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ProcessRevealAuditInterface;

/**
 * The optional output services of an export. Each may be absent: PDF output then
 * refuses (no converter), no reveal is recorded (no audit), no house style applies, or a
 * public document withholds every nested `@self` (no redaction).
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ExportServiceOutput {

	/**
	 * Constructor.
	 *
	 * @param OfficeDocumentConversionInterface|null $officeConverter Office server conversion; PDF output needs it.
	 * @param ProcessRevealAuditInterface|null       $processAudit    Records, once per export, that it revealed audited values.
	 * @param DocumentStyleReader|null               $documentStyle   Reads the organisation's house style for PDF output.
	 * @param AnonymousRedactionInterface|null       $redaction       Redacts personal data from a public document's rows.
	 */
	public function __construct(
		public readonly ?OfficeDocumentConversionInterface $officeConverter = null,
		public readonly ?ProcessRevealAuditInterface $processAudit = null,
		public readonly ?DocumentStyleReader $documentStyle = null,
		public readonly ?AnonymousRedactionInterface $redaction = null,
	) {
	}//end __construct()
}//end class
