<?php
/**
 * SettingsUpdateAuditInterface: puts a settings write on the audit trail.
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
 * The one call other areas make on Core's settings auditor: record a write
 * of an app's settings, one row per changed key, with secret values masked.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
interface SettingsUpdateAuditInterface {

	/**
	 * Record a settings write, one row per changed key. Never throws.
	 *
	 * @param string               $app        The app whose settings changed.
	 * @param array<string, mixed> $before     The stored settings.
	 * @param array<string, mixed> $after      The settings written.
	 * @param array<int, string>   $secretKeys Keys declared secret.
	 *
	 * @return int How many rows were written.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function recordUpdate(string $app, array $before, array $after, array $secretKeys = []): int;
}//end interface
