<?php

/**
 * OpenRegister archival access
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
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Who is calling an archival route, whether they are an archivist, and the audit line they leave.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class ArchivalAccess implements ArchivalAccessInterface {
	use ArchivalRepliesTrait;

	/**
	 * The archivist group name for authorization.
	 */
	public const ARCHIVIST_GROUP = 'archivaris';

	/**
	 * User session.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Group manager for role checking.
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * Logger instance.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Records who signed off what.
	 *
	 * @var ArchivalMappers
	 */
	private readonly ArchivalMappers $mappers;

	/**
	 * Constructor.
	 *
	 * @param ControllerSession $session The session collaborators.
	 * @param ArchivalMappers   $mappers The archival mappers.
	 */
	public function __construct(ControllerSession $session, ArchivalMappers $mappers) {
		$this->userSession = $session->userSession;
		$this->groupManager = $session->groupManager;
		$this->logger = $session->logger;
		$this->mappers = $mappers;
	}//end __construct()

	/**
	 * The id of the signed-in user, or null.
	 *
	 * @return string|null
	 */
	public function currentUserId(): ?string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		return $user->getUID();
	}//end currentUserId()

	/**
	 * Refuse a caller who is not signed in, or is neither an archivist nor an admin.
	 *
	 * @return JSONResponse|null The refusal, or null when the caller may go on.
	 */
	public function checkArchivistRole(): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return self::notAuthenticated();
		}

		// Check if user is in the archivaris group or is an admin.
		$isArchivist = $this->groupManager->isInGroup($user->getUID(), self::ARCHIVIST_GROUP);
		$isAdmin = $this->groupManager->isAdmin($user->getUID());

		if ($isArchivist === false && $isAdmin === false) {
			return new JSONResponse(
				data: ['error' => 'Insufficient rights: the archivist role is required'],
				statusCode: Http::STATUS_FORBIDDEN
			);
		}

		return null;
	}//end checkArchivistRole()

	/**
	 * Refuse a non-archivist, or an archivist who gave no reason.
	 *
	 * @param mixed  $reason  The reason the caller gave.
	 * @param string $missing The message when no reason was given.
	 *
	 * @return JSONResponse|null The refusal, or null.
	 */
	public function requireArchivistWithReason(mixed $reason, string $missing): ?JSONResponse {
		$authCheck = $this->checkArchivistRole();
		if ($authCheck !== null) {
			return $authCheck;
		}

		if ($reason === null || trim($reason) === '') {
			return new JSONResponse(data: ['error' => $missing], statusCode: Http::STATUS_BAD_REQUEST);
		}

		return null;
	}//end requireArchivistWithReason()

	/**
	 * Write an audit line for an archival action.
	 *
	 * @param ObjectAuditEvent $event The object, the action and what to record.
	 *
	 * @return void
	 */
	public function recordAudit(ObjectAuditEvent $event): void {
		$this->mappers->auditMapper->recordObjectEvent(event: $event);
	}//end recordAudit()

	/**
	 * The 500 for a destruction list that could not be read.
	 *
	 * @param string    $id The list's uuid.
	 * @param Throwable $e  What went wrong.
	 *
	 * @return JSONResponse
	 */
	public function unreadableList(string $id, Throwable $e): JSONResponse {
		$this->logger->error('[ArchivalController] Could not read destruction list ' . $id . ': ' . $e->getMessage());

		return self::error(error: 'Destruction list could not be read', status: Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end unreadableList()

	/**
	 * Log a failed archival action.
	 *
	 * @param string $message What went wrong.
	 *
	 * @return void
	 */
	public function logError(string $message): void {
		$this->logger->error($message);
	}//end logError()

	/**
	 * Write the audit line of a reviewer being assigned to (or taken off) an entry.
	 *
	 * @param ArchivalReviewEntry $target   The list and the entry.
	 * @param string|null         $reviewer The reviewer's user id, or null for unassigned.
	 *
	 * @return void
	 */
	public function recordAssignment(ArchivalReviewEntry $target, ?string $reviewer): void {
		$context = ['entry' => $target->entryId, 'reviewer' => $reviewer];
		$this->recordAudit(event: new ObjectAuditEvent(object: $target->list, action: 'archival.review_assigned', context: $context));
	}//end recordAssignment()
}//end class
