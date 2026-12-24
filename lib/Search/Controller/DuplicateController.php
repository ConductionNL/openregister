<?php

/**
 * OpenRegister DuplicateController
 *
 * HTTP entry point for the read-only MDM duplicate-candidate surface.
 * {@see index()} delegates entirely to
 * {@see \OCA\OpenRegister\Search\Service\Quality\DuplicateDetectionService::findDuplicates()}
 * — no dedup logic lives here, and the endpoint performs no merge or write of
 * any kind. Candidate pairs are RBAC- and tenant-scoped because
 * `DuplicateDetectionService` reads via `ObjectService::findAll`.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/mdm-surface-api/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller;

use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Search\Service\Quality\DuplicateDetectionServiceInterface;
use OCA\OpenRegister\Search\Service\Quality\DedupRun;
use OCA\OpenRegister\Search\Controller\Support\DuplicateControllerServices;
use OCA\OpenRegister\Search\Controller\Support\NearDuplicateSearch;
use OCA\OpenRegister\Search\Controller\Support\PairReviews;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use RuntimeException;
use Throwable;

/**
 * HTTP entry point of the duplicate-candidate surface.
 *
 * @spec openspec/changes/mdm-surface-api/tasks.md#task-2
 */
class DuplicateController extends Controller {
	/**
	 * Duplicate-candidate detection service.
	 *
	 * @var DuplicateDetectionServiceInterface
	 */
	private readonly DuplicateDetectionServiceInterface $duplicates;

	/**
	 * Recording and undoing the review of a pair.
	 *
	 * @var PairReviews
	 */
	private readonly PairReviews $reviews;

	/**
	 * Near-identical text groups among a request's files.
	 *
	 * @var NearDuplicateSearch
	 */
	private readonly NearDuplicateSearch $near;

	/**
	 * Constructor.
	 *
	 * @param IRequest                    $request  The current request.
	 * @param DuplicateControllerServices $services The duplicate-detection API services.
	 */
	public function __construct(IRequest $request, DuplicateControllerServices $services) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

