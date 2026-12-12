<?php

/**
 * Reported content and the copies taken of it, as an API.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\ContentReportControllerServices;
use OCA\OpenRegister\Db\ContentReport;
use OCA\OpenRegister\Db\ContentReportMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Audit\ContentReportServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Throwable;
use OCA\OpenRegister\Service\Audit\ContentReportFiling;

/**
 * Filing is open, reading a copy is not.
 *
 * The asymmetry is the design. Anybody who can see content must be able to
 * report it, or reporting is a privilege and the material nobody reviews is
 * the material nobody privileged happened to see. Reading the COPY is a
 * different act: it is reading content that was reported, frozen, and kept
 * after removal, and it belongs to the people reviewing it.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */
class ContentReportController extends Controller {
	/**
	 * The reports and their copies.
	 *
	 * @var ContentReportMapperInterface
	 */
	private readonly ContentReportMapperInterface $reports;

	/**
	 * Files a report and resolves reviewer access.
	 *
	 * @var ContentReportServiceInterface
	 */
	private readonly ContentReportServiceInterface $service;

	/**
	 * Resolves the content being reported.
	 *
	 * @var MagicObjectFinderInterface
	 */
	private readonly MagicObjectFinderInterface $objects;

	/**
	 * Current user session.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Constructor.
	 *
	 * @param IRequest            $request     Active request.
	 * @param ContentReportControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		ContentReportControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->reports = $services->reports;
		$this->service = $services->service;
		$this->objects = $services->objects;
		$this->userSession = $services->userSession;
	}//end __construct()

	/**
	 * POST /api/content-reports — report content, which takes the copy.
	 *
	 * Open to any authenticated caller, deliberately. The copy is taken HERE,
	 * at filing, and not when a removal runs: a copy that races the delete is
	 * a copy that loses the race precisely when it matters.
	 *
	 * @return JSONResponse The filed report, or the refusal.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 *
	 * @no-admin-idor-exempt Guarded in-body: the object is found through MagicObjectFinderInterface::find with RBAC + multitenancy on (404
	 *   otherwise); the report is filed as the session user and only names that readable object.
	 */
	public function create(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return $this->unauthorized();
		}

		$filing = $this->filingFor(reporter: $user->getUID());
		if ($filing instanceof JSONResponse) {
			return $filing;
		}

