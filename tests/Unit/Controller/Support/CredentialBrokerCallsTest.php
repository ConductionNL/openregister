<?php

/**
 * CredentialBrokerCalls: brokered credential calls, their error answers and the session nonce.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the credential broker call support.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\CredentialBrokerCalls;
use OCA\OpenRegister\Controller\Support\CredentialControllerServices;
use OCA\OpenRegister\Controller\Support\CredentialPlatform;
use OCA\OpenRegister\Controller\Support\CredentialTokens;
use OCA\OpenRegister\Controller\Support\CredentialVault;
use OCA\OpenRegister\Controller\Support\CredentialVaultCatalogue;
use OCA\OpenRegister\Controller\Support\CredentialVaultProviders;
use OCA\OpenRegister\Controller\Support\CredentialVaultStore;
use OCA\OpenRegister\Kernel\Contracts\Core\SharePrincipalsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\BrokerSessionNonce;
use OCA\OpenRegister\Service\Credential\BrokerTokenBinding;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialAppTokenServiceInterface;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialRelinkRequiredException;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\CredentialUpstreamException;
use OCA\OpenRegister\Service\Credential\ProviderCatalogueInterface;
use OCP\AppFramework\Http;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IRequest;
use OCP\ISession;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

/**
 * Tests for CredentialBrokerCalls.
 */
class CredentialBrokerCallsTest extends TestCase {

	/**
	 * The broker.
	 *
	 * @var CredentialBrokerService&MockObject
	 */
	private CredentialBrokerService&MockObject $broker;

	/**
	 * The app token service.
	 *
	 * @var CredentialAppTokenServiceInterface&MockObject
	 */
	private CredentialAppTokenServiceInterface&MockObject $tokens;

