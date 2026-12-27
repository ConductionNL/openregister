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

use OCA\OpenRegister\Controller\Support\AuthDenialWarning;
use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\EntityRelationPatch;
use OCA\OpenRegister\Controller\Support\EntityRelationsControllerServices;
use OCA\OpenRegister\Controller\Trait\RequiresJsonBodyTrait;
use OCA\OpenRegister\Kernel\Contracts\EntityRelationInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\EntityMentionDecisionsInterface;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\EmailLinkParentInterface;
use OCA\OpenRegister\Service\Decision\DecisionOwnedException;
use OCA\OpenRegister\Service\Decision\DecisionVisibilityInterface;
use OCA\OpenRegister\Service\Decision\RelationDecisionServiceInterface;
use OCA\OpenRegister\Service\Decision\ReviewPolicyFileOwners;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\File;
use OCP\Files\IRootFolder;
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
	 * Nextcloud root folder (for file lookups).
	 *
	 * @var IRootFolder
	 */
	private readonly IRootFolder $rootFolder;

	/**
	 * RBAC verdict for object-bound relations.
	 *
	 * @var ObjectAccessInterface
	 */
	private readonly ObjectAccessInterface $permissionHandler;

	/**
	 * ObjectEntity loader (for object-bound authz).
	 *
	 * @var MagicObjectFinderInterface
	 */
	private readonly MagicObjectFinderInterface $magicMapper;

	/**
	 * Schema loader (for hasPermission inputs) and register loader (for object lookup disambiguation).
	 *
	 * @var RegisterSchemaCatalogInterface
	 */
	private readonly RegisterSchemaCatalogInterface $catalog;

	/**
	 * Email link parent reader (for email-bound authz indirection).
	 *
	 * @var EmailLinkParentInterface
	 */
	private readonly EmailLinkParentInterface $emailLinkParents;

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
	 * The object that owns a file in OpenRegister's own tree.
	 *
	 * @var ReviewPolicyFileOwners|null
	 */
	private readonly ?ReviewPolicyFileOwners $fileOwners;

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
		$this->rootFolder = $services->platform->rootFolder;
		$this->catalog = $services->mappers->catalog;
		$this->magicMapper = $this->catalog->tables();
		$this->emailLinkParents = $services->links->emailLinkParents;
		$this->logger = $services->platform->session->logger;
		$this->assignDomainServices(services: $services);
	}//end __construct()

	/**
	 * Take the permission handler, relation decisions, decision visibility and file owners.
	 *
	 * @param EntityRelationsControllerServices $services The entity relations controller services.
	 *
	 * @return void
	 */
	private function assignDomainServices(EntityRelationsControllerServices $services): void {
		$this->permissionHandler = $services->domain->permissionHandler;
		$this->relationDecisions = $services->domain->relationDecisions;
		$this->decisionVisibility = $services->domain->decisionVisibility;
		$this->fileOwners = $services->domain->fileOwners;
	}//end assignDomainServices()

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
		if ($this->actorCanWriteRelationSubject(relation: $patch->relation, userId: $actor) === false) {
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

	/**
	 * Log a denial caused by a failed lookup (warning), with this file and line first.
	 *
	 * @param string               $message The log message.
	 * @param array<string, mixed> $context The denial's context.
	 *
	 * @return void
	 */
	private function warnDenial(string $message, array $context): void {
		$this->logger->warning(message: $message, context: array_merge(['file' => __FILE__, 'line' => __LINE__], $context));
	}//end warnDenial()

	/**
	 * Check that the acting user can write the relation's parent file or object.
	 *
	 * Resolution order (per `entity-relation-grondslagen` design.md §authz):
	 *   1. If the relation has `fileId` — the file MUST be present in the
	 *      acting user's user-folder and `isUpdateable()` MUST return true.
	 *   2. Else if the relation has `objectId` — the caller MUST hold
	 *      `update` on the underlying ObjectEntity per the same
	 *      ObjectAccessInterface verdict the rest of OR uses for object writes.
	 *   3. Else if the relation has `emailId` — the email's parent
	 *      ObjectEntity is looked up via EmailLink, then the same
	 *      object-update verdict applies. Email links without a parent
	 *      object cannot satisfy an authz check and are denied.
	 *   4. Otherwise — deny.
	 *
	 * Every denial path is logged at `info` (expected operator denials)
	 * or `warning` (lookup failures) so unexpected drift is visible.
	 *
	 * @param EntityRelationInterface $relation Relation row.
	 * @param string $userId Acting user UID.
	 *
	 * @return bool True when the acting user may write.
	 */
	private function actorCanWriteRelationSubject(EntityRelationInterface $relation, string $userId): bool {
		$fileId = $relation->getFileId();
		if ($this->isPositiveId(id: $fileId) === true) {
			return $this->canWriteFile(fileId: $fileId, userId: $userId);
		}

		$objectId = $relation->getObjectId();
		if ($this->isPositiveId(id: $objectId) === true) {
			return $this->canUpdateObject(relation: $relation, userId: $userId);
		}

		$emailId = $relation->getEmailId();
		if ($this->isPositiveId(id: $emailId) === true) {
			return $this->canUpdateEmailParentObject(emailId: $emailId, userId: $userId);
		}

		return false;
	}//end actorCanWriteRelationSubject()

	/**
	 * Whether a subject id is set: not null and above zero.
	 *
	 * @param int|null $id The id.
	 *
	 * @return bool
	 */
	private function isPositiveId(?int $id): bool {
		return $id !== null && $id > 0;
	}//end isPositiveId()

	/**
	 * File-bound authz: the file reachable in the acting user's user-folder
	 * and writable (isUpdateable), or a file of an object the user may update.
	 *
	 * An object's files live in the openregister account's home, not in the
	 * reader's, so the user-folder check alone refused every reviewer of an
	 * object's file. Such a file follows its object's `update` rule, the same
	 * verdict an object-bound relation gets.
	 *
	 * @param int $fileId Nextcloud file node id.
	 * @param string $userId Acting user UID.
	 *
	 * @return bool
	 */
	private function canWriteFile(int $fileId, string $userId): bool {
		try {
			return $this->canWriteFileNode(fileId: $fileId, userId: $userId);
		} catch (\Throwable $e) {
			$this->warnDenial(
				message: '[EntityRelationsController] File-bound auth check raised exception, denying',
				context: ['file_id' => $fileId, 'error' => $e->getMessage()]
			);
			return false;
		}
	}//end canWriteFile()

	/**
	 * The file node verdict: writable in the user's folder, or, when the
	 * user's folder does not hold it, the verdict of the object owning it.
	 *
	 * @param int    $fileId Nextcloud file node id.
	 * @param string $userId Acting user UID.
	 *
	 * @return bool
	 */
	private function canWriteFileNode(int $fileId, string $userId): bool {
		$nodes = $this->rootFolder->getUserFolder($userId)->getById($fileId);
		if (empty($nodes) === true) {
			return $this->canUpdateFileObject(fileId: $fileId, userId: $userId);
		}

		$node = $nodes[0];
		if (($node instanceof File) === false) {
			return false;
		}

		return $node->isUpdateable();
	}//end canWriteFileNode()

	/**
	 * Object-bound authz: caller MUST hold `update` permission on the
	 * specific ObjectEntity. Reuses `ObjectAccessInterface::hasPermission`
	 * — the same verdict the rest of OR runs for object writes, so this
	 * PATCH cannot grant access the saveObject path would have denied.
	 *
	 * Lookup uses register + schema disambiguation when both are
	 * available (the multi-table magic schema means object_id is not
	 * globally unique). When either is missing on the relation, falls
	 * back to the magic-mapper's cross-table find, which yields
	 * `DoesNotExistException` if no match — denied.
	 *
	 * @param EntityRelationInterface $relation Relation row with a positive object id.
	 * @param string         $userId   Acting user UID.
	 *
	 * @return bool
	 */
	private function canUpdateObject(EntityRelationInterface $relation, string $userId): bool {
		$object = $this->resolveRelationObject(relation: $relation);
		if ($object === null) {
			return false;
		}

		return $this->mayUpdate(object: $object, schemaId: $relation->getSchemaId(), userId: $userId, subjectId: $relation->getObjectId());
	}//end canUpdateObject()

	/**
	 * Whether the user may update the object that owns a file in OpenRegister's own tree.
	 *
	 * @param int    $fileId The file.
	 * @param string $userId Acting user UID.
	 *
	 * @return bool False when the file is not found, belongs to no object, or the object refuses.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	private function canUpdateFileObject(int $fileId, string $userId): bool {
		if ($this->fileOwners === null) {
			return false;
		}

		$object = $this->owningObject(fileId: $fileId);
		if ($object === null) {
			return false;
		}

		return $this->mayUpdate(object: $object, schemaId: null, userId: $userId, subjectId: $fileId);
	}//end canUpdateFileObject()

	/**
	 * The object owning a file, or null when there is none or it cannot be found (logged).
	 *
	 * @param int $fileId The file.
	 *
	 * @return ObjectEntity|null
	 */
	private function owningObject(int $fileId): ?ObjectEntity {
		try {
			return $this->fileOwners?->objectOwningFile(fileId: $fileId);
		} catch (\Throwable $error) {
			$this->logger->warning(
				message: '[EntityRelationsController] The file\'s object could not be found, denying',
				context: ['file_id' => $fileId, 'error' => $error->getMessage()]
			);
			return null;
		}
	}//end owningObject()

	/**
	 * Whether the user holds `update` on the object, under its schema's rules.
	 *
	 * @param ObjectEntity $object   The object.
	 * @param string|null  $schemaId The schema the relation names, or null for the object's own.
	 * @param string       $userId    Acting user UID.
	 * @param int|null     $subjectId The relation's object or file id, for the denial log.
	 *
	 * @return bool
	 */
	private function mayUpdate(ObjectEntity $object, ?string $schemaId, string $userId, ?int $subjectId): bool {
		$resolvedSchemaId = ($schemaId ?? (string)$object->getSchema());
		$resolvedSchema   = $this->loadSchemaOrDeny(
			schemaId: $resolvedSchemaId,
			warning: self::schemaDenial(schemaId: $resolvedSchemaId, subjectId: $subjectId)
		);
		if ($resolvedSchema === null) {
			return false;
		}

		return $this->permissionHandler->hasPermission(
			ask: $this->updateAsk(schema: $resolvedSchema, object: $object)->askedBy(userId: $userId, objectOwner: $object->getOwner())
		);
	}//end mayUpdate()

	/**
	 * The denial logged when an object-bound check cannot load the schema.
	 *
	 * @param string   $schemaId  The schema that could not be loaded.
	 * @param int|null $subjectId The relation's object or file id.
	 *
	 * @return AuthDenialWarning
	 */
	private static function schemaDenial(string $schemaId, ?int $subjectId): AuthDenialWarning {
		return new AuthDenialWarning(
			message: '[EntityRelationsController] Object-bound auth check could not load schema, denying',
			context: ['object_id' => $subjectId, 'schema_id' => $schemaId]
		);
	}//end schemaDenial()

	/**
	 * The `update` ask about one object; the caller adds who asks.
	 *
	 * @param Schema       $schema The object's schema.
	 * @param ObjectEntity $object The object.
	 *
	 * @return PermissionAsk The ask.
	 */
	private function updateAsk(Schema $schema, ObjectEntity $object): PermissionAsk {
		return (new PermissionAsk(schema: $schema, action: 'update'))->about(object: $object, register: null);
	}//end updateAsk()

	/**
	 * Resolve the relation's object, disambiguated by register and schema when given.
	 *
	 * @param EntityRelationInterface $relation Relation row with a positive object id.
	 *
	 * @return ObjectEntity|null The object, or null (logged) when any lookup fails.
	 */
	private function resolveRelationObject(EntityRelationInterface $relation): ObjectEntity|null {
		try {
			return $this->magicMapper->find(
				identifier: $relation->getObjectId(),
				register: $this->findRegister(registerId: $relation->getRegisterId()),
				schema: $this->findSchema(schemaId: $relation->getSchemaId())
			);
		} catch (\Throwable $e) {
			$this->warnUnresolved(relation: $relation, error: $e);
			return null;
		}
	}//end resolveRelationObject()

	/**
	 * Log that a relation's object could not be resolved, so the check denies.
	 *
	 * @param EntityRelationInterface $relation The relation.
	 * @param \Throwable     $error    Why the lookup failed.
	 *
	 * @return void
	 */
	private function warnUnresolved(EntityRelationInterface $relation, \Throwable $error): void {
		$this->warnDenial(
			message: '[EntityRelationsController] Object-bound auth check could not resolve object, denying',
			context: [
				'object_id'   => $relation->getObjectId(),
				'register_id' => $relation->getRegisterId(),
				'schema_id'   => $relation->getSchemaId(),
				'error'       => $error->getMessage(),
			]
		);
	}//end warnUnresolved()

	/**
	 * The register of an id, or null when there is no id.
	 *
	 * @param int|string|null $registerId The register id, or null.
	 *
	 * @return Register|null The register.
	 */
	private function findRegister(int|string|null $registerId): ?Register {
		if ($registerId === null) {
			return null;
		}

		return $this->catalog->registers()->find($registerId);
	}//end findRegister()

	/**
	 * The schema of an id, or null when there is no id.
	 *
	 * @param int|string|null $schemaId The schema id, or null.
	 *
	 * @return Schema|null The schema.
	 */
	private function findSchema(int|string|null $schemaId): ?Schema {
		if ($schemaId === null) {
			return null;
		}

		return $this->catalog->schemas()->find($schemaId);
	}//end findSchema()

	/**
	 * Load the schema the permission verdict is taken against.
	 *
	 * @param string            $schemaId The schema identifier.
	 * @param AuthDenialWarning $warning  The warning logged, with its subject keys, when it does not load.
	 *
	 * @return Schema|null The schema, or null (logged) when it does not load.
	 */
	private function loadSchemaOrDeny(string $schemaId, AuthDenialWarning $warning): ?Schema {
		try {
			return $this->catalog->schemas()->find($schemaId);
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: $warning->message,
				context: array_merge(
					['file' => __FILE__, 'line' => __LINE__],
					$warning->context,
					['error' => $e->getMessage()]
				)
			);
			return null;
		}
	}//end loadSchemaOrDeny()

	/**
	 * Email-bound authz: emails are linked to an ObjectEntity via
	 * EmailLink, so the operator must hold `update` on the parent
	 * object. Email links without a parent object cannot satisfy
	 * authz and are denied (orphan/system-generated links).
	 *
	 * @param int $emailId EmailLink row id.
	 * @param string $userId Acting user UID.
	 *
	 * @return bool
	 */
	private function canUpdateEmailParentObject(int $emailId, string $userId): bool {
		$parent = $this->loadEmailParentWithObject(emailId: $emailId, userId: $userId);
		if ($parent === null) {
			return false;
		}

		$object = $this->resolveEmailParent(emailId: $emailId, parent: $parent);
		if ($object === null) {
			return false;
		}

		$schema = $this->emailParentSchema(object: $object, emailId: $emailId);
		return $schema !== null && $this->permissionHandler->hasPermission(
			ask: $this->updateAsk(schema: $schema, object: $object)->askedBy(userId: $userId, objectOwner: $object->getOwner())
		);
	}//end canUpdateEmailParentObject()

	/**
	 * The email's EmailLink parent, or null (logged) when it cannot be
	 * loaded or names no parent object.
	 *
	 * @param int    $emailId EmailLink row id.
	 * @param string $userId  Acting user UID.
	 *
	 * @return array<string, mixed>|null The parent: objectUuid, registerId.
	 */
	private function loadEmailParentWithObject(int $emailId, string $userId): ?array {
		$parent = $this->loadEmailParent(emailId: $emailId);
		// The column is `?string`. Guard via empty() so we catch both null
		// and empty-string parents.
		if ($parent !== null && empty($parent['objectUuid']) === true) {
			$this->noteDenial(
				message: '[EntityRelationsController] Email-bound PATCH denied — EmailLink has no parent object',
				context: ['email_id' => $emailId, 'actor' => $userId]
			);
			return null;
		}

		return $parent;
	}//end loadEmailParentWithObject()

	/**
	 * The schema of an email's parent object, or null (logged) when it cannot be loaded.
	 *
	 * @param ObjectEntity $object  The parent object.
	 * @param int          $emailId EmailLink row id.
	 *
	 * @return Schema|null The schema.
	 */
	private function emailParentSchema(ObjectEntity $object, int $emailId): ?Schema {
		return $this->loadSchemaOrDeny(
			schemaId: (string)$object->getSchema(),
			warning: new AuthDenialWarning(
				message: '[EntityRelationsController] Email-bound auth check could not load parent schema, denying',
				context: ['email_id' => $emailId, 'schema_id' => $object->getSchema()]
			)
		);
	}//end emailParentSchema()

	/**
	 * Load the parent of the email link a relation hangs off.
	 *
	 * @param int $emailId EmailLink row id.
	 *
	 * @return array{objectUuid: string|null, registerId: int|null}|null The parent, or null (logged) when the link does not load.
	 */
	private function loadEmailParent(int $emailId): ?array {
		try {
			return $this->emailLinkParents->parentOf(emailLinkId: $emailId);
		} catch (\Throwable $e) {
			$this->warnDenial(
				message: '[EntityRelationsController] Email-bound auth check could not load EmailLink, denying',
				context: ['email_id' => $emailId, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end loadEmailParent()

	/**
	 * Resolve the email's parent object, in its register when the link names one.
	 *
	 * @param int   $emailId EmailLink row id.
	 * @param array{objectUuid: string|null, registerId: int|null} $parent The link's parent, with a non-empty object uuid.
	 *
	 * @return ObjectEntity|null The parent, or null (logged) when it does not resolve.
	 */
	private function resolveEmailParent(int $emailId, array $parent): ?ObjectEntity {
		$parentObjectUuid = (string)$parent['objectUuid'];
		try {
			return $this->magicMapper->find(identifier: $parentObjectUuid, register: $this->emailParentRegister(parent: $parent));
		} catch (\Throwable $e) {
			$this->warnDenial(
				message: '[EntityRelationsController] Email-bound auth check could not resolve parent object, denying',
				context: ['email_id' => $emailId, 'object_uuid' => $parentObjectUuid, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end resolveEmailParent()

	/**
	 * The register an email link names, or null when it names none.
	 *
	 * @param array<string, mixed> $parent The link's parent: objectUuid, registerId.
	 *
	 * @return Register|null The register.
	 */
	private function emailParentRegister(array $parent): ?Register {
		// Defensively coerce via empty(): the register id may be null
		// or 0 when the link names no register.
		if (empty($parent['registerId']) === true) {
			return null;
		}

		return $this->catalog->registers()->find((string)$parent['registerId']);
	}//end emailParentRegister()
}//end class