		return $this->fileReport(filing: $filing);
	}//end create()

	/**
	 * The filing the request asks for: the object and the reason, both required.
	 *
	 * @param string $reporter The uid of the caller filing the report.
	 *
	 * @return ContentReportFiling|JSONResponse The filing, or 422 for a missing field and 404 for an unknown object.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function filingFor(string $reporter): ContentReportFiling|JSONResponse {
		$objectId = $this->trimmedParam(key: 'object');
		$reason = $this->trimmedParam(key: 'reason');
		$missing = $this->missingField(objectId: $objectId, reason: $reason);
		if ($missing !== null) {
			return $missing;
		}

		try {
			$object = $this->objects->find($objectId);
		} catch (Throwable $notFound) {
			return $this->objectNotFound(objectId: $objectId);
		}

		return new ContentReportFiling(object: $object, reason: $reason, reporter: $reporter);
	}//end filingFor()

	/**
	 * The refusal for the first required field left empty, the object before the reason.
	 *
	 * @param string $objectId The trimmed object parameter.
	 * @param string $reason   The trimmed reason parameter.
	 *
	 * @return JSONResponse|null HTTP 422 naming the field, or null when both are given.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function missingField(string $objectId, string $reason): ?JSONResponse {
		foreach (['object' => $objectId, 'reason' => $reason] as $field => $value) {
			if ($value === '') {
				return $this->unprocessable(error: $field.' is required');
			}
		}

		return null;
	}//end missingField()

	/**
	 * File the report, which takes the copy.
	 *
	 * @param ContentReportFiling $filing The object, the reason and the reporter.
	 *
	 * @return JSONResponse HTTP 201 with the report, or 422 with the message of a failed write.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function fileReport(ContentReportFiling $filing): JSONResponse {
		try {
			$report = $this->service->file(filing: $filing);
		} catch (Throwable $writeFailed) {
			return $this->unprocessable(error: $writeFailed->getMessage());
		}

		return new JSONResponse(data: $report->jsonSerialize(), statusCode: Http::STATUS_CREATED);
	}//end fileReport()

	/**
	 * GET /api/content-reports — the reports, for reviewers.
	 *
	 * Optional query parameters: `status`, `organisation`.
	 *
	 * @return JSONResponse The list envelope, or the refusal.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function index(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return $this->unauthorized();
		}

		if ($this->isReviewer() === false) {
			return $this->forbidden();
		}

		$filters = ['status' => $this->optionalParam(key: 'status'), 'organisation_id' => $this->optionalParam(key: 'organisation')];
		$rows = $this->reports->findAll(query: ListQuery::unbounded(filters: $filters));

		return new JSONResponse(data: self::listEnvelope(rows: $rows));
	}//end index()

	/**
	 * The list envelope of the reports.
	 *
	 * @param array<int|string, ContentReport> $rows The reports.
	 *
	 * @return array{count: int, results: list<array<string, mixed>>}
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private static function listEnvelope(array $rows): array {
		$results = array_map(static fn ($row): array => $row->jsonSerialize(), array_values($rows));

		return ['count' => count($results), 'results' => $results];
	}//end listEnvelope()

	/**
	 * GET /api/content-reports/{id} — one report, for reviewers.
	 *
	 * @param string $id The report id or uuid.
	 *
	 * @return JSONResponse The report, or the refusal.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt The guard IS the reviewer-group check on the line below, which
	 *   is stricter than a per-object owner check would be: a report has no owner who may
	 *   read it, only a reviewer group, and the reporter themselves is deliberately not
	 *   given a way back in. An id lookup that clears that gate is reviewing, which is the
	 *   whole purpose of the endpoint.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function show(string $id): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return $this->unauthorized();
		}

		if ($this->isReviewer() === false) {
			return $this->forbidden();
		}

		$report = $this->resolve(identifier: $id);
		if ($report === null) {
			return $this->notFound(identifier: $id);
		}

		return new JSONResponse(data: $report->jsonSerialize());
	}//end show()

	/**
	 * GET /api/content-reports/{id}/copy — the frozen content itself.
	 *
	 * The endpoint the requirement is about. It answers the copy even when the
	 * content it was taken from is gone, which is the point: removing the
	 * content must not destroy the evidence.
	 *
	 * @param string $id The report id or uuid.
	 *
	 * @return JSONResponse The copy, or the refusal.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt Guarded by the reviewer-group check below, and by
	 *   ContentReportServiceInterface::readCopy() a second time, which returns null rather than the
	 *   copy for anybody outside the group the report itself pinned when it was filed.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function copy(string $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return $this->unauthorized();
		}

		$report = $this->resolve(identifier: $id);
		if ($report === null) {
			return $this->notFound(identifier: $id);
		}

		// The access check lives on the SERVICE and is asked here, rather than
		// being repeated in the controller: the report pins the group it was
		// filed under, so a later configuration change cannot widen access to a
		// copy already taken, and only one place knows that rule.
		$copy = $this->service->readCopy(report: $report, user: $user);
		if ($copy === null) {
			return $this->forbidden();
		}

		return new JSONResponse(data: self::copyEnvelope(report: $report, copy: $copy));
	}//end copy()

	/**
	 * The copy with the report's removal and integrity facts.
	 *
	 * @param ContentReport        $report The report the copy belongs to.
	 * @param array<string, mixed> $copy   The frozen content.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private static function copyEnvelope(ContentReport $report, array $copy): array {
		return [
			'report' => $report->getUuid(),
			'objectUuid' => $report->getObjectUuid(),
			'removed' => $report->isRemoved(),
			'removedAt' => $report->getRemovedAt()?->format('c'),
			'removalAudit' => $report->getRemovalAudit(),
			'copyHash' => $report->getCopyHash(),
			'copyIntact' => $report->copyIsIntact(),
			'expires' => $report->getExpires()?->format('c'),
			'copy' => $copy,
		];
	}//end copyEnvelope()

	/**
	 * PUT /api/content-reports/{id} — record a review outcome.
	 *
	 * @param string $id The report id or uuid.
	 *
	 * @return JSONResponse The report, or the refusal.
	 *
	 * @NoAdminRequired
	 * @no-admin-idor-exempt Guarded by the reviewer-group check below. Reviewing is the
	 *   only write this endpoint allows, and it is the reviewer group's job by definition.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function update(string $id): JSONResponse {
		$refusal = $this->reviewRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		$report = $this->resolve(identifier: $id);
		if ($report === null) {
			return $this->notFound(identifier: $id);
		}

		return $this->recordReview(report: $report);
	}//end update()

	/**
	 * Why the caller may not record a review: no session, or not in the reviewer group.
	 *
	 * @return JSONResponse|null The refusal, or null for a reviewer.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function reviewRefusal(): ?JSONResponse {
		if ($this->userSession->getUser() === null) {
			return $this->unauthorized();
		}

		if ($this->isReviewer() === false) {
			return $this->forbidden();
		}

		return null;
	}//end reviewRefusal()

	/**
	 * Record the requested outcome on a report, when it is in the status vocabulary.
	 *
	 * @param ContentReport $report The report under review.
	 *
	 * @return JSONResponse The report, or the refusal.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ContentReport::isValidStatus is the entity's own vocabulary
	 *   check, the same shape ProcessingPurposeController uses.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function recordReview(ContentReport $report): JSONResponse {
		$status = $this->optionalParam(key: 'status');
		if ($status === null || ContentReport::isValidStatus(status: $status) === false) {
			return new JSONResponse(
				data: [
					'error' => 'status must be one of: ' . implode(', ', ContentReport::STATUS_VOCABULARY),
				],
				statusCode: Http::STATUS_UNPROCESSABLE_ENTITY
			);
		}

		$report->setStatus($status);
		return $this->persistReview(report: $report);
	}//end recordReview()

	/**
	 * Write a reviewed report, refusing with the write's own message when it fails.
	 *
	 * @param ContentReport $report The report with its new status.
	 *
	 * @return JSONResponse The persisted report, or the refusal.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function persistReview(ContentReport $report): JSONResponse {
		try {
			$persisted = $this->reports->update($report);
		} catch (Throwable $writeFailed) {
			return new JSONResponse(
				data: ['error' => $writeFailed->getMessage()],
				statusCode: Http::STATUS_UNPROCESSABLE_ENTITY
			);
		}

		return new JSONResponse(data: $persisted->jsonSerialize());
	}//end persistReview()

	/**
	 * Resolve a path identifier that may be an id or a uuid.
	 *
	 * @param string $identifier The identifier.
	 *
	 * @return ContentReport|null The report, or null.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function resolve(string $identifier): ?ContentReport {
		if (ctype_digit($identifier) === true) {
			try {
				return $this->reports->find((int)$identifier);
			} catch (Throwable $notFound) {
				return null;
			}
		}

		return $this->reports->findByUuid(uuid: $identifier);
	}//end resolve()

	/**
	 * Whether the caller is in the configured reviewer group.
	 *
	 * @return bool True when the caller may review reported content.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function isReviewer(): bool {
		$probe = new ContentReport();
		$probe->setReviewerGroup($this->service->reviewerGroup());

		return $this->service->mayReadCopy(report: $probe, user: $this->userSession->getUser());
	}//end isReviewer()

	/**
	 * Read an optional string parameter.
	 *
	 * @param string $key The parameter name.
	 *
	 * @return string|null The trimmed value, or null when absent or empty.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function optionalParam(string $key): ?string {
		$value = $this->request->getParam(key: $key);
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return trim($value);
	}//end optionalParam()

	/**
	 * A request parameter, trimmed; an empty string when it is absent.
	 *
	 * @param string $key The parameter name.
	 *
	 * @return string The trimmed value.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function trimmedParam(string $key): string {
		return trim((string)($this->request->getParam(key: $key) ?? ''));
	}//end trimmedParam()

	/**
	 * The refusal of a filing that cannot be taken.
	 *
	 * @param string $error The reason.
	 *
	 * @return JSONResponse HTTP 422.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function unprocessable(string $error): JSONResponse {
		return new JSONResponse(data: ['error' => $error], statusCode: Http::STATUS_UNPROCESSABLE_ENTITY);
	}//end unprocessable()

	/**
	 * The response for a report on content that does not resolve.
	 *
	 * @param string $objectId The object identifier that matched nothing.
	 *
	 * @return JSONResponse HTTP 404.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function objectNotFound(string $objectId): JSONResponse {
		return new JSONResponse(data: ['error' => 'Not Found', 'object' => $objectId], statusCode: Http::STATUS_NOT_FOUND);
	}//end objectNotFound()

	/**
	 * The unauthenticated response.
	 *
	 * @return JSONResponse HTTP 401.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function unauthorized(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Authentication required'],
			statusCode: Http::STATUS_UNAUTHORIZED
		);
	}//end unauthorized()

	/**
	 * The non-reviewer response.
	 *
	 * @return JSONResponse HTTP 403.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function forbidden(): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'Reading reported content requires the reviewer group',
				'reviewerGroup' => $this->service->reviewerGroup(),
			],
			statusCode: Http::STATUS_FORBIDDEN
		);
	}//end forbidden()

	/**
	 * The missing-report response.
	 *
	 * @param string $identifier The identifier that matched nothing.
	 *
	 * @return JSONResponse HTTP 404.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function notFound(string $identifier): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Not Found', 'identifier' => $identifier],
			statusCode: Http::STATUS_NOT_FOUND
		);
	}//end notFound()
}//end class
