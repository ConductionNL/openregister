<?php

/**
 * Controller for the entity-relations decision-metadata PATCH endpoint.
 *
 * Exposes `PATCH /api/entity-relations/{id}` for operators to set the
 * two decision-metadata fields on an `EntityRelation` row:
 *
 *   - `bases`              (?array)  — legal grondslagen for redaction
 *   - `skipAnonymization`  (bool)    — opt-out from the next anonymise pass
 *
 * Per the `entity-relation-grondslagen` change, the post-hoc system fields
 * `anonymized` and `anonymizedValue` are intentionally NOT in the whitelist;
 * those are written by `EntityRelationMapper::markAsAnonymizedWithPlaceholders` during the
 * redaction code path.
 *
 * The endpoint is a thin wrapper over `EntityRelationMapper::updateDecisionMetadata`
 * — whitelist enforcement, shape validation, diff awareness, and audit-trail
 * emission all live in the mapper. This controller resolves the acting
 * `IUser`, runs the authorization check (write-access to the relation's
 * parent file or object), and maps thrown exceptions to HTTP responses.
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
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 *       "A PATCH /api/entity-relations/{id} endpoint MUST exist with a decision-only field whitelist"
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\EntityRelationPatch;
use OCA\OpenRegister\Controller\Support\EntityRelationWriteAccess;
use OCA\OpenRegister\Controller\Support\EntityRelationsControllerServices;
use OCA\OpenRegister\Controller\Trait\RequiresJsonBodyTrait;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Kernel\Contracts\Files\EntityMentionDecisionsInterface;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Decision\DecisionOwnedException;
use OCA\OpenRegister\Service\Decision\DecisionVisibilityInterface;
use OCA\OpenRegister\Service\Decision\RelationDecisionServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Handles the PATCH endpoint for entity-relation decision metadata.
 */
class EntityRelationsController extends Controller {
	use RequiresJsonBodyTrait;

	/**
	 * Relation mapper.
	 *
	 * @var EntityMentionDecisionsInterface
	 */
	private readonly EntityMentionDecisionsInterface $entityRelationMapper;

	/**
	 * Session user accessor.
	 *
	 * @var ControllerSession
	 */
	private readonly ControllerSession $session;

	/**
	 * Structured log sink.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Takes the decision as its own object, under the ownership rule.
	 *
	 * @var RelationDecisionServiceInterface
	 */
	private readonly RelationDecisionServiceInterface $relationDecisions;

	/**
	 * Masks a decision the caller may not see (REQ-ROD-002).
	 *
	 * @var DecisionVisibilityInterface
	 */
	private readonly DecisionVisibilityInterface $decisionVisibility;

	/**
	 * Whether the acting user may write the relation's file, object or email subject.
	 *
	 * @var EntityRelationWriteAccess
	 */
	private readonly EntityRelationWriteAccess $writeAccess;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request Current request.
	 * @param EntityRelationsControllerServices $services The entity relations controller services.
	 */
	public function __construct(
		IRequest $request,
		EntityRelationsControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->entityRelationMapper = $services->mappers->entityRelationMapper;
		$this->session = $services->platform->session;
		$this->logger = $services->platform->session->logger;
		$this->relationDecisions = $services->domain->relationDecisions;
		$this->decisionVisibility = $services->domain->decisionVisibility;
		$this->writeAccess = new EntityRelationWriteAccess(
			rootFolder: $services->platform->rootFolder,
			permissionHandler: $services->domain->permissionHandler,
			catalog: $services->mappers->catalog,
			emailLinkParents: $services->links->emailLinkParents,
			logger: $this->logger,
			fileOwners: $services->domain->fileOwners
		);
	}//end __construct()

	/**
	 * PATCH /api/entity-relations/{id}.
	 *
	 * Body: { bases?: ?array<string>, skipAnonymization?: bool,
	 * decisionNote?: ?string } — any other key triggers HTTP 400.
	 *
	 * The decision is recorded as its own object (decision 197) that the
	 * relation links; under `decider` ownership a decision someone else took
	 * answers 403 `decision-owned` naming who decided and when (REQ-ROD-001).
	 *
	 * @param int $id Relation row id.
	 *
	 * @return JSONResponse Updated relation (200) or a structured error.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function update(int $id): JSONResponse {
		$user = $this->session->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'unauthenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$relation = $this->findRelation(id: $id);
		if ($relation instanceof JSONResponse) {
			return $relation;
		}

		$patch = new EntityRelationPatch(id: $id, relation: $relation, user: $user);
		return ($this->refusePatch(patch: $patch) ?? $this->decideRelation(patch: $patch));
	}//end update()

	/**
	 * Load the relation row, answering 404 when it does not exist.
	 *
	 * @param int $id Relation row id.
	 *
	 * @return EntityRelation|JSONResponse The relation, or the 404 answer.
	 */
	private function findRelation(int $id): EntityRelation|JSONResponse {
		try {
			// The relation store's one implementation returns the stored row.
			// phpcs:ignore Squiz.Commenting.InlineComment.DocBlock -- PHPStan only reads @var from a /** */ block.
			/** @var EntityRelation $relation */
			$relation = $this->entityRelationMapper->find($id);
			return $relation;
		} catch (DoesNotExistException $e) {
			return new JSONResponse(
				data: ['error' => 'not_found', 'id' => $id],
				statusCode: Http::STATUS_NOT_FOUND
			);
		}
	}//end findRelation()

