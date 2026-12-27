<?php

/**
 * OpenRegister audit object logs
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

use OCA\OpenRegister\Kernel\Contracts\AdministratorCheck;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadPurposeRefusalInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Audit\ObjectHistoryForReadersInterface;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The audit log of one object, for an administrator or for a reader.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
final class AuditObjectLogs {
	use AuditRepliesTrait;

	/**
	 * Who is signed in and which groups they are in.
	 *
	 * @var AuditTrailPlatform
	 */
	private readonly AuditTrailPlatform $platform;

	/**
	 * Reads the history a reader may see.
	 *
	 * @var ObjectHistoryForReadersInterface
	 */
	private readonly ObjectHistoryForReadersInterface $historyForReaders;

	/**
	 * Finds the object the history is read for.
	 *
	 * @var AuditHistoryObject
	 */
	private readonly AuditHistoryObject $history;

	/**
	 * Pages the log.
	 *
	 * @var AuditObjectLogPages
	 */
	private readonly AuditObjectLogPages $pages;

	/**
	 * Constructor.
	 *
	 * @param AuditTrailControllerServices $services The audit-trail controller services.
	 * @param IRequest                     $request  The request to read.
	 */
	public function __construct(AuditTrailControllerServices $services, IRequest $request) {
		$this->platform = $services->platform;
		$this->historyForReaders = $services->readers->historyForReaders;
		$this->history = new AuditHistoryObject(services: $services);
		$this->pages = new AuditObjectLogPages(services: $services, request: $request);
	}//end __construct()

	/**
	 * The audit log of one object: an administrator's page, or the reader's view of the history.
	 *
	 * @param ObjectRef                 $ref           The object.
	 * @param ObjectOperationsInterface $objectService The object service, set to the object's register and schema.
	 *
	 * @return JSONResponse The page of log entries, or the refusal.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function forObject(ObjectRef $ref, ObjectOperationsInterface $objectService): JSONResponse {
		if ($this->inAdminGroup() === false) {
			return $this->logsForReader(ref: $ref);
		}

		$refusal = $this->history->adminLogsRefusal(ref: $ref, objectService: $objectService);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->pages->logsPage(id: $ref->id, objectService: $objectService);
	}//end forObject()

	/**
	 * One object's history for a non-admin on the object API route, when they may read the object.
	 *
	 * @param ObjectRef $ref The register, the schema and the object ID or UUID, as the route names them.
	 *
	 * @return JSONResponse 200 with the redacted page, 404 when the object is not readable to this caller,
	 *                      or the doelbinding refusal.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-history-of-one-object-is-readable-by-whoever-may-read-that-object
	 */
	private function logsForReader(ObjectRef $ref): JSONResponse {
		try {
			$page = $this->historyForReaders->page(ref: $ref, params: $this->pages->readerPageParams());
		} catch (ReadPurposeRefusalInterface $refusal) {
			return new JSONResponse(data: $refusal->toResponseBody(), statusCode: $refusal->getStatusCode());
		} catch (MultipleObjectsReturnedException $e) {
			// The 409 an administrator gets on this route (#4037), not a 500.
			return self::ambiguousIdentifier(id: $ref->id);
		}

		if ($page === null) {
			// The answer the object GET gives a caller who may not read the object.
			return new JSONResponse(data: ['message' => 'Object not found'], statusCode: 404);
		}

		return new JSONResponse(data: $page);
	}//end logsForReader()

	/**
	 * Whether the session user is in the `admin` group, as the object API decides it.
	 *
	 * @return bool False without a session user.
	 *
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
	 */
	private function inAdminGroup(): bool {
		$user = $this->platform->userSession->getUser();
		if ($user === null) {
			return false;
		}

		return AdministratorCheck::isAdministrator(groupManager: $this->platform->groupManager, user: $user);
	}//end inAdminGroup()
}//end class
