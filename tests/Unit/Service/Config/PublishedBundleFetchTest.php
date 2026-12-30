<?php

/**
 * PublishedBundleFetch: reading and decoding one published bundle file.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Config
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the published bundle fetch.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerInterface;
use OCA\OpenRegister\Service\Config\BundleFetchRequest;
use OCA\OpenRegister\Service\Config\BundleSigner;
use OCA\OpenRegister\Service\Config\FederatedConfigRuntime;
use OCA\OpenRegister\Service\Config\FederatedConfigTransport;
use OCA\OpenRegister\Service\Config\GitHubDiscovery;
use OCA\OpenRegister\Service\Config\PublishedBundleFetch;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;

class PublishedBundleFetchTest extends TestCase {

	private CredentialBrokerInterface&MockObject $broker;

	private IClient&MockObject $client;

	private PublishedBundleFetch $fetch;

	protected function setUp(): void {
		$this->broker = $this->createMock(originalClassName: CredentialBrokerInterface::class);
		$this->client = $this->createMock(originalClassName: IClient::class);
		$clients      = $this->createMock(originalClassName: IClientService::class);
		$clients->method('newClient')->willReturn($this->client);
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');
		$this->fetch = new PublishedBundleFetch(
			discovery: new GitHubDiscovery(
				transport: new FederatedConfigTransport(
					broker: $this->broker,
					signer: (new ReflectionClass(BundleSigner::class))->newInstanceWithoutConstructor(),
					clientService: $clients
				),
				runtime: new FederatedConfigRuntime(appConfig: $appConfig, logger: $this->createMock(originalClassName: LoggerInterface::class))
			)
		);
	}

	private function answer(string $body): void {
		$response = $this->createMock(originalClassName: IResponse::class);
		$response->method('getBody')->willReturn($body);
		$this->client->method('get')->willReturn($response);
	}

	private static function request(string $repo = 'ConductionNL/shared', string $path = 'bundle.json'): BundleFetchRequest {
		return new BundleFetchRequest(repo: $repo, path: $path, credentialId: null);
	}

	public function testFetchDecodesTheBase64JsonContent(): void {
		$this->answer(body: json_encode(['content' => base64_encode(json_encode(['type' => 'register', 'items' => [1, 2]]))]));

		$this->assertSame(expected: ['type' => 'register', 'items' => [1, 2]], actual: $this->fetch->fetch(request: self::request()));
	}

	public function testFetchReadsTheContentsPathOfTheRequest(): void {
		$response = $this->createMock(originalClassName: IResponse::class);
		$response->method('getBody')->willReturn(json_encode(['content' => base64_encode('{"a":1}')]));
		$this->client->expects($this->once())->method('get')
			->with($this->stringEndsWith(suffix: self::request()->contentsPath()), $this->anything())
			->willReturn($response);

		$this->assertSame(expected: ['a' => 1], actual: $this->fetch->fetch(request: self::request()));
	}

	public function testFetchUsesTheBrokerWithACredential(): void {
		$this->client->expects($this->never())->method('get');
		$this->broker->expects($this->once())->method('request')
			->willReturn(['status' => 200, 'headers' => [], 'body' => json_encode(['content' => base64_encode('{"b":2}')])]);

		$request = new BundleFetchRequest(repo: 'ConductionNL/private', path: 'bundle.json', credentialId: 'cred-1');

		$this->assertSame(expected: ['b' => 2], actual: $this->fetch->fetch(request: $request));
	}

	public function testFetchRefusesARequestWithoutRepoOrPath(): void {
		$this->client->expects($this->never())->method('get');

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Fetching a bundle needs a repo and a path.');

		$this->fetch->fetch(request: self::request(path: ''));
	}

	public function testFetchWrapsATransportFailure(): void {
		$this->client->method('get')->willThrowException(new \Exception('connection reset'));

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Could not fetch bundle.json from ConductionNL/shared: connection reset');

		$this->fetch->fetch(request: self::request());
	}

	public function testFetchRefusesAnAnswerWithoutContent(): void {
		$this->answer(body: '{"message":"Not Found"}');

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'No bundle at');

		$this->fetch->fetch(request: self::request());
	}

	public function testFetchRefusesContentThatIsNotBase64(): void {
		$this->answer(body: json_encode(['content' => '%%%not base64%%%']));

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'is not valid base64.');

		$this->fetch->fetch(request: self::request());
	}

	public function testFetchRefusesContentThatIsNotJson(): void {
		$this->answer(body: json_encode(['content' => base64_encode('not json')]));

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'is not valid JSON.');

		$this->fetch->fetch(request: self::request());
	}
}
