<?php
/**
 * AuditorGroupInterface: the one group, besides administrators, that reads the instance-wide trails.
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

/**
 * Names, stores and answers membership of the auditor group (#2001).
 *
 * The audit service (Compliance) answers; the trail controllers and the settings
 * endpoint ask through this contract.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
 */
interface AuditorGroupInterface {

	/**
	 * The configured group id, or an empty string when none is set.
	 *
	 * @return string The group id.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
	 */
	public function name(): string;

	/**
	 * Name the auditor group, or clear it with an empty string.
	 *
	 * @param string $group The group id.
	 *
	 * @return string The stored group id.
	 *
	 * @throws \InvalidArgumentException When the group does not exist, or is the admin group.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
	 */
	public function set(string $group): string;

	/**
	 * Whether a user is a member of the configured auditor group.
	 *
	 * @param string $uid The user id.
	 *
	 * @return bool False when no group is set.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
	 */
	public function admits(string $uid): bool;
}//end interface
