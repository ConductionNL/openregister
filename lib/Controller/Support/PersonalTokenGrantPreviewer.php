<?php

/**
 * OpenRegister PersonalTokenGrantPreviewer
 *
 * Answers what a draft grant would allow on one object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Rbac\StoredTokenGrant;
use OCA\OpenRegister\Service\Rbac\TokenGrant;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * POST /api/tokens/grants/preview after the sign-in check: the draft grant and
 * the object from the request, the object read without a grant, and the preview.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-or-consumer-may-carry-a-grant-narrower-than-its-user
 */
final class PersonalTokenGrantPreviewer {

	/**
	 * Constructor.
	 *
	 * @param IRequest                    $request  The request carrying the grant and the object.
	 * @param PersonalTokenGrantsServices $services Callers and previewing.
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly PersonalTokenGrantsServices $services,
	) {
	}//end __construct()

	/**
	 * The preview, or 422 without a grant and an object, or 404 when the object cannot be read.
	 *
	 * @return JSONResponse The preview, or a refusal.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-or-consumer-may-carry-a-grant-narrower-than-its-user
	 */
	public function respond(): JSONResponse {
		$grant = StoredTokenGrant::read(stored: $this->request->getParam(TokenGrant::KEY));
		$ref   = $this->objectRef();
		if ($grant === null || $ref === null) {
			return new JSONResponse(
				data: ['error' => 'a grant, a register, a schema and an object are required'],
				statusCode: Http::STATUS_UNPROCESSABLE_ENTITY
			);
		}

		$preview = $this->previewOf(grant: $grant, ref: $ref);
		if ($preview === null) {
			return new JSONResponse(data: ['error' => 'Object not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(data: $preview);
	}//end respond()

	/**
	 * What the grant allows on the object, or null when it cannot be read.
	 *
	 * @param TokenGrant $grant The draft grant.
	 * @param ObjectRef  $ref   The object.
	 *
	 * @return array<string, mixed>|null The preview, or null.
	 */
	private function previewOf(TokenGrant $grant, ObjectRef $ref): ?array {
		$object = $this->readableObject(ref: $ref);
		if ($object === null || $this->previewUnavailable() === true) {
			return null;
		}

		try {
			$schema = $this->services->previewing->schemas->find((string) $object->getSchema());
		} catch (Throwable $unreadable) {
			return null;
		}

		return $this->services->previewing->preview->preview(
			grant: $grant,
			target: ['schema' => $schema, 'object' => $object, 'now' => new DateTimeImmutable()]
		);
	}//end previewOf()

	/**
	 * The register, schema and object named in the request, or null when one is missing.
	 *
	 * @return ObjectRef|null The reference, or null.
	 */
	private function objectRef(): ?ObjectRef {
		$parts = [];
		foreach (['register', 'schema', 'object'] as $name) {
			$value = $this->param(name: $name);
			if ($value === null) {
				return null;
			}

			$parts[$name] = $value;
		}

		return new ObjectRef(register: $parts['register'], schema: $parts['schema'], id: $parts['object']);
	}//end objectRef()

	/**
	 * One non-empty string or integer request parameter, trimmed, or null.
	 *
	 * @param string $name The parameter.
	 *
	 * @return string|null
	 */
	private function param(string $name): ?string {
		$value = $this->request->getParam($name);
		if ((is_string($value) === true || is_int($value) === true) && trim((string) $value) !== '') {
			return trim((string) $value);
		}

		return null;
	}//end param()

	/**
	 * Whether the schema reader or the preview is missing on this instance.
	 *
	 * @return bool
	 */
	private function previewUnavailable(): bool {
		return $this->services->previewing->schemas === null || $this->services->previewing->preview === null;
	}//end previewUnavailable()

	/**
	 * The object as the caller may read it, outside any token grant.
	 *
	 * @param ObjectRef $ref The object.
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
}//end class
