<?php

/**
 * Unit tests for NocoDbApiClient: one GET on the NocoDB API, decoded or refused.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Service\Import\NocoDbApiClient;
use OCA\OpenRegister\Service\Import\NocoDbSession;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(NocoDbApiClient::class)]
#[UsesClass(NocoDbSession::class)]
final class NocoDbApiClientTest extends TestCase {

	/**
	 * The URL and options of the last GET.
	 *
	 * @var array{0: string, 1: array<string, mixed>}|null
	 */
	private ?array $sent = null;

	/**
	 * A client whose one answer has this status and raw body.
	 *
	 * @param int    $status The HTTP status.
	 * @param string $body   The raw body.
	 *
	 * @return NocoDbApiClient
	 */
	private function api(int $status, string $body): NocoDbApiClient {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		// Like Nextcloud's response over a Guzzle stream: the body reads once, then is empty.
		$response->method('getBody')->willReturnOnConsecutiveCalls($body, '');
		$client = $this->createMock(IClient::class);
		$client->method('get')->willReturnCallback(
			function (string $url, array $options) use ($response): IResponse {
				$this->sent = [$url, $options];
				return $response;
			}
		);
		return $this->apiOver(client: $client);
	}

	private function apiOver(IClient $client): NocoDbApiClient {
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);
		return new NocoDbApiClient(clients: $clients, session: new NocoDbSession(address: 'https://noco.example.org', baseId: 'pb1', token: 'secret'));
	}

	public function testAJsonAnswerIsDecodedAndTheTokenIsSent(): void {
		$answer = $this->api(status: 200, body: '{"title":"Projecten"}')->get(path: '/api/v2/meta/bases/pb1');

		$this->assertSame(['title' => 'Projecten'], $answer);
		$this->assertSame('https://noco.example.org/api/v2/meta/bases/pb1', $this->sent[0]);
		$this->assertSame('secret', $this->sent[1]['headers']['xc-token']);
		$this->assertSame('application/json', $this->sent[1]['headers']['Accept']);
		$this->assertFalse($this->sent[1]['http_errors']);
	}

	public function testAForbiddenAnswerNamesTheRefusedToken(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('NocoDB refused the token for base "pb1".');
		$this->api(status: 403, body: '{"msg":"no"}')->get(path: '/api/v2/tables/t1/records');
	}

	public function testANotFoundOnAnyPathNamesTheBaseUnknown(): void {
		$this->expectExceptionMessage('NocoDB has no base "pb1" this token can read.');
		$this->api(status: 404, body: '{"msg":"gone"}')->get(path: '/api/v2/tables/t1/records');
	}

	public function testABadRequestOnTheBaseMetaPathNamesTheBaseUnknown(): void {
		$this->expectExceptionMessage('NocoDB has no base "pb1" this token can read.');
		$this->api(status: 400, body: '{"msg":"bad"}')->get(path: '/api/v2/meta/bases/pb1/tables');
	}

	public function testAnEmptySuccessOnTheBaseMetaPathNamesTheBaseUnknown(): void {
		$this->expectExceptionMessage('NocoDB has no base "pb1" this token can read.');
		$this->api(status: 200, body: '')->get(path: '/api/v2/meta/bases/pb1');
	}

	public function testABadRequestElsewhereNamesItsStatus(): void {
		$this->expectExceptionMessage('NocoDB answered 400 while the base "pb1" was read.');
		$this->api(status: 400, body: '{"msg":"bad"}')->get(path: '/api/v2/tables/t1/records');
	}

	public function testASuccessWithoutJsonOutsideTheBaseMetaPathNamesItsStatus(): void {
		$this->expectExceptionMessage('NocoDB answered 200 while the base "pb1" was read.');
		$this->api(status: 200, body: 'not json')->get(path: '/api/v2/tables/t1/records');
	}

	public function testAnUnreachableServerIsNamed(): void {
		$client = $this->createMock(IClient::class);
		$client->method('get')->willThrowException(new RuntimeException('connection refused'));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('NocoDB at https://noco.example.org could not be reached.');
		$this->apiOver(client: $client)->get(path: '/api/v2/meta/bases/pb1');
	}
}