	/**
	 * Mock the broker and token service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->broker = $this->createMock(CredentialBrokerService::class);
		$this->tokens = $this->createMock(CredentialAppTokenServiceInterface::class);
	}

	/**
	 * The calls over a request with these parameters and headers, and this nonce helper.
	 *
	 * @param array                   $params  The request parameters.
	 * @param array                   $headers The request headers.
	 * @param BrokerSessionNonce|null $nonce   The nonce helper.
	 *
	 * @return CredentialBrokerCalls
	 */
	private function calls(array $params=[], array $headers=[], ?BrokerSessionNonce $nonce=null): CredentialBrokerCalls {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => array_key_exists($key, $params) ? $params[$key] : $default
		);
		$request->method('getHeader')->willReturnCallback(static fn (string $name): string => ($headers[$name] ?? ''));
		$blank = static fn (string $class): object => (new ReflectionClass($class))->newInstanceWithoutConstructor();
		return new CredentialBrokerCalls(
			services: new CredentialControllerServices(
				session: new ControllerSession(
					userSession: $this->createMock(\OCP\IUserSession::class),
					groupManager: $this->createMock(\OCP\IGroupManager::class),
					logger: $this->createMock(\Psr\Log\LoggerInterface::class)
				),
				vault: new CredentialVault(
					store: new CredentialVaultStore(
						objectService: $this->createMock(ObjectOperationsInterface::class),
						credentialStore: $this->createMock(CredentialStore::class)
					),
					providers: new CredentialVaultProviders(
						catalogue: new CredentialVaultCatalogue(
							catalogue: $this->createMock(ProviderCatalogueInterface::class),
							broker: $this->broker
						)
					)
				),
				tokens: new CredentialTokens(
					tokenService: $this->tokens,
					organisationService: $this->createMock(TenancyInterface::class),
					shareDeriver: $this->createMock(SharePrincipalsInterface::class)
				),
				platform: new CredentialPlatform(nonce: $nonce)
			),
			request: $request
		);
	}

	/**
	 * A real nonce helper for user alice in session sess-1, with this requirement.
	 *
	 * @param bool $required Whether a nonce is required.
	 *
	 * @return BrokerSessionNonce
	 */
	private function nonce(bool $required): BrokerSessionNonce {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturn('instance-secret');
		$session = $this->createMock(ISession::class);
		$session->method('getId')->willReturn('sess-1');
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturn($required);
		return new BrokerSessionNonce(config: $config, session: $session, userSession: $userSession, appConfig: $appConfig);
	}

	/**
	 * A token call verifies the token for this method and path, then brokers as the token's app.
	 *
	 * @return void
	 */
	public function testATokenCallIsBrokeredAsTheTokensApp(): void {
		$this->tokens->expects($this->once())->method('verify')->willReturnCallback(
			function (string $token, BrokerTokenBinding $request): array {
				$this->assertSame(['tok', 'POST', '/repos'], [$token, $request->method, $request->path]);
				return ['credentialId' => 'cred-1', 'appId' => 'pipelinq'];
			}
		);
		$this->broker->expects($this->once())->method('request')
			->with('cred-1', 'pipelinq', 'POST', '/repos', ['Accept' => 'json'], '{"a":1}')
			->willReturn(['status' => 201]);
		$result = $this->calls(['headers' => ['Accept' => 'json'], 'body' => ['a' => 1]])
			->tokenBrokeredRequest('cred-1', ['method' => 'POST', 'path' => '/repos', 'token' => 'tok']);
		$this->assertSame(['status' => 201], $result);
	}

	/**
	 * A token for another credential is refused before anything is brokered.
	 *
	 * @return void
	 */
	public function testATokenForAnotherCredentialIsRefused(): void {
		$this->tokens->method('verify')->willReturn(['credentialId' => 'cred-2', 'appId' => 'x']);
		$this->broker->expects($this->never())->method('request');
		$this->expectException(CredentialAccessDeniedException::class);
		$this->expectExceptionMessage('token/credential mismatch');
		$this->calls()->tokenBrokeredRequest('cred-1', ['method' => 'GET', 'path' => '/', 'token' => 'tok']);
	}

	/**
	 * A session call takes method and path from the request, GET and empty by default.
	 *
	 * @return void
	 */
	public function testASessionCall(): void {
		$this->broker->expects($this->exactly(2))->method('request')->willReturnCallback(
			static fn (string $credentialId, string $appId, string $method, string $path, array $headers, ?string $body): array => [$credentialId, $appId, $method, $path, $headers, $body]
		);
		$this->assertSame(['c', 'app', 'GET', '', [], null], $this->calls()->sessionBrokerCall('c', 'app'));
		$this->assertSame(
			['c', 'app', 'PUT', '/x', [], 'raw'],
			$this->calls(['method' => 'PUT', 'path' => '/x', 'body' => 'raw', 'headers' => 'not a map'])->sessionBrokerCall('c', 'app')
		);
	}

	/**
	 * brokered() wraps the result, and maps each failure to its status without leaking the cause.
	 *
	 * @return void
	 */
	public function testBrokeredMapsFailures(): void {
		$calls = $this->calls();
		$ok    = $calls->brokered(static fn (): array => ['status' => 200]);
		$this->assertSame([Http::STATUS_OK, ['status' => 200]], [$ok->getStatus(), $ok->getData()]);
		$cases = [
			[new CredentialRelinkRequiredException('secret detail'), Http::STATUS_CONFLICT, 'Credential must be reconnected'],
			[new CredentialAccessDeniedException('secret detail'), Http::STATUS_FORBIDDEN, 'Request not permitted'],
			[new CredentialUpstreamException('secret detail'), Http::STATUS_BAD_GATEWAY, 'Upstream request failed'],
			[new RuntimeException('secret detail'), Http::STATUS_FORBIDDEN, 'Request not permitted'],
		];
		foreach ($cases as [$exception, $status, $message]) {
			$response = $calls->brokered(static function () use ($exception): never {
				throw $exception;
			});
			$this->assertSame([$status, ['message' => $message]], [$response->getStatus(), $response->getData()], get_class($exception));
		}
	}

	/**
	 * Without a nonce helper every app is admitted; without a nonce, only when none is required.
	 *
	 * @return void
	 */
	public function testNonceAdmission(): void {
		$this->assertTrue($this->calls()->appNonceAdmits('app'));
		$this->assertTrue($this->calls([], [], $this->nonce(required: false))->appNonceAdmits('app'));
		$this->assertFalse($this->calls([], [], $this->nonce(required: true))->appNonceAdmits('app'));
	}

	/**
	 * A nonce from the header or the appNonce parameter must match this app's session nonce.
	 *
	 * @return void
	 */
	public function testANonceMustMatch(): void {
		$valid = $this->nonce(required: true)->mint('app');
		$this->assertNotNull($valid);
		$this->assertTrue($this->calls([], ['X-OpenRegister-Broker-Nonce' => ' ' . $valid . ' '], $this->nonce(true))->appNonceAdmits('app'));
		$this->assertTrue($this->calls(['appNonce' => $valid], [], $this->nonce(true))->appNonceAdmits('app'));
		$this->assertFalse($this->calls(['appNonce' => $valid], [], $this->nonce(true))->appNonceAdmits('other-app'));
		$this->assertFalse($this->calls([], ['X-OpenRegister-Broker-Nonce' => 'forged'], $this->nonce(false))->appNonceAdmits('app'));
	}

	/**
	 * Connection metadata keeps known, non-blank string keys trimmed, and a trimmed vaultRef.
	 *
	 * @return void
	 */
	public function testConnectionMetadataParams(): void {
		$metadata = $this->calls(
			[
				'kind' => ' oauth2-token-set ',
				'status' => '  ',
				'clientId' => 42,
				'vaultMount' => 'kv',
				'unknown' => 'dropped',
				'vaultRef' => ['connection' => ' main ', 'key' => ' k '],
			]
		)->connectionMetadataParams();
		$this->assertSame(
			['kind' => 'oauth2-token-set', 'vaultMount' => 'kv', 'vaultRef' => ['connection' => 'main', 'path' => '', 'key' => 'k']],
			$metadata
		);
		$this->assertSame([], $this->calls(['vaultRef' => 'not a map'])->connectionMetadataParams());
	}
}
