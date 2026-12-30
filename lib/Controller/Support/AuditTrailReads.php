<?php

/**
 * OpenRegister audit trail reads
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

use OCA\OpenRegister\Service\Audit\ReadableAuditTrailListerInterface;
use OCA\OpenRegister\Service\Audit\TrailPageOptions;
use OCP\IRequest;

/**
 * The scoped (own-rows) audit list a user reads, and the masked trail of one subject.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-is-readable-within-a-callers-own-scope
 */
final class AuditTrailReads {

	/**
	 * The request.
	 *
	 * @var IRequest
	 */
	private readonly IRequest $request;

	/**
	 * Reads the list parameters from the request.
	 *
	 * @var AuditListParams
	 */
	private readonly AuditListParams $listParams;

	/**
	 * The audit services.
	 *
	 * @var AuditTrailControllerServices
	 */
	private readonly AuditTrailControllerServices $services;

	/**
	 * Constructor.
	 *
	 * @param AuditTrailControllerServices $services   The audit-trail controller services.
	 * @param IRequest                     $request    The request to read.
	 */
	public function __construct(AuditTrailControllerServices $services, IRequest $request) {
		$this->services = $services;
		$this->request = $request;
		$this->listParams = new AuditListParams(request: $request, dates: $services->dates);
	}//end __construct()

	/**
	 * The page of the trail the user may read, as the request filters and pages it.
	 *
	 * @param string $userId The session user's id.
	 *
	 * @return array<string, mixed> The page.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-is-readable-within-a-callers-own-scope
	 */
	public function readablePage(string $userId): array {
		$params = $this->listParams->extractRequestParameters();
		$lister = $this->services->log->readableLister;

		return $lister->page(
			userId: $userId,
			options: new TrailPageOptions(
				limit: (int)$params['limit'],
				cursor: $this->readableCursor(),
				query: $lister->query(filters: $this->readableFilters(filters: ($params['filters'] ?? [])), search: ($params['search'] ?? null))
			)
		);
	}//end readablePage()

	/**
	 * A subject's audit trail, each schema's rows masked.
	 *
	 * Explicit-reveal values leave masked here as on every trail route. The
	 * mapper answers raw rows grouped by schema id, `changed` as JSON text.
	 *
	 * @param mixed $identifier The subject identifier.
	 *
	 * @return array Schema id => rows.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
	 */
	public function maskedSubjectTrail(mixed $identifier): array {
		$results = $this->services->mappers->auditTrailMapper->findByIdentifier($identifier);
		foreach ($results as $schemaId => $rows) {
			if (is_array($rows) === true) {
				$results[$schemaId] = $this->services->log->logService->maskExplicitReveal(entries: $rows);
			}
		}

		return $results;
	}//end maskedSubjectTrail()

	/**
	 * The cursor the request resumes the readable list at, or null to start at the top.
	 *
	 * Only a cursor this list handed out resumes a walk. An offset is not
	 * accepted: where a walk resumes in the raw trail is never the client's
	 * choice, because the raw trail counts rows the client may not read.
	 *
	 * @return string|null The cursor, or null when none (or an empty one) was given.
	 */
	private function readableCursor(): ?string {
		$requested = ($this->request->getParam(key: 'cursor') ?? $this->request->getParam(key: '_cursor'));
		if ($requested === null || $requested === '') {
			return null;
		}

		return (string)$requested;
	}//end readableCursor()

	/**
	 * The scoped list's column filters, with `register` when it names a register id.
	 *
	 * The shared parameter reader leaves `register` out of the column filters,
	 * so an app that lists the entries of its own register passes its register
	 * id here. Anything other than a whole number is ignored. It narrows the
	 * list only: every row still passes the caller's read scope.
	 *
	 * @param array<string, mixed> $filters The column filters from the request.
	 *
	 * @return array<string, mixed> The filters, with the register id when one was given.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-readable-audit-list-can-be-narrowed-to-one-register
	 */
	private function readableFilters(array $filters): array {
		$register = $this->request->getParam(key: 'register');
		if (is_scalar($register) === true && ctype_digit((string)$register) === true) {
			$filters['register'] = (int)$register;
		}

		return $filters;
	}//end readableFilters()
}//end class
