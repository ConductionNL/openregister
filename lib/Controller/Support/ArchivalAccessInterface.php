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
 * Who is calling an archival desk, whether they may, and the audit line of what they did.
 *
 * The archival desks are typed against this contract, so they do not all name the class
 * that implements it.
 */
interface ArchivalAccessInterface {

	/**
	 * The id of the signed-in user, or null.
	 *
	 * @return string|null
	 */
	public function currentUserId(): ?string;

	/**
	 * A refusal when the caller is not signed in or not an archivist or admin, else null.
	 *
	 * @return JSONResponse|null
	 */
	public function checkArchivistRole(): ?JSONResponse;

	/**
	 * A refusal when the caller is not an archivist, or the reason is empty, else null.
	 *
	 * @param mixed  $reason  The reason the caller gave
	 * @param string $missing The message to answer when the reason is empty
	 *
	 * @return JSONResponse|null
	 */
	public function requireArchivistWithReason(mixed $reason, string $missing): ?JSONResponse;

	/**
	 * Record one audit event.
	 *
	 * @param ObjectAuditEvent $event The event to record
	 *
	 * @return void
	 */
	public function recordAudit(ObjectAuditEvent $event): void;

	/**
	 * The answer for a destruction list that could not be read; the failure is logged.
	 *
	 * @param string    $id The list id
	 * @param Throwable $e  Why it could not be read
	 *
	 * @return JSONResponse
	 */
	public function unreadableList(string $id, Throwable $e): JSONResponse;

	/**
	 * Log an error message.
	 *
	 * @param string $message What to log
	 *
	 * @return void
	 */
	public function logError(string $message): void;

	/**
	 * Record that an entry was assigned to a reviewer.
	 *
	 * @param ArchivalReviewEntry $target   The entry
	 * @param string|null         $reviewer The assigned reviewer
	 *
	 * @return void
	 */
	public function recordAssignment(ArchivalReviewEntry $target, ?string $reviewer): void;
}//end interface
