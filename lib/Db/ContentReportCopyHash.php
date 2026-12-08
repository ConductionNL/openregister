<?php

/**
 * OpenRegister ContentReportCopyHash
 *
 * The checksum over a content report copy.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * The checksum over a content report copy.
 *
 * A pure function with no state and no collaborators, reached by name from the
 * content report service when it files a report (listed in phpmd.xml
 * StaticAccess). Split out of the ContentReport entity, whose hashCopy()
 * delegates here and which checks its stored hash against it.
 *
 * @category Service
 * @package  OCA\OpenRegister\Db
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
 */
final class ContentReportCopyHash {

	/**
	 * The checksum over a copy.
	 *
	 * @param array<string, mixed> $copy The frozen content.
	 *
	 * @return string The SHA-256 hex digest.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function of(array $copy): string {
		return hash('sha256', (string)json_encode($copy, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
	}//end of()
}//end class
