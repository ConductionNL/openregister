<?php

/**
 * OpenRegister flow node subject gate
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUserSession;
use Throwable;

/**
 * Resolves the subject of a direct node run and requires the caller's update permission on it.
 *
 * @spec openspec/specs/flow-run-node/spec.md#requirement-direct-invocation-is-authorized-against-the-subject-object
 */
final class FlowNodeSubjectGate {

	/**
	 * Loads the subject, scoped to the caller's organisation.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objects;

	/**
	 * Resolves the subject's schema.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemas;

	/**
	 * The object-RBAC evaluator.
	 *
	 * @var PermissionCheckInterface
	 */
	private readonly PermissionCheckInterface $permissions;

	/**
	 * Names the calling user.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects Subject loader.
	 * @param SchemaMapperInterface $schemas Schema lookup.
	 * @param PermissionCheckInterface $permissions Object-RBAC evaluator.
	 * @param IUserSession $userSession The calling user's session.
	 *
	 * @return void
	 */
	public function __construct(
		ObjectOperationsInterface $objects,
		SchemaMapperInterface $schemas,
		PermissionCheckInterface $permissions,
		IUserSession $userSession,
	) {
		$this->objects     = $objects;
		$this->schemas     = $schemas;
		$this->permissions = $permissions;
		$this->userSession = $userSession;

	}//end __construct()

	/**
	 * Resolve the subject and require the caller's own update permission on
	 * it — RN-1(c)'s second, independent half.
	 *
	 * Loaded through `ObjectService::find()` with `_rbac: false` but
	 * `_multitenancy: true`: multitenancy still scopes existence to the
	 * caller's own organisation (an object in another tenant answers 404,
	 * the same non-oracle refusal every cross-tenant lookup in this codebase
	 * gives), but RBAC is evaluated explicitly, next, so a 403 can say WHY —
	 * "you may not write to this object" is meaningfully different
	 * information from "no such object", and unlike a cross-tenant probe,
	 * exposing that difference within the caller's OWN organisation is not a
	 * new information leak: ADR-022/023's `object-op` path already answers
	 * exactly this way.
	 *
	 * @param array<string, mixed> $subjectRef `{uuid, register, schema}` from the request body.
	 *
	 * @return array{object: ObjectEntity, ref: array<string, string>}|JSONResponse
	 *         The loaded subject and its reference, or a 4xx refusal.
	 *
	 * @spec openspec/specs/flow-run-node/spec.md#requirement-direct-invocation-is-authorized-against-the-subject-object
	 */
	public function resolveAuthorizedSubject(array $subjectRef): array|JSONResponse {
		$ref = $this->subjectReference(subjectRef: $subjectRef);
		if ($ref instanceof JSONResponse) {
			return $ref;
		}

		$object = $this->updatableSubject(ref: $ref);
		if ($object instanceof JSONResponse) {
			return $object;
		}

		return [
			'object' => $object,
			'ref' => $ref,
		];
	}//end resolveAuthorizedSubject()

	/**
	 * The subject, when it loads and the caller may update it.
	 *
	 * @param array<string, string> $ref `{uuid, register, schema}`.
	 *
	 * @return ObjectEntity|JSONResponse The subject, or the 404 / 403 refusal.
	 *
	 * @spec openspec/specs/flow-run-node/spec.md#requirement-direct-invocation-is-authorized-against-the-subject-object
	 */
	private function updatableSubject(array $ref): ObjectEntity|JSONResponse {
		$object = $this->loadSubject(ref: $ref);
		if ($object === null) {
			return new JSONResponse(['error' => 'No such object.'], Http::STATUS_NOT_FOUND);
		}

		return ($this->refuseSubjectUpdate(object: $object) ?? $object);
	}//end updatableSubject()

	/**
	 * The trimmed subject reference, or the 400 when a part of it is missing.
	 *
	 * @param array<string, mixed> $subjectRef `{uuid, register, schema}` from the request body.
	 *
	 * @return array<string, string>|JSONResponse `{uuid, register, schema}`, or the 400.
	 *
	 * @spec openspec/specs/flow-run-node/spec.md#requirement-direct-invocation-is-authorized-against-the-subject-object
	 */
	private function subjectReference(array $subjectRef): array|JSONResponse {
		$uuid = trim((string)($subjectRef['uuid'] ?? ''));
		$register = trim((string)($subjectRef['register'] ?? ''));
		$schema = trim((string)($subjectRef['schema'] ?? ''));

		if ($uuid === '' || $register === '' || $schema === '') {
			return new JSONResponse(
				['error' => 'A subject needs uuid, register and schema.'],
				Http::STATUS_BAD_REQUEST
			);
		}

		return ['uuid' => $uuid, 'register' => $register, 'schema' => $schema];
	}//end subjectReference()

