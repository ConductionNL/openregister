<?php

/**
 * OpenRegister archival access contract
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;

/**
 * What the archival desks need to know about the caller: who it is, whether it is an archivist, and the audit line it leaves.
 *
 * The desks take this contract, so only ArchivalDesks names the class that implements it.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
interface ArchivalAccessInterface {

	/**
	 * The id of the signed-in user, or null.
	 *
	 * @return string|null
	 */
	public function currentUserId(): ?string;

	/**
	 * The refusal when the caller is not an archivist, or null when the caller may go on.
	 *
	 * @return JSONResponse|null
	 */
	public function checkArchivistRole(): ?JSONResponse;

	/**
	 * The refusal when the caller is not an archivist or gave no reason, or null.
	 *
	 * @param mixed  $reason  The reason the caller gave.
	 * @param string $missing The message when no reason was given.
	 *
	 * @return JSONResponse|null
	 */
	public function requireArchivistWithReason(mixed $reason, string $missing): ?JSONResponse;

	/**
	 * Leave the audit line of an archival action.
	 *
	 * @param ObjectAuditEvent $event The object, the action and what to record.
	 *
	 * @return void
	 */
	public function recordAudit(ObjectAuditEvent $event): void;

	/**
	 * The answer for a destruction list that could not be read.
	 *
	 * @param string    $id The list's uuid.
	 * @param Throwable $e  What went wrong.
	 *
	 * @return JSONResponse
	 */
	public function unreadableList(string $id, Throwable $e): JSONResponse;

	/**
	 * Log an error of an archival route.
	 *
	 * @param string $message What went wrong.
	 *
	 * @return void
	 */
	public function logError(string $message): void;

	/**
	 * Record who a review entry is assigned to.
	 *
	 * @param ArchivalReviewEntry $target   The list and the entry.
	 * @param string|null         $reviewer The reviewer's user id, or null for unassigned.
	 *
	 * @return void
	 */
	public function recordAssignment(ArchivalReviewEntry $target, ?string $reviewer): void;
}//end interface
