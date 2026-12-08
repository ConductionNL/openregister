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

use OCA\OpenRegister\Kernel\Contracts\Files\OfficeDocumentConversionInterface;

/**
 * Bidirectional PDF ↔ ODT conversion contract over NC Office.
 *
 * The operations are declared on the Kernel port this interface extends.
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
interface NcOfficeConverterInterface extends OfficeDocumentConversionInterface {
}//end interface
