<?php

/**
 * OpenRegister audit object trails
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

use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Audit\PurposeRefusedException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The audit trail of one object, for an administrator (with the purpose check) or for a reader.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
final class AuditObjectTrails {
	use AuditRepliesTrait;
	use AuditPagingTrait;

	/**
	 * The audit services.
	 *
	 * @var AuditTrailControllerServices
	 */
	private readonly AuditTrailControllerServices $services;

	/**
	 * Finds the object an audit history is read for.
	 *
	 * @var AuditHistoryObject
	 */
	private readonly AuditHistoryObject $history;

	/**
	 * Reads the list parameters from the request.
	 *
	 * @var AuditListParamsInterface
	 */
	private readonly AuditListParamsInterface $listParams;

	/**
	 * Constructor.
	 *
	 * @param AuditTrailControllerServices $services   The audit-trail controller services.
	 * @param AuditListParamsInterface     $listParams The list parameter reader.
	 */
	public function __construct(AuditTrailControllerServices $services, AuditListParamsInterface $listParams) {
		$this->services = $services;
		$this->history = new AuditHistoryObject(services: $services);
		$this->listParams = $listParams;
	}//end __construct()

	/**
	 * The trail of one object: 401 anonymous, the reader's page, or the administrator's page.
	 *
	 * @param AuditObjectRef $object The object.
	 *
	 * @return JSONResponse The trail or the refusal.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-is-readable-within-a-callers-own-scope
	 */
	public function trailOfObject(AuditObjectRef $object): JSONResponse {
		$platform = $this->services->platform;
		$user = $platform->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'Authentication required'], statusCode: 401);
		}

		if ($platform->groupManager->isAdmin($user->getUID()) === false) {
			return $this->objectsForReader(object: $object);
		}

		// DOELBINDING (#3976): an administrator's read of the history answers the object's
		// data as the object GET does, so it needs the purpose the object GET needs.
		$refusal = $this->history->purposeRefusal(register: $object->register, schema: $object->schema);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->adminObjectLogs(object: $object, params: $this->listParams->extractRequestParameters());
	}//end trailOfObject()

	/**
	 * An administrator's page of one object's trail, or the API error.
	 *
	 * @param AuditObjectRef       $object The object.
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return JSONResponse The page or the error.
	 */
	private function adminObjectLogs(AuditObjectRef $object, array $params): JSONResponse {
		try {
			return new JSONResponse(data: $this->adminObjectLogsPage(object: $object, params: $params));
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 400);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(data: ['error' => 'Object not found'], statusCode: 404);
		} catch (MultipleObjectsReturnedException $e) {
			return self::ambiguousIdentifier(id: $object->id);
		}//end try
	}//end adminObjectLogs()

	/**
	 * The administrator's page: rows (explicit-reveal masked), total and paging.
	 *
	 * @param AuditObjectRef       $object The object.
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array<string, mixed> The page.
	 */
	private function adminObjectLogsPage(AuditObjectRef $object, array $params): array {
		$logService = $this->services->log->logService;
		$scope = ['register' => $object->register, 'schema' => $object->schema, 'id' => $object->id, 'config' => $params];
		$logs  = $logService->getLogs(...$scope);

		// The total under the SAME parameters the page was fetched with, so
		// `total` and `pages` describe the list the caller is actually paging through.
		$total = $logService->count(...$scope);

		// An administrator always sees read entries, and explicit-reveal values
		// masked, like every other reader.
		$results = $logService->maskExplicitReveal(entries: $logs);

		return ['results' => $results] + self::paging(total: $total, params: $params) + ['readEventsVisible' => true];
	}//end adminObjectLogsPage()

	/**
	 * A reader's page of one object's trail.
	 *
	 * @param AuditObjectRef $object The object.
	 *
	 * @return JSONResponse The page, or the refusal.
	 */
	private function objectsForReader(AuditObjectRef $object): JSONResponse {
		try {
			$page = $this->readerPage(object: $object);
		} catch (PurposeRefusedException $refusal) {
			return new JSONResponse(data: $refusal->toResponseBody(), statusCode: $refusal->getStatusCode());
		} catch (MultipleObjectsReturnedException $e) {
			// A reader gets the 409 an administrator gets: the identifier is ambiguous
			// whoever asks, and the body names neither object.
			return self::ambiguousIdentifier(id: $object->id);
		}

		if ($page === null) {
			// The answer the object GET gives a caller who may not read the object,
			// so this route does not confirm that it exists.
			return new JSONResponse(data: ['error' => 'Object not found'], statusCode: 404);
		}

		return new JSONResponse(data: $page);
	}//end objectsForReader()

	/**
	 * A reader's page of one object's trail, or null when the reader may not read the object.
	 *
	 * @param AuditObjectRef $object The object.
	 *
	 * @return array|null The page, or null.
	 */
	private function readerPage(AuditObjectRef $object): ?array {
		return $this->services->readers->historyForReaders->page(
			ref: new ObjectRef(register: $object->register, schema: $object->schema, id: $object->id),
			params: $this->listParams->extractRequestParameters()
		);
	}//end readerPage()
}//end class
