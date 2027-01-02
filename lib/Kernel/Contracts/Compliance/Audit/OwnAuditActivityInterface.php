<?php

/**
 * OwnAuditActivityInterface: one user's own audit entries for a stretch of time.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Compliance\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Compliance\Audit;

use OCA\OpenRegister\Kernel\Contracts\Compliance\Audit\AuditWindow;

/**
 * The entries one user made themselves (reads included) between two moments.
 *
 * In-process only: there is no route for it. It takes exactly one user id and has
 * no way to ask for several users or for everyone, so a caller can show a person
 * their own activity and nothing of anybody else's.
 */
interface OwnAuditActivityInterface
{

	/**
	 * Whether audit trails are switched on, so a caller can report the source as missing when they are not.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/own-audit-activity/specs/audit-trail-immutable/spec.md#requirement-a-users-own-entries-can-be-read-in-process-for-one-day
	 */
	public function isEnabled(): bool;

	/**
	 * The entries of one actor in the window, oldest first, at most 5,000 of them.
	 *
	 * @param string      $userId The actor, exactly: nobody else's entries come back.
	 * @param AuditWindow $window The stretch of time: first moment included, last moment not.
	 *
	 * @return list<array{created: string, action: string, register: string, schema: string, object: string, title: string, app: string}>
	 *
	 * @throws \OCA\OpenRegister\Exception\AuditTrailsDisabledException When audit trails are switched off.
	 *
	 * @spec openspec/changes/own-audit-activity/specs/audit-trail-immutable/spec.md#requirement-a-users-own-entries-can-be-read-in-process-for-one-day
	 */
	public function entriesOf(string $userId, AuditWindow $window): array;
}//end interface
