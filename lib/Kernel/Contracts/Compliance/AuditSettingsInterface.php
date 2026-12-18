<?php
/**
 * AuditSettingsInterface: the security-relevant settings the audit trail announces, as the settings pages need them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Compliance
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Compliance;

/**
 * What the settings pages ask the audit trail about the settings it watches.
 *
 * The audit trail (Compliance) knows which settings are security relevant,
 * which are secret, how they are labelled and who may see read events; the
 * settings pages (Configuration) snapshot before a save and announce after it.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */
interface AuditSettingsInterface {

	/**
	 * The app config key holding the JSON list of groups allowed to see read events.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public const READ_EVENTS_VISIBLE_TO_KEY = 'audit.readEventsVisibleTo';

	/**
	 * The current value of every security-relevant setting, keyed by path; empty when unreadable.
	 *
	 * @return array<string, mixed> The values.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function snapshot(): array;

	/**
	 * Tell the administrators about every security-relevant setting that changed.
	 *
	 * @param array<string, mixed> $before The snapshot before the save.
	 * @param array<string, mixed> $after  The snapshot after the save.
	 *
	 * @return integer The number of notifications sent.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function announce(array $before, array $after): int;

	/**
	 * Whether a setting's value is a secret, announced as changed but never quoted.
	 *
	 * @param string $path The setting path.
	 *
	 * @return boolean True for a secret.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function isSecret(string $path): bool;

	/**
	 * The human label of a setting, or its path when it has none.
	 *
	 * @param string $path The setting path.
	 *
	 * @return string The label.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function label(string $path): string;

	/**
	 * The groups allowed to see read events, from the stored JSON list.
	 *
	 * @param string $raw The stored value.
	 *
	 * @return array<int, string> The non-empty group ids.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function readEventGroups(string $raw): array;
}//end interface
