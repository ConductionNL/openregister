<?php

/**
 * NcOfficeConverterInterface
 *
 * Contract for the Nextcloud Office (Collabora Online / Code) document
 * conversion bridge (PDF and ODT), used by the export and report writers.
 * It was introduced for the PDF anonymisation ODT fallback, which was
 * removed unreached (#2339).
 *
 * The implementation lives outside this app (NC Office is an external
 * collaborator);
 * {@see \OCA\OpenRegister\Files\Service\File\Office\ConversionManagerConverter} is the binding.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File\Pdf\Fallback
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-pdf-report-rendering-must-go-through-the-office-server-and-copy-only-text
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File\Pdf\Fallback;

/**
 * Bidirectional PDF ↔ ODT conversion contract over NC Office.
 *
 * Implementations MAY raise `\RuntimeException` when the converter is
 * unreachable or returns a non-2xx status.
 *
 * Per ADR-005 implementations MUST NOT log document content; only file
 * sizes, MIME types, and structural error details.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File\Pdf\Fallback
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-pdf-report-rendering-must-go-through-the-office-server-and-copy-only-text
 */
interface NcOfficeConverterInterface {
	/**
	 * Whether the NC Office bridge is reachable + ready for conversion.
	 *
	 * A caller short-circuits when this returns false (treats as
	 * `validation_failed_after_fallback` without attempting a round-trip).
	 *
	 * @return bool True when NC Office is installed and reachable.
	 */
	public function isAvailable(): bool;

	/**
	 * Convert PDF bytes to ODT bytes via NC Office.
	 *
	 * @param string $pdfBytes Raw input PDF bytes.
	 *
	 * @return string Raw output ODT bytes.
	 *
	 * @throws \RuntimeException When the conversion fails for any reason.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-pdf-report-rendering-must-go-through-the-office-server-and-copy-only-text
	 */
	public function pdfToOdt(string $pdfBytes): string;

	/**
	 * Convert ODT bytes to PDF bytes via NC Office.
	 *
	 * @param string $odtBytes Raw input ODT bytes.
	 *
	 * @return string Raw output PDF bytes.
	 *
	 * @throws \RuntimeException When the conversion fails for any reason.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-pdf-report-rendering-must-go-through-the-office-server-and-copy-only-text
	 */
	public function odtToPdf(string $odtBytes): string;
}//end interface
