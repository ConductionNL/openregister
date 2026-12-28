<?php

/**
 * Unit tests for StoreRegistryTransport: where a store's registry lives and the
 * transport rules a request travels under.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Service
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

namespace OCA\OpenRegister\Tests\Unit\AppHost\Service;

use OCA\OpenRegister\AppHost\Service\GenericStoreService;
use OCA\OpenRegister\AppHost\Service\RegistryCall;
use OCA\OpenRegister\AppHost\Service\StoreDescriptor;
use OCA\OpenRegister\AppHost\Service\StoreListing;
use OCA\OpenRegister\AppHost\Service\StoreRegistryAccess;
use OCA\OpenRegister\AppHost\Service\StoreRegistryTransport;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests the registry settings, the URL, the SSRF guard and the transport
 * options of one registry request.
 *
 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-every-outbound-registry-url-must-be-ssrf-guarded-and-must-not-follow-redirects
 */
class StoreRegistryTransportTest extends TestCase {

	/**
	 * The HTTP client the transport gets from its client service.
	 *
	 * @var IClient&\PHPUnit\Framework\MockObject\MockObject
	 */
	private IClient $client;

	/**
	 * Build a transport over the given registry settings.
	 *
	 * @param string $url      The stored registry_url.
	 * @param string $register The stored registry_register.
	 * @param string $token    The stored registry_token.
	 *
	 * @return StoreRegistryTransport
	 */
	private function transport(string $url, string $register = '', string $token = ''): StoreRegistryTransport {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($url, $register, $token): string {
				return match ($key) {
					'registry_url' => $url,
					'registry_register' => $register,
					'registry_token' => $token,
					default => $default,
				};
			}
		);

		$this->client  = $this->createMock(IClient::class);
		$clientService = $this->createMock(IClientService::class);
		$clientService->method('newClient')->willReturn($this->client);

		return new StoreRegistryTransport(
			registry: new StoreRegistryAccess($clientService, $appConfig),
			logger: $this->createMock(LoggerInterface::class)
		);

	}//end transport()

	/**
	 * A descriptor for the openbuild store with a default register.
	 *
	 * @return StoreDescriptor
	 */
	private function descriptor(): StoreDescriptor {
		return new StoreDescriptor(
			listing: new StoreListing(appId: 'openbuild', schema: 'application-template', defaultRegister: 'openbuild-default')
		);

	}//end descriptor()

	/**
	 * A response with the given status and body.
	 *
	 * @param int    $status The HTTP status.
	 * @param string $body   The body.
	 *
	 * @return IResponse
	 */
	private function response(int $status, string $body): IResponse {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$response->method('getBody')->willReturn($body);

		return $response;

	}//end response()

	/**
	 * `local`, with surrounding spaces, names this instance; a URL does not.
	 *
	 * @return void
	 */
	public function testOnlyTheWordLocalNamesThisInstance(): void {
		$this->assertTrue($this->transport(url: ' local ')->isLocal(descriptor: $this->descriptor()));
		$this->assertFalse($this->transport(url: 'https://93.184.216.34')->isLocal(descriptor: $this->descriptor()));
		$this->assertSame('local', GenericStoreService::LOCAL_REGISTRY);

	}//end testOnlyTheWordLocalNamesThisInstance()

	/**
	 * A blank stored register falls back to the descriptor's default; a set one wins.
	 *
	 * @return void
	 */
	public function testTheRegisterFallsBackToTheDescriptorDefault(): void {
		$this->assertSame('openbuild-default', $this->transport(url: 'local', register: '  ')->registerSlug(descriptor: $this->descriptor()));

		$store = $this->transport(url: 'local', register: ' shared ')->localStore(descriptor: $this->descriptor());
		$this->assertSame('shared', $store->register);
		$this->assertSame('application-template', $store->schema);

	}//end testTheRegisterFallsBackToTheDescriptorDefault()

	/**
	 * A private address is refused before any client is made.
	 *
	 * @return void
	 */
	public function testAPrivateRegistryIsNeverCalled(): void {
		$transport = $this->transport(url: 'http://127.0.0.1');
		$this->client->expects($this->never())->method('get');
		$this->client->expects($this->never())->method('post');

		$this->assertNull($transport->send(descriptor: $this->descriptor(), call: new RegistryCall(method: 'GET', options: [])));

	}//end testAPrivateRegistryIsNeverCalled()

	/**
	 * The request goes to the objects URL with the token as Bearer, fixed
	 * timeouts and no redirects, whatever the caller asked.
	 *
	 * @return void
	 */
	public function testTheCallerCannotLoosenTheTransportRules(): void {
		$transport = $this->transport(url: 'https://93.184.216.34/', register: 'reg one', token: 'secret');
		$answer    = $this->response(status: 200, body: '[]');

		$this->client->expects($this->once())->method('post')->with(
			'https://93.184.216.34/index.php/apps/openregister/api/objects/reg%20one/application-template',
			[
				'headers' => ['Accept' => 'application/json', 'Authorization' => 'Bearer secret'],
				'allow_redirects' => false,
				'timeout' => 10,
				'connect_timeout' => 10,
			]
		)->willReturn($answer);

		$result = $transport->send(
			descriptor: $this->descriptor(),
			call: new RegistryCall(
				method: 'POST',
				options: [
					'headers' => ['Accept' => 'application/json', 'Authorization' => 'Basic guess'],
					'allow_redirects' => true,
					'timeout' => 600,
				]
			)
		);

		$this->assertSame($answer, $result);

	}//end testTheCallerCannotLoosenTheTransportRules()

	/**
	 * A client that throws is answered with null, not an exception.
	 *
	 * @return void
	 */
	public function testAFailedRequestIsNull(): void {
		$transport = $this->transport(url: 'https://93.184.216.34');
		$this->client->method('get')->willThrowException(new RuntimeException('connection refused'));

		$this->assertNull($transport->send(descriptor: $this->descriptor(), call: new RegistryCall(method: 'GET', options: [])));

	}//end testAFailedRequestIsNull()

	/**
	 * A fetch maps the answer: a results list, a bare list, a non-2xx and a broken body.
	 *
	 * @return void
	 */
	public function testAFetchMapsTheAnswerToAnOutcome(): void {
		$cases = [
			[200, '{"results":[{"slug":"a"}]}', GenericStoreService::OUTCOME_OK, [['slug' => 'a']]],
			[200, '[{"slug":"b"}]', GenericStoreService::OUTCOME_OK, [['slug' => 'b']]],
			[200, '{"total":0}', GenericStoreService::OUTCOME_OK, []],
			[503, '{"results":[]}', GenericStoreService::OUTCOME_UNREACHABLE, []],
			[200, 'not json', GenericStoreService::OUTCOME_INVALID, []],
		];

		foreach ($cases as [$status, $body, $outcome, $results]) {
			$transport = $this->transport(url: 'https://93.184.216.34');
			$this->client->method('get')->willReturn($this->response(status: $status, body: $body));

			$this->assertSame(
				['outcome' => $outcome, 'results' => $results],
				$transport->fetchRemote(descriptor: $this->descriptor(), params: ['_limit' => 5]),
				'HTTP ' . $status . ' ' . $body
			);
		}

	}//end testAFetchMapsTheAnswerToAnOutcome()
}//end class
