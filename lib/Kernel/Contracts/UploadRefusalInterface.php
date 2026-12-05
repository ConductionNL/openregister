<?php
/**
 * UploadRefusalInterface: an upload refused with its own HTTP status and body
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use Throwable;

/**
 * An upload refused before anything was written, carrying the answer to give.
 *
 * The malware scan refuses with 422 (infected, or an archive member that could
 * not be scanned) or 503 (no scan could be made). A caller outside file
 * handling answers with status() and body() as they are, so every upload path
 * refuses the same way.
 *
 * @spec openspec/changes/upload-malware-scan/specs/file-actions/spec.md#requirement-every-upload-is-scanned-by-files_antivirus-and-without-it-nothing-is-accepted-req-ums-001
 */
interface UploadRefusalInterface extends Throwable {

	/**
	 * The HTTP status to answer with.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/upload-malware-scan/specs/file-actions/spec.md#requirement-every-upload-is-scanned-by-files_antivirus-and-without-it-nothing-is-accepted-req-ums-001
	 */
	public function status(): int;

	/**
	 * The response body.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/upload-malware-scan/specs/file-actions/spec.md#requirement-every-upload-is-scanned-by-files_antivirus-and-without-it-nothing-is-accepted-req-ums-001
	 */
	public function body(): array;
}//end interface
