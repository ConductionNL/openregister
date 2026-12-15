<?php

/**
 * Core port: shaping and rendering an audit trail export.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use InvalidArgumentException;

/**
 * Turns (masked) audit entries into export rows and renders them as a file.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-be-exportable-for-compliance-audits
 */
interface AuditExportFormatterInterface {

	/**
	 * Export rows of (masked) audit entries.
	 *
	 * @param array<int, mixed>    $entries Audit entries (AuditTrail entities or arrays).
	 * @param array<string, mixed> $config  includeChanges (default true), includeMetadata (default false).
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-be-exportable-for-compliance-audits
	 */
	public function rows(array $entries, array $config): array;

	/**
	 * Render rows as a file in one of csv, json, xml, txt (case-insensitive).
	 *
	 * @param string                           $format The format.
	 * @param array<int, array<string, mixed>> $rows   The rows.
	 *
	 * @return array{content: bool|string, filename: string, contentType: string} The file.
	 *
	 * @throws InvalidArgumentException When the format is not supported.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-be-exportable-for-compliance-audits
	 */
	public function render(string $format, array $rows): array;
}//end interface
