<?php

/**
 * ObjectReadResult shapes a read's response into `{status, data, headers}`:
 * it keeps only the headers that describe the read, names a refusal's problem
 * `instance` as the read's own path, and answers the two refusals of a batch.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ObjectReadResult;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectReadResult::class)]
class ObjectReadResultTest extends TestCase {

	private function reader(?LoggerInterface $logger=null): ObjectReadResult {
		return new ObjectReadResult($logger ?? $this->createMock(LoggerInterface::class));
	}//end reader()

	public function testAJsonResponseKeepsItsStatusDataAndReadHeadersOnly(): void {
		$response = new JSONResponse(['total' => 3], Http::STATUS_OK);
		$response->addHeader('ETag', '"abc"');
		$response->addHeader('X-Total-Count', '3');
		$response->addHeader('X-OR-Cache', 'hit');
		$response->addHeader('X-OpenRegister-Schema', 'person');
		$response->addHeader('Cache-Control', 'no-store');
		$response->addHeader('X-Frame-Options', 'SAMEORIGIN');

		$result = $this->reader()->fromResponse(response: $response, uri: '/api/objects/a/b');

		self::assertSame(Http::STATUS_OK, $result['status']);
		self::assertSame(['total' => 3], $result['data']);
		self::assertSame('"abc"', $result['headers']['ETag']);
		self::assertSame('3', $result['headers']['X-Total-Count']);
		self::assertSame('hit', $result['headers']['X-OR-Cache']);
		self::assertSame('person', $result['headers']['X-OpenRegister-Schema']);
		self::assertArrayNotHasKey('Cache-Control', $result['headers'], 'the batch response owns the cache headers');
		self::assertArrayNotHasKey('X-Frame-Options', $result['headers'], 'the batch response owns the security headers');
	}//end testAJsonResponseKeepsItsStatusDataAndReadHeadersOnly()

	public function testAResponseThatIsNotJsonHasNoData(): void {
		$result = $this->reader()->fromResponse(response: new DataResponse(['x' => 1], Http::STATUS_ACCEPTED), uri: '/api/objects/a/b');

		self::assertSame(Http::STATUS_ACCEPTED, $result['status']);
		self::assertNull($result['data']);
	}//end testAResponseThatIsNotJsonHasNoData()

	public function testAProblemDocumentNamesTheReadsOwnPathWithoutItsQuery(): void {
		$problem  = new JSONResponse(['type' => 'about:blank', 'instance' => '/api/batch', 'title' => 'Not found'], Http::STATUS_NOT_FOUND);
		$result   = $this->reader()->fromResponse(response: $problem, uri: '/api/objects/a/b?_limit=5');

		self::assertSame('/api/objects/a/b', $result['data']['instance']);
		self::assertSame('Not found', $result['data']['title']);
	}//end testAProblemDocumentNamesTheReadsOwnPathWithoutItsQuery()

	public function testOnlyARefusalWithAProblemShapeHasItsInstanceRewritten(): void {
		$result = $this->reader();

		$success = $result->withReadInstance(result: ['status' => 200, 'data' => ['type' => 't', 'instance' => '/batch'], 'headers' => []], uri: '/read');
		self::assertSame('/batch', $success['data']['instance'], 'a success keeps its data');

		$plain = $result->withReadInstance(result: ['status' => 404, 'data' => ['error' => 'gone'], 'headers' => []], uri: '/read');
		self::assertSame(['error' => 'gone'], $plain['data'], 'a refusal without type and instance is left alone');

		$notAnArray = $result->withReadInstance(result: ['status' => 500, 'data' => null, 'headers' => []], uri: '/read');
		self::assertNull($notAnArray['data']);
	}//end testOnlyARefusalWithAProblemShapeHasItsInstanceRewritten()

	public function testReadHeadersAreMatchedCaseInsensitively(): void {
		$result = $this->reader();

		self::assertTrue($result->isReadHeader(name: 'LINK'));
		self::assertTrue($result->isReadHeader(name: 'Last-Modified'));
		self::assertTrue($result->isReadHeader(name: 'x-or-anything'));
		self::assertTrue($result->isReadHeader(name: 'X-OpenRegister-Anything'));
		self::assertFalse($result->isReadHeader(name: 'Content-Type'));
		self::assertFalse($result->isReadHeader(name: 'Set-Cookie'));
	}//end testReadHeadersAreMatchedCaseInsensitively()

	public function testANotBatchableReadIsAnUnprocessableRefusalMarkedAsSuch(): void {
		$response = $this->reader()->notBatchable(reason: 'a cursor');

		self::assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		self::assertSame(['error' => 'A read with a cursor is sent as its own GET', 'batchable' => false], $response->getData());
	}//end testANotBatchableReadIsAnUnprocessableRefusalMarkedAsSuch()

	public function testAServerErrorIsLoggedButItsMessageIsNotSentBack(): void {
		$exception = new RuntimeException('secret table name');
		$logger    = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error')->with(
			self::stringContains('secret table name'),
			self::equalTo(['exception' => $exception])
		);

		$response = $this->reader($logger)->serverError(exception: $exception);

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(['error' => 'The read could not be answered'], $response->getData());
		self::assertStringNotContainsString('secret', (string)json_encode($response->getData()));
	}//end testAServerErrorIsLoggedButItsMessageIsNotSentBack()
}//end class
