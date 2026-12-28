<?php

/**
 * FederatedConfigPublish: a publish read from the request and run with the stored credential.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\FederatedConfigControllerServices;
use OCA\OpenRegister\Controller\Support\FederatedConfigPlatform;
use OCA\OpenRegister\Controller\Support\FederatedConfigSettings;
use OCA\OpenRegister\Controller\Support\FederatedConfigStores;
use OCA\OpenRegister\Controller\Support\FederatedConfigPublish;
use OCA\OpenRegister\Service\Config\ConfigPublishTarget;
use OCA\OpenRegister\Service\Config\FederatedConfigAccessInterface;
use OCA\OpenRegister\Service\Config\FederatedConfigServiceInterface;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use UnexpectedValueException;

/**
 * The publish takes type, repo, path, branch and visibility from the request and the credential from the user's preference.
 */
final class FederatedConfigPublishTest extends TestCase {

	/**
	 * The service that publishes.
	 *
	 * @var FederatedConfigServiceInterface&MockObject
	 */
	private FederatedConfigServiceInterface&MockObject $service;

	/**
	 * The user preferences.
	 *
	 * @var IConfig&MockObject
	 */
	private IConfig&MockObject $config;

	/**
	 * The publishing user.
	 *
	 * @var IUser&MockObject
	 */
	private IUser&MockObject $user;

	/**
	 * Mocks for the service, the preferences and the user.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->service = $this->createMock(FederatedConfigServiceInterface::class);
		$this->config  = $this->createMock(IConfig::class);
		$this->user    = $this->createMock(IUser::class);
		$this->user->method('getUID')->willReturn('alice');
	}//end setUp()

	/**
	 * A publish over a request with these parameters.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return FederatedConfigPublish The publish.
	 */
	private function publish(array $params): FederatedConfigPublish {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => ($params[$key] ?? $default)
		);

		return new FederatedConfigPublish(
			services: new FederatedConfigControllerServices(
				stores: new FederatedConfigStores(
					service: $this->service,
					access: $this->createMock(FederatedConfigAccessInterface::class)
				),
				platform: new FederatedConfigPlatform(
					settings: new FederatedConfigSettings(
						session: new ControllerSession(
					userSession: $this->createMock(IUserSession::class),
					groupManager: $this->createMock(IGroupManager::class),
					logger: $this->createMock(LoggerInterface::class)
				),
						config: $this->config
					)
				)
			),
			request: $request
		);
	}//end publish()

	/**
	 * A publish missing its path is a 400 and reads no credential.
	 *
	 * @return void
	 */
	public function testAnIncompletePublishIsABadRequest(): void {
		$this->config->expects($this->never())->method('getUserValue');

		$response = $this->publish(params: ['type' => 'register', 'repo' => 'acme/store'])->publishAs(user: $this->user);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'A publish needs a type, repo and path.'], $response->getData());
	}//end testAnIncompletePublishIsABadRequest()

	/**
	 * Without a chosen store credential nothing is published.
	 *
	 * @return void
	 */
	public function testWithoutAStoredCredentialNothingIsPublished(): void {
		$this->config->method('getUserValue')
			->with('alice', 'openregister', FederatedConfigPublish::CREDENTIAL_PREF, '')->willReturn('');
		$this->service->expects($this->never())->method('publish');

		$response = $this->publish(params: ['type' => 'register', 'repo' => 'acme/store', 'path' => 'a.json'])
			->publishAs(user: $this->user);

		$this->assertSame(400, $response->getStatus());
	}//end testWithoutAStoredCredentialNothingIsPublished()

	/**
	 * Branch defaults to main and the repo is public unless private is asked for; the credential comes from the preference.
	 *
	 * @return void
	 */
	public function testThePublishCarriesTheTargetAndTheStoredCredential(): void {
		$this->config->method('getUserValue')->willReturn('cred-7');
		$this->service->expects($this->once())->method('publish')->with(
			'register',
			['ids' => [1]],
			$this->callback(
				static fn (ConfigPublishTarget $target): bool => $target->repo === 'acme/store'
					&& $target->path === 'a.json' && $target->branch === 'main' && $target->private === true
			),
			'cred-7'
		)->willReturn(['published' => true]);

		$response = $this->publish(
			params: [
				'type'         => ' register ',
				'repo'         => 'acme/store',
				'path'         => 'a.json',
				'visibility'   => 'private',
				'selection'    => ['ids' => [1]],
				'credentialId' => 'from-the-request',
			]
		)->publishAs(user: $this->user);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['published' => true], $response->getData());
	}//end testThePublishCarriesTheTargetAndTheStoredCredential()

	/**
	 * An unknown type is a 404, any other failure a 500.
	 *
	 * @return void
	 */
	public function testFailuresMapToTheirStatus(): void {
		$this->config->method('getUserValue')->willReturn('cred-7');
		$params = ['type' => 'register', 'repo' => 'acme/store', 'path' => 'a.json', 'branch' => 'dev'];

		$this->service->method('publish')->willReturnOnConsecutiveCalls(
			$this->throwException(new UnexpectedValueException('unknown type')),
			$this->throwException(new RuntimeException('github down'))
		);

		$this->assertSame(404, $this->publish(params: $params)->publishAs(user: $this->user)->getStatus());
		$this->assertSame(500, $this->publish(params: $params)->publishAs(user: $this->user)->getStatus());
	}//end testFailuresMapToTheirStatus()
}//end class
