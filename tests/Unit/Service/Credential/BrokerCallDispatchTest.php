<?php

/**
 * Unit tests for BrokerCallDispatch.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Service\Credential\BrokerCallDispatch;
use OCA\OpenRegister\Service\Credential\BrokerCallRun;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialOutbound;
use OCA\OpenRegister\Service\Credential\CredentialPrincipals;
use OCA\OpenRegister\Service\Credential\CredentialSecretReader;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An admitted call gets the secret for its kind injected, is sent once and is logged without the secret.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
class BrokerCallDispatchTest extends TestCase {

	/**
	 * The outbound calls the fake HTTP client saw.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $calls = [];

	/**
	 * The info lines the logger received.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $logged = [];

	public function testTheStoredSecretIsInjectedAndTheUseIsLoggedWithoutIt(): void {
		$dispatch = $this->dispatch(secret: 'S3CRET');

		$answer = $dispatch->dispatchCall(run: $this->callRun(kind: 'secret'));

		$this->assertSame(expected: 200, actual: $answer['status']);
		$this->assertCount(expectedCount: 1, haystack: $this->calls);
		$this->assertSame(expected: 'https://api.example.nl/v1/items', actual: $this->calls[0]['url']);
		$this->assertSame(expected: 'Bearer S3CRET', actual: $this->calls[0]['options']['headers']['Authorization']);
		$this->assertSame(expected: 'cred-1', actual: $this->logged[0]['credential']);
		$this->assertSame(expected: 'system', actual: $this->logged[0]['actingUser']);
		$this->assertSame(expected: 200, actual: $this->logged[0]['status']);
		$this->assertStringNotContainsString(needle: 'S3CRET', haystack: (string)json_encode($this->logged));
	}

	public function testACredentialWithoutAStoredSecretIsRefusedBeforeAnyCall(): void {
		$dispatch = $this->dispatch(secret: null);

		try {
			$dispatch->dispatchCall(run: $this->callRun(kind: 'secret'));
			$this->fail(message: 'a credential without a stored secret must be refused');
		} catch (CredentialAccessDeniedException) {
			$this->assertSame(expected: [], actual: $this->calls);
		}
	}

	public function testAnOutsideCredentialOfAnotherKindThanSecretIsRefused(): void {
		$dispatch = $this->dispatch(secret: 'S3CRET');
		$run      = $this->callRun(kind: 'oauth2-token-set');
		$run->data['custody'] = 'outside';

		try {
			$dispatch->dispatchCall(run: $run);
			$this->fail(message: 'an outside vault only holds a secret-kind credential');
		} catch (CredentialAccessDeniedException) {
			$this->assertSame(expected: [], actual: $this->calls);
		}
	}

	public function testAClientCredentialsKindWithoutAnExchangeFailsClosed(): void {
		$dispatch = $this->dispatch(secret: 'CLIENT-SECRET');
		$run      = $this->callRun(kind: 'client-credentials');
		$run->data['clientId'] = 'client-abc';

		$this->expectException(exception: CredentialAccessDeniedException::class);
		$dispatch->dispatchCall(run: $run);
	}

	private function callRun(string $kind): BrokerCallRun {
		$run               = new BrokerCallRun();
		$run->credentialId = 'cred-1';
		$run->appId        = 'dossiq';
		$run->method       = 'GET';
		$run->path         = '/v1/items';
		$run->matchPath    = '/v1/items';
		$run->url          = 'https://api.example.nl/v1/items';
		$run->data         = ['scope' => 'organisation'];
		$run->scope        = 'organisation';
		$run->kind         = $kind;
		$run->provider     = [
			'identifier' => 'example',
			'kind' => $kind,
			'baseUrl' => 'https://api.example.nl',
			'authScheme' => ['header' => 'Authorization', 'template' => 'Bearer {secret}'],
		];
		return $run;
	}

	private function dispatch(?string $secret): BrokerCallDispatch {
		$this->calls  = [];
		$this->logged = [];

		$store = $this->createMock(originalClassName: CredentialStore::class);
		$store->method('get')->willReturn($secret);

		$client = $this->createMock(originalClassName: IClient::class);
		$client->method('request')->willReturnCallback(
			function (string $method, string $url, array $options): IResponse {
				$this->calls[] = ['method' => $method, 'url' => $url, 'options' => $options];
				$response = $this->createMock(originalClassName: IResponse::class);
				$response->method('getStatusCode')->willReturn(200);
				$response->method('getHeaders')->willReturn([]);
				$response->method('getBody')->willReturn('{}');
				return $response;
			}
		);
		$clientService = $this->createMock(originalClassName: IClientService::class);
		$clientService->method('newClient')->willReturn($client);

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->method('info')->willReturnCallback(
			function (string $message, array $context): void {
				$this->logged[] = $context;
			}
		);

		$outbound = new CredentialOutbound(clientService: $clientService, logger: $logger);
		$sources  = new CredentialSources(
			objectService: $this->createMock(originalClassName: ObjectOperationsInterface::class),
			credentialStore: $store,
			catalogue: $this->createMock(originalClassName: ProviderCatalogue::class),
		);
		$principals = new CredentialPrincipals(
			userSession: $this->createMock(originalClassName: IUserSession::class),
			organisationService: $this->createMock(originalClassName: TenancyInterface::class),
		);

		return new BrokerCallDispatch(
			secrets: new CredentialSecretReader(sources: $sources, outbound: $outbound),
			principals: $principals,
			outbound: $outbound,
		);
	}
}
