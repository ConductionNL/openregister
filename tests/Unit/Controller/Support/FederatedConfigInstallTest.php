<?php

/**
 * FederatedConfigInstall: the shape checks of an install and the status of its failures.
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
use OCA\OpenRegister\Controller\Support\FederatedConfigInstall;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Config\FederatedConfigAccessInterface;
use OCA\OpenRegister\Service\Config\FederatedConfigServiceInterface;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use UnexpectedValueException;

/**
 * Every 400 of an install request, and each failure of the install mapped to its status.
 */
final class FederatedConfigInstallTest extends TestCase {

	/**
	 * The service the install fetches from and installs with.
	 *
	 * @var FederatedConfigServiceInterface&MockObject
	 */
	private FederatedConfigServiceInterface&MockObject $service;

	/**
	 * The install under test.
	 *
	 * @var FederatedConfigInstall
	 */
	private FederatedConfigInstall $install;

	/**
	 * Build the install over a mocked service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->service = $this->createMock(FederatedConfigServiceInterface::class);
		$this->install = new FederatedConfigInstall(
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
						config: $this->createMock(IConfig::class)
					)
				)
			)
		);
	}//end setUp()

	/**
	 * Malformed requests and the error each earns.
	 *
	 * @return array<string, array{string, string, string, string}>
	 */
	public static function malformed(): array {
		return [
			'no type'          => ['', 'acme/store', 'a.json', 'An install needs a type.'],
			'no repo'          => ['register', '', 'a.json', 'An install needs a repo and a path.'],
			'no path'          => ['register', 'acme/store', '', 'An install needs a repo and a path.'],
			'two slashes'      => ['register', 'acme/store/x', 'a.json', 'An install needs one owner/name repo and a path without empty, "." or ".." segments.'],
			'dot dot repo'     => ['register', '../store', 'a.json', 'An install needs one owner/name repo and a path without empty, "." or ".." segments.'],
			'climbing path'    => ['register', 'acme/store', 'x/../../etc', 'An install needs one owner/name repo and a path without empty, "." or ".." segments.'],
			'empty segment'    => ['register', 'acme/store', 'x//a.json', 'An install needs one owner/name repo and a path without empty, "." or ".." segments.'],
		];
	}//end malformed()

	/**
	 * A malformed request is a 400 with its own message.
	 *
	 * @param string $type    The type.
	 * @param string $repo    The repo.
	 * @param string $path    The path.
	 * @param string $message The expected error.
	 *
	 * @return void
	 */
	#[DataProvider('malformed')]
	public function testAMalformedRequestIsABadRequest(string $type, string $repo, string $path, string $message): void {
		$response = $this->install->inputError(type: $type, repo: $repo, path: $path);

		$this->assertNotNull($response);
		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => $message], $response->getData());
	}//end testAMalformedRequestIsABadRequest()

	/**
	 * A well-formed request passes.
	 *
	 * @return void
	 */
	public function testAWellFormedRequestPasses(): void {
		$this->assertNull($this->install->inputError(type: 'register', repo: 'acme/store', path: 'bundles/a.json'));
	}//end testAWellFormedRequestPasses()

	/**
	 * The bundle is fetched with the given credential and installed with the repo as its source.
	 *
	 * @return void
	 */
	public function testTheFetchedBundleIsInstalledFromItsRepo(): void {
		$this->service->expects($this->once())->method('fetchBundle')
			->with('acme/store', 'a.json', 'cred-1')->willReturn(['bundle' => 1]);
		$this->service->expects($this->once())->method('install')
			->with('register', ['bundle' => 1], 'acme/store')->willReturn(['installed' => 2]);

		$response = $this->install->installFrom(type: 'register', repo: 'acme/store', path: 'a.json', credentialId: 'cred-1');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['installed' => 2], $response->getData());
	}//end testTheFetchedBundleIsInstalledFromItsRepo()

	/**
	 * An unreadable bundle is a 404 and nothing is installed.
	 *
	 * @return void
	 */
	public function testAnUnreadableBundleIsNotFound(): void {
		$this->service->method('fetchBundle')->willThrowException(new RuntimeException('no such file'));
		$this->service->expects($this->never())->method('install');

		$response = $this->install->installFrom(type: 'register', repo: 'acme/store', path: 'a.json', credentialId: null);

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'no such file'], $response->getData());
	}//end testAnUnreadableBundleIsNotFound()

	/**
	 * Install failures and the status each maps to.
	 *
	 * @return array<string, array{\Throwable, int}>
	 */
	public static function failures(): array {
		return [
			'unknown type'       => [new UnexpectedValueException('unknown type'), 404],
			'not authorised'     => [new NotAuthorizedException('may not manage'), 403],
			'not allowlisted'    => [new RuntimeException('source not on the allowlist'), 403],
			'untrusted key'      => [new RuntimeException('key is not trusted'), 403],
			'bad signature'      => [new RuntimeException('signature does not verify'), 403],
			'crossing tenants'   => [new RuntimeException('crossOrganisation refused'), 403],
			'anything else'      => [new RuntimeException('database gone'), 500],
		];
	}//end failures()

	/**
	 * A failed install answers the status of its cause, with its message.
	 *
	 * @param \Throwable $failure The install failure.
	 * @param int        $status  The expected status.
	 *
	 * @return void
	 */
	#[DataProvider('failures')]
	public function testAFailedInstallAnswersItsStatus(\Throwable $failure, int $status): void {
		$this->service->method('fetchBundle')->willReturn([]);
		$this->service->method('install')->willThrowException($failure);

		$response = $this->install->installFrom(type: 'register', repo: 'acme/store', path: 'a.json', credentialId: null);

		$this->assertSame($status, $response->getStatus());
		$this->assertSame(['error' => $failure->getMessage()], $response->getData());
	}//end testAFailedInstallAnswersItsStatus()
}//end class
