<?php

/**
 * OpenRegister personal token grant preview run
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

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Rbac\TokenGrant;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * Answers the grant preview: what a grant would let its token do on an object.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-or-consumer-may-carry-a-grant-narrower-than-its-user
 */
final class PersonalTokenGrantPreviewRun {
	/**
	 * Bundle the services.
	 *
	 * @param PersonalTokenGrantsServices $services Store, callers, issuing and previewing.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-or-consumer-may-carry-a-grant-narrower-than-its-user
	 */
	public function __construct(
		private readonly PersonalTokenGrantsServices $services,
	) {
	}//end __construct()

	/**
	 * The preview for the grant and object the request names: 422 when either is missing, 404 when the object cannot be read.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return JSONResponse `{verbs: [{verb, holder, token}], expired, empty}`, or the refusal.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-or-consumer-may-carry-a-grant-narrower-than-its-user
	 */
	public function answer(IRequest $request): JSONResponse {
		$grant = TokenGrant::fromStored(stored: $request->getParam(TokenGrant::KEY));
		$ref   = $this->objectRef(request: $request);
		if ($grant === null || $ref === null) {
			return self::refusal(status: Http::STATUS_UNPROCESSABLE_ENTITY, message: 'a grant, a register, a schema and an object are required');
		}

		$preview = $this->previewOf(grant: $grant, ref: $ref);
		if ($preview === null) {
			return self::refusal(status: Http::STATUS_NOT_FOUND, message: 'Object not found');
		}

		return new JSONResponse(data: $preview);
	}//end answer()

	/**
	 * What the grant would let its token do on the object, or null when the
	 * object cannot be read or the preview is not wired.
	 *
	 * @param TokenGrant $grant The grant.
	 * @param ObjectRef  $ref   The object asked about.
	 *
	 * @return array<string, mixed>|null The preview.
	 */
	private function previewOf(TokenGrant $grant, ObjectRef $ref): array|null {
		$object = $this->readableObject(ref: $ref);
		if ($object === null || $this->services->previewing->schemas === null || $this->services->previewing->preview === null) {
			return null;
		}

		try {
			$schema = $this->services->previewing->schemas->find((string) $object->getSchema());
		} catch (Throwable $unreadable) {
			return null;
		}

		return $this->services->previewing->preview->preview(
			grant: $grant,
			on: ['schema' => $schema, 'object' => $object, 'now' => new DateTimeImmutable()]
		);
	}//end previewOf()

	/**
	 * The object the preview is asked about, from the request.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return ObjectRef|null The reference, or null when a part is missing.
	 */
	private function objectRef(IRequest $request): ObjectRef|null {
		$parts = [];
		foreach (['register', 'schema', 'object'] as $name) {
			$value = $request->getParam($name);
			if (is_string($value) === false && is_int($value) === false) {
				return null;
			}

			$value = trim((string) $value);
			if ($value === '') {
				return null;
			}

			$parts[$name] = $value;
		}

		return new ObjectRef(register: $parts['register'], schema: $parts['schema'], id: $parts['object']);
	}//end objectRef()

	/**
	 * The object, when the caller may read it; read with no grant bound so the
	 * preview is asked of the caller's own rights.
	 *
	 * @param ObjectRef $ref The object asked about.
	 *
	 * @return ObjectEntity|null The object, or null.
	 */
	private function readableObject(ObjectRef $ref): ?ObjectEntity {
		$gate = $this->services->previewing->gate;
		if ($gate === null) {
			return null;
		}

		return $this->services->callers->source->runWithoutGrant(fn (): ?ObjectEntity => $gate->resolve(ref: $ref));
	}//end readableObject()

	/**
	 * A refusal body.
	 *
	 * @param int    $status  The HTTP status.
	 * @param string $message The reason.
	 *
	 * @return JSONResponse The refusal.
	 */
	private static function refusal(int $status, string $message): JSONResponse {
		return new JSONResponse(data: ['error' => $message], statusCode: $status);
	}//end refusal()
}//end class
