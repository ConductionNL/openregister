<?php

/**
 * Unit tests for AnalyzeServiceClient: the analyze POST is recorded as a disclosure
 * before it leaves, sent with the call's headers, and its answer decoded or refused.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/text-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\AnalyzeRequestRejectedException;
use OCA\OpenRegister\Files\Db\TextDisclosure;
use OCA\OpenRegister\Exception\TextDisclosureNotRecordedException;
use OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeCall;
use OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeServiceClient;
use OCA\OpenRegister\Service\Anonymisation\TextDisclosureRecorder;
use OCA\OpenRegister\Service\Anonymisation\TextDisclosureSource;
use OCA\OpenRegister\Service\TextExtraction\EntityRecognitionBackends;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeServiceClient::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeCall::class)]
final class AnalyzeServiceClientTest extends TestCase {

	/**
	 * What the HTTP client was asked: `[verb, url, options]`.
	 *
	 * @var list<array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	private array $requests = [];

	/**
	 * The disclosures recorded: `[service, url, bytes]`.
	 *
	 * @var list<array{0: string, 1: string, 2: int}>
	 */
	private array $disclosures = [];

	private function response(int $status, mixed $body): IResponse {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$response->method('getBody')->willReturn($body);

		return $response;
	}//end response()

	/**
	 * A client whose HTTP calls answer `$answer` (or throw it), with a disclosure recorder unless `$recorder` is false.
	 *
	 * @param IResponse|\Exception|null $answer   The answer, the failure to throw, or null for no HTTP client.
	 * @param bool                      $recorder Whether a disclosure recorder is wired.
	 *
	 * @return AnalyzeServiceClient The client under test.
	 */
	private function client(IResponse|\Exception|null $answer, bool $recorder = true): AnalyzeServiceClient {
		$this->requests = [];
		$this->disclosures = [];
		$http = $this->createMock(IClient::class);
		foreach (['post', 'get'] as $verb) {
			$http->method($verb)->willReturnCallback(function (string $url, array $options) use ($verb, $answer): IResponse {
				$this->requests[] = [$verb, $url, $options];
				if ($answer instanceof \Exception) {
					throw $answer;
				}

				return $answer;
			});
		}

		$service = null;
		if ($answer !== null) {
			$service = $this->createMock(IClientService::class);
			$service->method('newClient')->willReturn($http);
		}

		$record = null;
		if ($recorder === true) {
			$record = $this->createMock(TextDisclosureRecorder::class);
			$record->method('record')->willReturnCallback(function (TextDisclosureSource $source, string $service, string $url, int $bytes) {
				$this->disclosures[] = [$service, $url, $bytes];
				return (new ReflectionClass(TextDisclosure::class))->newInstanceWithoutConstructor();
			});
		}

		$backends = (new ReflectionClass(EntityRecognitionBackends::class))->newInstanceWithoutConstructor();
		$reflection = new ReflectionClass(EntityRecognitionBackends::class);
		$reflection->getProperty('clientService')->setValue($backends, $service);
		$reflection->getProperty('disclosureRecorder')->setValue($backends, $record);

		return new AnalyzeServiceClient($backends, $this->createMock(LoggerInterface::class));
	}//end client()

	private static function call(): AnalyzeCall {
		return new AnalyzeCall(
			url: 'https://anonymiser.test/api/v1/analyze',
			requestBody: ['text' => 'Jan woont in Utrecht'],
			serviceName: 'OpenAnonymiser',
			extraHeaders: ['X-Api-Key: secret', 'not a header']
		);
	}//end call()

	public function testAnAcceptedAnswerIsDecodedAfterTheDisclosureIsRecorded(): void {
		$client = $this->client($this->response(200, '{"entities":[{"type":"PERSON"}]}'));

		$result = $client->post(self::call());

		$this->assertSame(['entities' => [['type' => 'PERSON']]], $result);
		$body = (string)json_encode(['text' => 'Jan woont in Utrecht']);
		$this->assertSame([['OpenAnonymiser', 'https://anonymiser.test/api/v1/analyze', strlen($body)]], $this->disclosures);
		[$verb, $url, $options] = $this->requests[0];
		$this->assertSame(['post', 'https://anonymiser.test/api/v1/analyze'], [$verb, $url]);
		$this->assertSame($body, $options['body']);
		$this->assertSame(
			['Content-Type' => 'application/json', 'Accept' => 'application/json', 'X-Api-Key' => 'secret'],
			$options['headers'],
			'a header line without a colon is left out'
		);
		$this->assertSame([30, false], [$options['timeout'], $options['http_errors']]);
	}//end testAnAcceptedAnswerIsDecodedAfterTheDisclosureIsRecorded()

	public function testWithoutARecorderNothingIsSent(): void {
		$client = $this->client($this->response(200, '{}'), recorder: false);

		try {
			$client->post(self::call());
			$this->fail('an unrecorded disclosure must be refused');
		} catch (TextDisclosureNotRecordedException) {
			$this->assertSame([], $this->requests);
		}
	}//end testWithoutARecorderNothingIsSent()

	public function testARequestErrorIsRefusedWithTheServicesDetail(): void {
		$client = $this->client($this->response(422, 'text too long'));

		$this->expectException(AnalyzeRequestRejectedException::class);
		$this->expectExceptionMessage('text too long');
		$client->post(self::call());
	}//end testARequestErrorIsRefusedWithTheServicesDetail()

	public function testAServerErrorABadBodyAndNoClientAreNull(): void {
		$this->assertNull($this->client($this->response(503, 'down'))->post(self::call()));
		$this->assertNull($this->client($this->response(200, 'not json'))->post(self::call()));
		$this->assertNull($this->client($this->response(200, '"a string"'))->post(self::call()), 'a JSON scalar is not an answer');
		$this->assertNull($this->client(new RuntimeException('connection refused'))->post(self::call()));
		$this->assertNull($this->client(null)->post(self::call()));
	}//end testAServerErrorABadBodyAndNoClientAreNull()

	public function testGetJsonReturnsOnlyASuccessfulArray(): void {
		$client = $this->client($this->response(204, '{"ok":true}'));
		$this->assertSame(['ok' => true], $client->getJson('https://anonymiser.test/health', ['Authorization: Bearer t']));
		[$verb, , $options] = $this->requests[0];
		$this->assertSame('get', $verb);
		$this->assertSame('Bearer t', $options['headers']['Authorization']);
		$this->assertSame(10, $options['timeout']);

		$this->assertNull($this->client($this->response(404, '{"ok":true}'))->getJson('https://anonymiser.test/health', []));
		$this->assertNull($this->client($this->response(200, 'nope'))->getJson('https://anonymiser.test/health', []));
		$this->assertNull($this->client(new RuntimeException('down'))->getJson('https://anonymiser.test/health', []));
		$this->assertNull($this->client(null)->getJson('https://anonymiser.test/health', []));
	}//end testGetJsonReturnsOnlyASuccessfulArray()
}//end class
