<?php
/**
 * ExecutableContentScreenInterface: tells whether an upload's name or bytes look executable.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The executable-content checks an upload passes: a dangerous extension, an
 * executable signature at offset 0, a script shebang, an embedded PHP tag.
 *
 * Core owns the checks, because the object-save file property runs them too.
 * The Files upload validation reads them through this port, so it does not
 * name Core's detector. It only detects and reports: callers throw and log
 * in their own words.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
interface ExecutableContentScreenInterface {

	/**
	 * Whether an extension (lower case, without the dot) is never accepted as an upload.
	 *
	 * @param string $extension The extension, for example `exe`.
	 *
	 * @return bool True when uploads with this extension are refused.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function isDangerousExtension(string $extension): bool;

	/**
	 * The executable format whose signature the content starts with, if any.
	 *
	 * @param string $content The file content.
	 *
	 * @return string|null A readable name of the format, or null when none matches.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function matchExecutableSignature(string $content): ?string;

	/**
	 * Whether the content starts with a script shebang.
	 *
	 * @param string $content The file content.
	 *
	 * @return bool True for a shebang.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function hasScriptShebang(string $content): bool;

	/**
	 * Whether the content carries an embedded PHP tag where one is checked for.
	 *
	 * @param string $content  The file content.
	 * @param string $fileName The file name.
	 *
	 * @return bool True when a PHP tag is found.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function containsEmbeddedPhpTag(string $content, string $fileName): bool;

	/**
	 * Whether this file is scanned for an embedded PHP tag at all.
	 *
	 * @param string $content  The file content.
	 * @param string $fileName The file name.
	 *
	 * @return bool True when the scan runs.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function shouldScanForEmbeddedPhp(string $content, string $fileName): bool;

	/**
	 * The binary content type the leading bytes show, if any.
	 *
	 * @param string $content The file content.
	 *
	 * @return string|null The MIME type, or null when the bytes are not a known binary format.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function sniffBinaryContentType(string $content): ?string;

	/**
	 * Whether the file's extension is always scanned, whatever its bytes.
	 *
	 * @param string $fileName The file name.
	 *
	 * @return bool True when the extension is always scanned.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function hasAlwaysScannedExtension(string $fileName): bool;
}//end interface
