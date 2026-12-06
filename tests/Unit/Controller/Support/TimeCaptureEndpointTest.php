<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use Exception;
use OCA\OpenRegister\Controller\Support\TimeCaptureEndpoint;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\TimeTrackerLink;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\CapturedTime;
use OCA\OpenRegister\Service\Integration\IdempotencyConflictException;
use OCA\OpenRegister\Service\Integration\IntegrationCreateIdempotency;
use OCA\OpenRegister\Service\LinkTarget;
use OCA\OpenRegister\Service\TimeEntryCaptureService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * The time capture answer: 503 without the capture service, the idempotency key from header or param,
 * the object reference from the table, 201 with the replay header, 409 on a running duplicate.
 */
class TimeCaptureEndpointTest extends TestCase {
	/**
	 * The fields of one valid capture.
	 */
	private const FIELDS = ['start' => '2026-12-05T10:00:00+01:00', 'durationMinutes' => '45', 'note' => ' call ', 'project' => ''];

	/**
	 * An object with a uuid and the given name.
	 *
	 * @param string|null $name The name.
	 *
	 * @return ObjectEntity
	 */
	private function object(?string $name): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('9b1c-uuid');
		$object->setName($name);

		return $object;
	}//end object()

	/**
	 * A request with the given header and param keys.
	 *
	 * @param string $header The Idempotency-Key header.
	 * @param string $param  The idempotencyKey param.
	 *
	 * @return IRequest
	 */
	private function request(string $header, string $param): IRequest {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn(self::FIELDS);
		$request->method('getHeader')->willReturnMap([['Idempotency-Key', $header]]);
		$request->method('getParam')->willReturnMap([['idempotencyKey', '', $param]]);

		return $request;
	}//end request()

	/**
	 * A header the response was given, read without the server container getHeaders() asks for.
	 *
	 * @param JSONResponse $response The response.
	 * @param string       $name     The header name.
	 *
	 * @return string|null
	 */
	private function headerOf(JSONResponse $response, string $name): ?string {
		$headers = (new ReflectionProperty(class: Response::class, property: 'headers'))->getValue(object: $response);

		return ($headers[$name] ?? null);
	}//end headerOf()

	/**
	 * Without the capture service the answer is a 503.
	 *
	 * @return void
	 */
	public function testWithoutTheCaptureServiceItIsUnavailable(): void {
		$endpoint = new TimeCaptureEndpoint(
			request: $this->request(header: '', param: ''),
			capture: null,
			idempotency: $this->createMock(originalClassName: IntegrationCreateIdempotency::class)
		);

		$this->expectException(exception: Exception::class);
		$this->expectExceptionCode(code: 503);
		$endpoint->answer(object: $this->object(name: 'Lead'), target: new LinkTarget(objectUuid: '9b1c-uuid', registerId: 1), table: 'crm/lead');
	}//end testWithoutTheCaptureServiceItIsUnavailable()

	/**
	 * The header key wins (trimmed), the reference splits the table, the payload is the captured time, and a replay says so.
	 *
	 * @return void
	 */
	public function testTheHeaderKeyAndTheTableReachTheIdempotencyRun(): void {
		$seen = [];
		$idempotency = $this->createMock(originalClassName: IntegrationCreateIdempotency::class);
		$idempotency->expects($this->once())->method('run')->willReturnCallback(
			function (string $key, string $integrationId, ObjectRef $object, array $payload, callable $create) use (&$seen): array {
				$seen = compact('key', 'integrationId', 'object', 'payload');
				return ['answer' => ['id' => 7], 'replayed' => true];
			}
		);
		$endpoint = new TimeCaptureEndpoint(
			request: $this->request(header: ' hdr-key ', param: 'param-key'),
			capture: $this->createMock(originalClassName: TimeEntryCaptureService::class),
			idempotency: $idempotency
		);

		$target   = new LinkTarget(objectUuid: '9b1c-uuid', registerId: 1);
		$response = $endpoint->answer(object: $this->object(name: 'Lead'), target: $target, table: 'crm/lead');

		$this->assertSame(expected: 'hdr-key', actual: $seen['key']);
		$this->assertSame(expected: 'time-tracker', actual: $seen['integrationId']);
		$this->assertSame(expected: ['crm', 'lead', '9b1c-uuid'], actual: [$seen['object']->register, $seen['object']->schema, $seen['object']->id]);
		$this->assertSame(
			expected: ['start' => '2026-12-05T09:00:00+00:00', 'durationMinutes' => 45, 'note' => 'call', 'project' => CapturedTime::DEFAULT_PROJECT],
			actual: $seen['payload']
		);
		$this->assertSame(expected: 201, actual: $response->getStatus());
		$this->assertSame(expected: ['id' => 7], actual: $response->getData());
		$this->assertSame(expected: 'true', actual: $this->headerOf(response: $response, name: 'Idempotent-Replayed'));
	}//end testTheHeaderKeyAndTheTableReachTheIdempotencyRun()

	/**
	 * Without the header the param key is used, a table without a slash has an empty schema,
	 * and the capture runs with the object's uuid as task name when it has no name.
	 *
	 * @return void
	 */
	public function testTheParamKeyATableWithoutSlashAndTheUuidAsTaskName(): void {
		$seen = [];
		$idempotency = $this->createMock(originalClassName: IntegrationCreateIdempotency::class);
		$idempotency->method('run')->willReturnCallback(
			function (string $key, string $integrationId, ObjectRef $object, array $payload, callable $create) use (&$seen): array {
				$seen = ['key' => $key, 'object' => $object];
				return ['answer' => $create(), 'replayed' => false];
			}
		);
		$link = new TimeTrackerLink();
		$link->setId(9);
		$capture = $this->createMock(originalClassName: TimeEntryCaptureService::class);
		$capture->expects($this->once())->method('capture')->with(
			$this->isInstanceOf(className: LinkTarget::class),
			$this->callback(callback: fn (CapturedTime $time): bool => ($time->taskName === '9b1c-uuid' && $time->durationMinutes === 45))
		)->willReturn($link);
		$endpoint = new TimeCaptureEndpoint(request: $this->request(header: '  ', param: ' param-key '), capture: $capture, idempotency: $idempotency);

		$response = $endpoint->answer(object: $this->object(name: null), target: new LinkTarget(objectUuid: '9b1c-uuid', registerId: 1), table: 'crm');

		$this->assertSame(expected: 'param-key', actual: $seen['key']);
		$this->assertSame(expected: ['crm', ''], actual: [$seen['object']->register, $seen['object']->schema]);
		$this->assertSame(expected: $link->jsonSerialize(), actual: $response->getData());
		$this->assertSame(expected: 9, actual: $response->getData()['id']);
		$this->assertSame(expected: 'false', actual: $this->headerOf(response: $response, name: 'Idempotent-Replayed'));
	}//end testTheParamKeyATableWithoutSlashAndTheUuidAsTaskName()

	/**
	 * A create with the same key still running is a 409 with its message.
	 *
	 * @return void
	 */
	public function testARunningDuplicateIsAConflict(): void {
		$idempotency = $this->createMock(originalClassName: IntegrationCreateIdempotency::class);
		$idempotency->method('run')->willThrowException(new IdempotencyConflictException(message: 'A create with this Idempotency-Key is still running.'));
		$endpoint = new TimeCaptureEndpoint(
			request: $this->request(header: 'k', param: ''),
			capture: $this->createMock(originalClassName: TimeEntryCaptureService::class),
			idempotency: $idempotency
		);

		$target   = new LinkTarget(objectUuid: '9b1c-uuid', registerId: 1);
		$response = $endpoint->answer(object: $this->object(name: 'Lead'), target: $target, table: 'crm/lead');

		$this->assertSame(expected: 409, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'A create with this Idempotency-Key is still running.'], actual: $response->getData());
	}//end testARunningDuplicateIsAConflict()
}//end class