		$this->duplicates     = $services->duplicates;
		$this->reviews        = new PairReviews(request: $request, services: $services);
		$this->near           = new NearDuplicateSearch(request: $request, services: $services);
	}//end __construct()

	/**
	 * Paginated duplicate-candidate pairs for a register/schema, descending
	 * by similarity score. Read-only: no merge, no write, no side effects.
	 * Accepts an optional `threshold` (falls back to the schema's
	 * `x-openregister-dedup` annotation, then the service default) and
	 * `limit`/`offset` pagination params.
	 *
	 * @param string $register Register reference.
	 * @param string $schema Schema reference.
	 *
	 * @return JSONResponse JSON response with the paginated candidate pairs.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/mdm-surface-api/tasks.md#task-2
	 */
	public function index(string $register, string $schema): JSONResponse {
		$threshold = $this->thresholdFromRequest(key: 'threshold');

		try {
			$pairs = $this->duplicates->findDuplicates(
				request: new DedupRun(register: $register, schema: $schema, matchRules: null, threshold: $threshold)
			);
		} catch (NotAuthorizedException | RuntimeException $e) {
			return $this->lookupRefusal(error: $e);
		}

		return $this->pageOfPairs(pairs: $pairs);
	}//end index()

	/**
	 * One page of candidate pairs, from the request's `limit` (default 20) and `offset` (default 0).
	 *
	 * @param array<int, mixed> $pairs Every candidate pair.
	 *
	 * @return JSONResponse `items`, `total`, `limit` and `offset`.
	 */
	private function pageOfPairs(array $pairs): JSONResponse {
		$limit = (int)$this->request->getParam('limit', 20);
		if ($limit <= 0) {
			$limit = 20;
		}

		$offset = max(0, (int)$this->request->getParam('offset', 0));

		return new JSONResponse(
			[
				'items' => array_slice($pairs, $offset, $limit),
				'total' => count($pairs),
				'limit' => $limit,
				'offset' => $offset,
			]
		);
	}//end pageOfPairs()

	/**
	 * A JSON error body carrying the exception's message.
	 *
	 * @param Throwable $error  The refusal.
	 * @param int       $status The HTTP status.
	 *
	 * @return JSONResponse `{error: <message>}` with the given status.
	 */
	private function errorResponse(Throwable $error, int $status): JSONResponse {
		return new JSONResponse(['error' => $error->getMessage()], $status);
	}//end errorResponse()

	/**
	 * The refusal for a failed duplicate lookup: 403 when the caller may not
	 * read the register or schema, 404 when either cannot be found.
	 *
	 * @param NotAuthorizedException|RuntimeException $error The failure.
	 *
	 * @return JSONResponse The refusal.
	 */
	private function lookupRefusal(NotAuthorizedException|RuntimeException $error): JSONResponse {
		if ($error instanceof NotAuthorizedException) {
			return $this->errorResponse(error: $error, status: Http::STATUS_FORBIDDEN);
		}

		return $this->errorResponse(error: $error, status: Http::STATUS_NOT_FOUND);
	}//end lookupRefusal()

	/**
	 * Score an unsaved candidate against the stored objects of a
	 * register/schema and return what it would pair with.
	 *
	 * Read-only in the strongest sense: the body is scored and discarded. It
	 * is never given a uuid, never validated against the schema, and never
	 * reaches a write path, so a form may ask this on every keystroke without
	 * leaving anything behind.
	 *
	 * The candidate is the request body minus the reserved keys the object
	 * API uses for metadata, so a form can post the same shape it would POST
	 * to create and get an answer about it.
	 *
	 * @param string $register Register reference.
	 * @param string $schema Schema reference.
	 *
	 * @return JSONResponse The matches, with score, matched fields and matched rules.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-candidate-can-be-checked-against-the-stored-objects-before-it-is-saved
	 */
	public function check(string $register, string $schema): JSONResponse {
		$threshold = $this->thresholdFromRequest(key: '_threshold');

		try {
			$matches = $this->duplicates->checkCandidate(
				request: new DedupRun(register: $register, schema: $schema, threshold: $threshold),
				candidate: $this->candidateFromRequest()
			);
		} catch (NotAuthorizedException | RuntimeException $e) {
			return $this->lookupRefusal(error: $e);
		}

		return $this->matchesResponse(
			matches: $matches,
			run: new DedupRun(register: $register, schema: $schema, threshold: $threshold)
		);
	}//end check()

	/**
	 * The answer to a candidate check: the matches and the threshold they were scored against.
	 *
	 * @param array<int, mixed> $matches The candidate's matches.
	 * @param DedupRun          $run     A fresh run for the same register, schema and threshold.
	 *
	 * @return JSONResponse `matches`, `total` and `threshold`.
	 */
	private function matchesResponse(array $matches, DedupRun $run): JSONResponse {
		return new JSONResponse(
			[
				'matches' => $matches,
				'total' => count($matches),
				'threshold' => $this->duplicates->effectiveThreshold(request: $run),
			]
		);
	}//end matchesResponse()

	/**
	 * The posted body, with the routing keys and every control removed.
	 *
	 * The cut-off is `_threshold`, not `threshold`, on purpose. A schema is
	 * free to declare a property called `threshold`, a permit register
	 * plausibly does, and a control sharing that name would silently drop the
	 * candidate's own value out of the comparison: the exact class of quiet
	 * wrong answer this endpoint exists to avoid. The underscore prefix is
	 * already the API's reserved namespace (`_extend`, `_ids`, `_watching`,
	 * `_unread`, `_dedupOverride`), so nothing that starts with one can be a
	 * property.
	 *
	 * @return array<string, mixed> The candidate body.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-candidate-can-be-checked-against-the-stored-objects-before-it-is-saved
	 */
	private function candidateFromRequest(): array {
		$candidate = $this->request->getParams();

		foreach (['register', 'schema', '_route', '@self', 'id'] as $reserved) {
			unset($candidate[$reserved]);
		}

		foreach (array_keys($candidate) as $key) {
			if (is_string($key) === true && str_starts_with($key, '_') === true) {
				unset($candidate[$key]);
			}
		}

		return $candidate;
	}//end candidateFromRequest()

	/**
	 * A caller-supplied score cut-off, or null to use the schema's.
	 *
	 * One definition for both entry points. The listing spells the parameter
	 * `threshold` and the check spells it `_threshold`, because the check's
	 * body IS candidate data and a schema may legitimately declare a property
	 * called `threshold`; what they must not differ on is how the value is
	 * read, which is why the spelling is a parameter here and the parsing is
	 * not duplicated.
	 *
	 * Anything that is not a number is ignored rather than refused: a stray
	 * cut-off is not worth failing a read over, and falling back to the
	 * schema's own threshold is the answer the caller would have got by not
	 * sending one.
	 *
	 * @param string $key The request parameter to read.
	 *
	 * @return float|null The cut-off, or null when none was usably supplied.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-candidate-can-be-checked-against-the-stored-objects-before-it-is-saved
	 */
	private function thresholdFromRequest(string $key): ?float {
		$value = $this->request->getParam($key);
		if ($value === null || (string)$value === '' || is_numeric($value) === false) {
			return null;
		}

		return (float)$value;
	}//end thresholdFromRequest()

	/**
	 * Record that two objects were reviewed and are NOT the same, so the
	 * scorer stops offering the pair.
	 *
	 * Gated by the schema's declared `dismissGroups` (ADR-023), checked in
	 * {@see PairReviews}.
	 *
	 * @param string $register Register reference.
	 * @param string $schema Schema reference.
	 *
	 * @return JSONResponse The stored dismissal.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-reviewed-pair-is-recorded-as-not-a-duplicate-and-stops-being-offered-req-dmd-003
	 */
	public function dismiss(string $register, string $schema): JSONResponse {
		return $this->reviews->dismiss(register: $register, schema: $schema);
	}//end dismiss()

	/**
	 * Undo a dismissal, so the pair is offered again.
	 *
	 * @param string $register Register reference.
	 * @param string $schema Schema reference.
	 *
	 * @return JSONResponse The updated dismissal, or 404 when there was none.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-reviewed-pair-is-recorded-as-not-a-duplicate-and-stops-being-offered-req-dmd-003
	 */
	public function undismiss(string $register, string $schema): JSONResponse {
		return $this->reviews->undismiss(register: $register, schema: $schema);
	}//end undismiss()

	/**
	 * Groups of near-identical files by their text, within one scope.
	 *
	 * Exactly one of `objectIds[]`, `folderId` or `fileIds[]` names the scope;
	 * `threshold` optionally overrides `duplicates.textThreshold`. Every file the
	 * caller may not read is dropped before anything is compared, so it appears
	 * nowhere in the response. A scope above 5000 files is refused with 400.
	 *
	 * GET /api/files/near-duplicates
	 *
	 * @return JSONResponse `groups` and `notCompared`; 400 for a bad scope or threshold, 401 without a user.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-near-identical-documents-are-grouped-by-their-text-req-ndt-002
	 */
	public function nearDuplicates(): JSONResponse {
		return $this->near->groups(threshold: $this->thresholdFromRequest(key: 'threshold'));
	}//end nearDuplicates()
}//end class
