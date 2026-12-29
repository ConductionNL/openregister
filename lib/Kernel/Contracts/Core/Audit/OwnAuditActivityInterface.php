<?php

/**
 * OwnAuditActivityInterface: one user's own audit entries for a stretch of time.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core\Audit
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

namespace OCA\OpenRegister\Kernel\Contracts\Core\Audit;

use DateTimeImmutable;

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
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-users-own-entries-can-be-read-in-process-for-one-day
	 */
	public function isEnabled(): bool;

	/**
	 * The entries of one actor in [from, until), oldest first, at most LIMIT of them.
	 *
	 * @param string            $userId The actor, exactly: nobody else's entries come back.
	 * @param DateTimeImmutable $from   First moment included.
	 * @param DateTimeImmutable $until  First moment not included.
	 *
	 * @return list<array{created: string, action: string, register: string, schema: string, object: string, title: string, app: string}>
	 *
	 * @throws \OCA\OpenRegister\Exception\AuditTrailsDisabledException When audit trails are switched off.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-users-own-entries-can-be-read-in-process-for-one-day
	 */
	public function entriesOf(string $userId, DateTimeImmutable $from, DateTimeImmutable $until): array;
}//end interface