	/**
	 * Refuse the PATCH when the actor may not write the subject, or sends no JSON.
	 *
	 * The write check runs first: a caller without write access learns nothing
	 * about the content-type rules.
	 *
	 * @param EntityRelationPatch $patch The relation, its id and the acting user.
	 *
	 * @return JSONResponse|null The 403 or 415 answer, or null when the PATCH may proceed.
	 */
	private function refusePatch(EntityRelationPatch $patch): ?JSONResponse {
		$actor = $patch->user->getUID();
		if ($this->writeAccess->allows(subject: self::subjectOf(relation: $patch->relation), userId: $actor) === false) {
			$this->noteDenial(
				message: '[EntityRelationsController] PATCH denied — no write-access to relation subject',
				context: ['relation_id' => $patch->id, 'actor' => $actor]
			);
			return new JSONResponse(
				data: ['error' => 'forbidden', 'reason' => 'no_write_access_to_relation_subject'],
				statusCode: Http::STATUS_FORBIDDEN
			);
		}

		// Require explicit application/json — anything else and Nextcloud's
		// body parser may silently drop unknown content-types or coerce
		// form-encoded array values inconsistently. Decision-time
		// mutations on legal grondslagen must not depend on content-type
		// heuristics; clients send JSON or get 415.
		return $this->refuseNonJsonBody(route: 'PATCH /api/entity-relations/{id}');
	}//end refusePatch()

	/**
	 * The ids of the file, object or email a relation hangs off, for the write-access verdict.
	 *
	 * @param EntityRelation $relation Relation row.
	 *
	 * @return array{fileId: int|null, objectId: int|null, emailId: int|null, registerId: string|null, schemaId: string|null} The subject ids.
	 */
	private static function subjectOf(EntityRelation $relation): array {
		return [
			'fileId'     => $relation->getFileId(),
			'objectId'   => $relation->getObjectId(),
			'emailId'    => $relation->getEmailId(),
			'registerId' => $relation->getRegisterId(),
			'schemaId'   => $relation->getSchemaId(),
		];
	}//end subjectOf()

	/**
	 * Record the decision the body carries and answer with the updated relation.
	 *
	 * @param EntityRelationPatch $patch The relation, its id and the acting user.
	 *
	 * @return JSONResponse 200 with the relation, or 403 / 400 / 500.
	 */
	private function decideRelation(EntityRelationPatch $patch): JSONResponse {
		$body = $this->request->getParams();
		// Strip framework-injected keys; only the JSON body fields remain candidates.
		unset($body['id'], $body['_route']);

		try {
			$decided = $this->relationDecisions->decide(relation: $patch->relation, body: $body, actor: $patch->user);
		} catch (\Throwable $e) {
			return $this->decisionFailure(error: $e, relationId: $patch->id);
		}

		$data = $decided['relation']->jsonSerialize();
		$data['decisionRecord'] = $decided['decision']?->jsonSerialize();
		// The caller just took this decision, so it is theirs to see; masked
		// all the same so no relation leaves OpenRegister unfiltered.
		$data = $this->decisionVisibility->present(relation: $decided['relation'], userId: $patch->user->getUID(), serialised: $data);

		return new JSONResponse(data: $data, statusCode: Http::STATUS_OK);
	}//end decideRelation()

	/**
	 * The response for a decision that could not be taken: 403 when someone
	 * else owns it, 400 on invalid input, 500 (logged) on anything else.
	 *
	 * @param \Throwable $error      What the decision service threw.
	 * @param int        $relationId Relation row id.
	 *
	 * @return JSONResponse The error response.
	 */
	private function decisionFailure(\Throwable $error, int $relationId): JSONResponse {
		if ($error instanceof DecisionOwnedException) {
			return new JSONResponse(data: $error->getRefusal(), statusCode: Http::STATUS_FORBIDDEN);
		}

		if ($error instanceof CustomValidationException) {
			return new JSONResponse(
				data: ['error' => $error->getMessage(), 'details' => $error->getErrors()],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		return $this->internalError(error: $error, relationId: $relationId);
	}//end decisionFailure()

	/**
	 * Log an unexpected decision failure and answer 500.
	 *
	 * @param \Throwable $error      What the decision service threw.
	 * @param int        $relationId Relation row id.
	 *
	 * @return JSONResponse The 500 response.
	 */
	private function internalError(\Throwable $error, int $relationId): JSONResponse {
		$this->logger->error(
			message: '[EntityRelationsController] PATCH failed: ' . $error->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'relation_id' => $relationId, 'error' => $error->getMessage()]
		);
		return new JSONResponse(data: ['error' => 'internal_error'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end internalError()

	/**
	 * Log an expected denial (info), with this file and line first.
	 *
	 * @param string               $message The log message.
	 * @param array<string, mixed> $context The denial's context.
	 *
	 * @return void
	 */
	private function noteDenial(string $message, array $context): void {
		$this->logger->info(message: $message, context: array_merge(['file' => __FILE__, 'line' => __LINE__], $context));
	}//end noteDenial()

}//end class