	/**
	 * Load the subject in the caller's organisation, RBAC evaluated separately.
	 *
	 * @param array<string, string> $ref `{uuid, register, schema}`.
	 *
	 * @return ObjectEntity|null The subject, or null when it does not load.
	 *
	 * @spec openspec/specs/flow-run-node/spec.md#requirement-direct-invocation-is-authorized-against-the-subject-object
	 */
	private function loadSubject(array $ref): ObjectEntity|null {
		try {
			$object = $this->findSubject(ref: $ref);
		} catch (Throwable $e) {
			return null;
		}

		if (($object instanceof ObjectEntity) === false) {
			return null;
		}

		return $object;
	}//end loadSubject()

	/**
	 * Find the subject: multitenancy on, RBAC off, not audited.
	 *
	 * @param array<string, string> $ref `{uuid, register, schema}`.
	 *
	 * @return ObjectEntity|null The subject, or null when the lookup finds none.
	 *
	 * @spec openspec/specs/flow-run-node/spec.md#requirement-direct-invocation-is-authorized-against-the-subject-object
	 */
	private function findSubject(array $ref): ?ObjectEntity {
		return $this->objects->find(
			id: $ref['uuid'],
			// This load is the boundary CHECK, not the business read — the
			// node itself performs whatever reads/writes it is built to,
			// and those are what should appear in the audit trail. Auditing
			// this preliminary load too would double every direct-invoke
			// call in the trail for a read that touched no shown data.
			options: new ObjectFindOptions(register: $ref['register'], schema: $ref['schema'], audit: false),
			_rbac: false,
			_multitenancy: true
		);
	}//end findSubject()

	/**
	 * Refuse the run unless the caller may update the subject; no decision is a refusal.
	 *
	 * @param ObjectEntity $object The subject.
	 *
	 * @return JSONResponse|null The 403, or null when the caller may update it.
	 *
	 * @spec openspec/specs/flow-run-node/spec.md#requirement-direct-invocation-is-authorized-against-the-subject-object
	 */
	private function refuseSubjectUpdate(ObjectEntity $object): JSONResponse|null {
		try {
			$schemaEntity = $this->schemas->find(id: (string)$object->getSchema(), _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			// The object resolved but its own schema did not — an internal
			// inconsistency, not the caller's fault, but still no way to
			// evaluate a permission. Fails CLOSED: no way to decide is a
			// refusal, never an allow.
			return new JSONResponse(['error' => 'The subject\'s schema could not be resolved.'], Http::STATUS_FORBIDDEN);
		}

		if ($this->callerMayUpdate(schema: $schemaEntity, object: $object) === false) {
			return new JSONResponse(
				['error' => 'You do not have permission to act on this object.'],
				Http::STATUS_FORBIDDEN
			);
		}

		return null;
	}//end refuseSubjectUpdate()

	/**
	 * Whether the caller holds the object-RBAC update permission on the subject.
	 *
	 * @param Schema       $schema The subject's schema.
	 * @param ObjectEntity $object The subject.
	 *
	 * @return bool Whether the caller may update it.
	 *
	 * @spec openspec/specs/flow-run-node/spec.md#requirement-direct-invocation-is-authorized-against-the-subject-object
	 */
	private function callerMayUpdate(Schema $schema, ObjectEntity $object): bool {
		return $this->permissions->hasPermission(
			ask: (new PermissionAsk(schema: $schema, action: 'update'))
				->askedBy(userId: $this->callerUid(), objectOwner: $object->getOwner())
				->about(object: $object, register: null),
			_rbac: true
		);
	}//end callerMayUpdate()

	/**
	 * The current caller's uid, or null when anonymous.
	 *
	 * @return string|null
	 */
	public function callerUid(): ?string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		return $user->getUID();
	}//end callerUid()
}//end class
