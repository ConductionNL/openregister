<?php

/**
 * OpenRegister ManualEntityEndpoint
 *
 * The body of POST /api/files/{fileId}/manual-entities after the JSON body
 * check: reads and validates the request, adds the manual entity through the
 * service, and answers with its matches or the failure. The log lines keep
 * the controller's prefix, so the logs read as before.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Files\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller\Support;

use OCA\OpenRegister\Exception\ManualEntityException;
use OCA\OpenRegister\Files\Service\File\ManualEntityRequest;
use OCA\OpenRegister\Files\Service\File\ManualEntityResult;
use OCA\OpenRegister\Files\Service\File\ManualEntityService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;
/**
 * Adds an operator-supplied manual entity to a file and answers the request.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class ManualEntityEndpoint {
	/**
	 * The HTTP status of each manual entity failure other than `forbidden`.
	 *
	 * An unknown reason answers 500.
	 *
	 * @var array<string,int>
	 */
	private const STATUS = [
		ManualEntityException::REASON_FILE_NOT_EXTRACTED => Http::STATUS_UNPROCESSABLE_ENTITY,
		ManualEntityException::REASON_REGEX_COMPILE_FAILURE => Http::STATUS_BAD_REQUEST,
		ManualEntityException::REASON_UNSUPPORTED_ENTITY_TYPE => Http::STATUS_BAD_REQUEST,
		ManualEntityException::REASON_INTERNAL_ERROR => Http::STATUS_INTERNAL_SERVER_ERROR,
	];

	/**
	 * The signed-in user.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Adds the entity and its relations.
	 *
	 * @var ManualEntityService
	 */
	private readonly ManualEntityService $manualEntityService;

	/**
	 * Bundle the collaborators.
	 *
	 * @param IRequest                   $request  The request whose body names the entity.
	 * @param FileTextControllerServices $services The controller's session and domain services.
	 */
	public function __construct(
		private readonly IRequest $request,
		FileTextControllerServices $services,
	) {
		$this->userSession         = $services->session->userSession;
		$this->logger              = $services->session->logger;
		$this->manualEntityService = $services->domain->manualEntityService;
	}//end __construct()

	/**
	 * Add the request's manual entity to a file and answer with its matches.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return JSONResponse 201 on matches, 200 on zero matches, 4xx / 5xx on failure.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function add(int $fileId): JSONResponse {
		$manualEntity = $this->manualEntityRequest(fileId: $fileId);
		if ($manualEntity instanceof JSONResponse) {
			return $manualEntity;
		}

		$this->logManualEntityRequest(request: $manualEntity);

		return $this->runManualEntity(request: $manualEntity);
	}//end add()

	/**
	 * The signed-in caller's manual entity request for a file, or the 401 / 400 that refuses it.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return ManualEntityRequest|JSONResponse The request, or the refusal.
	 */
	private function manualEntityRequest(int $fileId): ManualEntityRequest|JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'unauthenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$input   = $this->manualEntityInput();
		$invalid = $this->invalidManualEntityField(input: $input);
		if ($invalid !== null) {
			return new JSONResponse(data: ['error' => 'invalid_request', 'field' => $invalid], statusCode: Http::STATUS_BAD_REQUEST);
		}

		return (new ManualEntityRequest(fileId: $fileId, value: $input['value'], type: $input['type'], actor: $user))
			->withMatching(wholeWord: $input['wholeWord'], caseSensitive: $input['caseSensitive']);
	}//end manualEntityRequest()

	/**
	 * The first required manual entity field that is empty.
	 *
	 * @param array{value: string, type: string} $input The manual entity fields.
	 *
	 * @return string|null `value` or `type`, or null when both are given.
	 */
	private function invalidManualEntityField(array $input): ?string {
		foreach (['value', 'type'] as $field) {
			if ($input[$field] === '') {
				return $field;
			}
		}

		return null;
	}//end invalidManualEntityField()

	/**
	 * Log the shape of a manual entity request.
	 *
	 * ADR-005 PII rule: the request is logged WITHOUT the value, only its length.
	 *
	 * @param ManualEntityRequest $request The request.
	 *
	 * @return void
	 */
	private function logManualEntityRequest(ManualEntityRequest $request): void {
		$this->logger->info(
			message: '[FileTextController] addManualEntity request',
			context: [
				'file'          => __FILE__,
				'line'          => __LINE__,
				'fileId'        => $request->fileId,
				'type'          => $request->type,
				'wholeWord'     => $request->wholeWord(),
				'caseSensitive' => $request->caseSensitive(),
				'valueLength'   => strlen($request->value),
				'actor'         => $request->actor->getUID(),
			]
		);
	}//end logManualEntityRequest()

	/**
	 * Add a manual entity and answer with its matches, or with the failure.
	 *
	 * @param ManualEntityRequest $request The validated request.
	 *
	 * @return JSONResponse 201 / 200 with the entity and its matches, or 4xx / 5xx.
	 */
	private function runManualEntity(ManualEntityRequest $request): JSONResponse {
		try {
			$result = $this->manualEntityService->addManualEntity(request: $request);
		} catch (ManualEntityException $e) {
			return $this->mapManualEntityException(exception: $e, fileId: $request->fileId);
		} catch (Throwable $e) {
			$this->logger->error(
				message: '[FileTextController] addManualEntity unexpected failure',
				context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $request->fileId, 'error' => $e->getMessage()]
			);
			return new JSONResponse(data: ['error' => 'internal_error'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}//end try

		return $this->formatManualEntityResponse(result: $result);
	}//end runManualEntity()

	/**
	 * The manual entity fields of the request body, with their defaults.
	 *
	 * @return array{value: string, type: string, wholeWord: bool, caseSensitive: bool} The fields.
	 */
	private function manualEntityInput(): array {
		$body  = $this->request->getParams();
		$input = ['value' => '', 'type' => '', 'wholeWord' => true, 'caseSensitive' => true];
		foreach (['value', 'type'] as $key) {
			if (isset($body[$key]) === true) {
				$input[$key] = (string)$body[$key];
			}
		}

		foreach (['wholeWord', 'caseSensitive'] as $key) {
			if (isset($body[$key]) === true) {
				$input[$key] = (bool)$body[$key];
			}
		}

		return $input;
	}//end manualEntityInput()

	/**
	 * Translate a `ManualEntityException` to the matching HTTP response.
	 *
	 * Per the spec:
	 *   file_not_extracted      → 422 (operator must run extraction first)
	 *   regex_compile_failure   → 400 (malformed needle)
	 *   unsupported_entity_type → 400
	 *   forbidden               → 403 (service-side write-access check failed)
	 *   internal_error          → 500
	 *
	 * @param ManualEntityException $exception Source exception.
	 * @param int $fileId Target file id (used for logging).
	 *
	 * @return JSONResponse Structured error body with no PII echo.
	 */
	private function mapManualEntityException(ManualEntityException $exception, int $fileId): JSONResponse {
		$reason = $exception->getReason();

		if ($reason === ManualEntityException::REASON_FORBIDDEN) {
			return self::manualEntityForbidden();
		}

		$status = (self::STATUS[$reason] ?? Http::STATUS_INTERNAL_SERVER_ERROR);
		$this->logger->info(
			message: '[FileTextController] addManualEntity translated exception',
			context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $fileId, 'reason' => $reason, 'status' => $status]
		);

		return new JSONResponse(data: ['error' => $reason], statusCode: $status);
	}//end mapManualEntityException()

	/**
	 * The 403 of a manual entity the caller may not write to the file.
	 *
	 * @return JSONResponse The 403.
	 */
	private static function manualEntityForbidden(): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'forbidden',
				'reason' => 'write access to file required',
			],
			statusCode: Http::STATUS_FORBIDDEN
		);
	}//end manualEntityForbidden()

	/**
	 * Format the success response body per the proposal.
	 *
	 * 201 when one or more matches were found; 200 with a `message`
	 * field when zero matches were found (catalogue entry was still
	 * created or reused).
	 *
	 * @param ManualEntityResult $result Service-layer result.
	 *
	 * @return JSONResponse
	 */
	private function formatManualEntityResponse(ManualEntityResult $result): JSONResponse {
		$body = [
			'entity' => self::manualEntityPayload(result: $result),
			'relations' => self::manualRelationsPayload(result: $result),
			'matchCount' => $result->matchCount,
			'matchesSkipped' => $result->matchesSkipped,
		];

		if ($result->matchCount === 0) {
			$body['message'] = 'Text not found in file. Catalogue entry created (or reused) and is available for use on other files.';
			return new JSONResponse(data: $body, statusCode: Http::STATUS_OK);
		}

		return new JSONResponse(data: $body, statusCode: Http::STATUS_CREATED);
	}//end formatManualEntityResponse()

	/**
	 * The `entity` of a manual-entity answer: the catalogue entry and whether it was reused.
	 *
	 * @param ManualEntityResult $result Service-layer result.
	 *
	 * @return array{id: int, uuid: mixed, value: mixed, type: mixed, reused: bool}
	 */
	private static function manualEntityPayload(ManualEntityResult $result): array {
		return [
			'id' => (int)$result->entity->getId(),
			'uuid' => $result->entity->getUuid(),
			'value' => $result->entity->getValue(),
			'type' => $result->entity->getType(),
			'reused' => ($result->entityWasNew === false),
		];
	}//end manualEntityPayload()

	/**
	 * The `relations` of a manual-entity answer: one row per match in the file's chunks.
	 *
	 * @param ManualEntityResult $result Service-layer result.
	 *
	 * @return list<array{id: int, chunkId: mixed, positionStart: mixed, positionEnd: mixed, context: mixed}>
	 */
	private static function manualRelationsPayload(ManualEntityResult $result): array {
		$relations = [];
		foreach ($result->relations as $relation) {
			$relations[] = [
				'id' => (int)$relation->getId(),
				'chunkId' => $relation->getChunkId(),
				'positionStart' => $relation->getPositionStart(),
				'positionEnd' => $relation->getPositionEnd(),
				'context' => $relation->getContext(),
			];
		}

		return $relations;
	}//end manualRelationsPayload()
}//end class
