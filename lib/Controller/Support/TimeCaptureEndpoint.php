<?php

/**
 * The answer of POST /api/objects/{register}/{schema}/{id}/time-tracker/time on a resolved object.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/time-entry-capture-on-an-object/specs/integration-time-tracker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\CapturedTime;
use OCA\OpenRegister\Service\Integration\IdempotencyConflictException;
use OCA\OpenRegister\Service\Integration\IntegrationCreateIdempotency;
use OCA\OpenRegister\Service\LinkTarget;
use OCA\OpenRegister\Service\TimeEntryCaptureService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Reads the captured time from the request and books it once per idempotency key.
 *
 * Its caller has resolved the object, so a caller who cannot read it never
 * reaches here, and a replayed answer is never handed to such a caller.
 *
 * @spec openspec/changes/time-entry-capture-on-an-object/specs/integration-time-tracker/spec.md
 */
final class TimeCaptureEndpoint {

	/**
	 * The integration id the idempotency scope is named by.
	 */
	private const INTEGRATION_ID = 'time-tracker';

	/**
	 * Constructor.
	 *
	 * @param IRequest                     $request     The request: its body and its Idempotency-Key header.
	 * @param TimeEntryCaptureService|null $capture     Books the time; null answers 503.
	 * @param IntegrationCreateIdempotency $idempotency Runs the capture once per key.
	 *
	 * @spec openspec/changes/time-entry-capture-on-an-object/specs/integration-time-tracker/spec.md
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly ?TimeEntryCaptureService $capture,
		private readonly IntegrationCreateIdempotency $idempotency,
	) {
	}//end __construct()

	/**
	 * Book the request's time onto one resolved object, once per idempotency key.
	 *
	 * A repeated key with the same body answers the first link again with
	 * `Idempotent-Replayed: true` and writes nothing; the same key with another
	 * body, or while the first capture still runs, answers 409.
	 *
	 * @param ObjectEntity $object The object.
	 * @param LinkTarget   $target The object as its links are stamped.
	 * @param string       $table  The register and schema as the request named them, `register/schema`.
	 *
	 * @return JSONResponse 201 with the time entry's link, or 409.
	 *
	 * @throws Exception With the status of a refused capture: 400, 401, 409 or 503.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CapturedTime::fromFields is the value object's named constructor.
	 *
	 * @spec openspec/changes/time-entry-capture-on-an-object/specs/integration-time-tracker/spec.md
	 */
	public function answer(ObjectEntity $object, LinkTarget $target, string $table): JSONResponse {
		$capture = $this->capture ?? throw new Exception('Time capture is not available', 503);
		[$register, $schema] = array_pad(explode('/', $table, 2), 2, '');
		$time = CapturedTime::fromFields(fields: $this->request->getParams(), taskName: (string)($object->getName() ?? $object->getUuid()));

		try {
			$result = $this->idempotency->run(
				key: $this->idempotencyKey(),
				integrationId: self::INTEGRATION_ID,
				object: new ObjectRef(register: $register, schema: $schema, id: (string)$object->getUuid()),
				payload: self::payloadOf(time: $time),
				create: fn (): array => $capture->capture(target: $target, time: $time)->jsonSerialize()
			);
		} catch (IdempotencyConflictException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 409);
		}

		$response = new JSONResponse($result['answer'], 201);
		$response->addHeader('Idempotent-Replayed', json_encode($result['replayed']));

		return $response;
	}//end answer()

	/**
	 * What a repeated key must match: the capture as it was read, not the raw body.
	 *
	 * @param CapturedTime $time The capture.
	 *
	 * @return array<string, int|string> The payload the key is bound to.
	 */
	private static function payloadOf(CapturedTime $time): array {
		return [
			'start' => $time->start->format(DATE_ATOM),
			'durationMinutes' => $time->durationMinutes,
			'note' => $time->note,
			'project' => $time->projectName,
		];
	}//end payloadOf()

	/**
	 * The idempotency key: the `Idempotency-Key` header, else the body's `idempotencyKey`.
	 *
	 * @return string The key; empty when none was sent.
	 */
	private function idempotencyKey(): string {
		$header = trim((string)$this->request->getHeader('Idempotency-Key'));
		if ($header !== '') {
			return $header;
		}

		return trim((string)$this->request->getParam('idempotencyKey', ''));
	}//end idempotencyKey()
}//end class
