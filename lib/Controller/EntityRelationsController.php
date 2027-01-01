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
use OCA\OpenRegister\Controller\Support\EntityRelationDecisionAnswer;
use OCA\OpenRegister\Controller\Support\EntityRelationPatch;
use OCA\OpenRegister\Controller\Support\EntityRelationsControllerServices;
use OCA\OpenRegister\Controller\Support\RelationSubjectWriteAccess;
use OCA\OpenRegister\Controller\Trait\RequiresJsonBodyTrait;
use OCA\OpenRegister\Kernel\Contracts\EntityRelationInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\EntityMentionDecisionsInterface;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;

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
	 * Whether the acting user may write the relation's parent file, object or email parent.
	 *
	 * @var RelationSubjectWriteAccess
	 */
	private readonly RelationSubjectWriteAccess $writeAccess;

	/**
	 * Records the decision and answers with the relation or the refusal.
	 *
	 * @var EntityRelationDecisionAnswer
	 */
	private readonly EntityRelationDecisionAnswer $decisions;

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
		$this->decisions = new EntityRelationDecisionAnswer(
			relationDecisions: $services->domain->relationDecisions,
			decisionVisibility: $services->domain->decisionVisibility,
			logger: $services->platform->session->logger,
		);
		$this->writeAccess = new RelationSubjectWriteAccess(services: $services);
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

		$patch = $this->patchFor(id: $id, user: $user);
		if ($patch instanceof JSONResponse) {
			return $patch;
		}

		return $this->decisions->answer(patch: $patch, body: $this->patchBody());
	}//end update()

	/**
	 * The PATCH of one relation by this user, or the answer that refuses it
	 * (404 for an unknown relation, or the refusal of {@see self::refusePatch()}).
	 *
	 * @param int   $id   Relation row id.
	 * @param IUser $user The signed-in user.
	 *
	 * @return EntityRelationPatch|JSONResponse The patch, or the refusing answer.
	 */
	private function patchFor(int $id, IUser $user): EntityRelationPatch|JSONResponse {
		$relation = $this->findRelation(id: $id);
		if ($relation instanceof JSONResponse) {
			return $relation;
		}

		$patch = new EntityRelationPatch(id: $id, relation: $relation, user: $user);
		return ($this->refusePatch(patch: $patch) ?? $patch);
	}//end patchFor()

	/**
	 * The request's JSON body fields, without the keys the framework injects.
	 *
	 * @return array<string, mixed> The body fields.
	 */
	private function patchBody(): array {
		$body = $this->request->getParams();
		unset($body['id'], $body['_route']);
		return $body;
	}//end patchBody()

	/**
	 * Load the relation row, answering 404 when it does not exist.
	 *
	 * @param int $id Relation row id.
	 *
	 * @return EntityRelationInterface|JSONResponse The relation, or the 404 answer.
	 */
	private function findRelation(int $id): EntityRelationInterface|JSONResponse {
		try {
			// The relation store's one implementation returns the stored row.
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
		if ($this->writeAccess->allows(relation: $patch->relation, userId: $actor) === false) {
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
	 * Log an expected denial (info), with this file and line first.
	 *
	 * @param string               $message The log message.
	 * @param array<string, mixed> $context The denial's context.
	 *
	 * @return void
	 */
	private function noteDenial(string $message, array $context): void {
		$this->session->logger->info(message: $message, context: array_merge(['file' => __FILE__, 'line' => __LINE__], $context));
	}//end noteDenial()
}//end class
