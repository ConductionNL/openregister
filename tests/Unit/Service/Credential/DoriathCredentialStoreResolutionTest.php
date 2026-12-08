<?php

/**
 * DoriathCredentialStore resolves the credential app's services from the server container.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Credential\DoriathCredentialStore;
use OCA\OpenRegister\Service\Credential\DoriathKeyMaterial;
use OCA\OpenRegister\Service\Credential\NextcloudVaultCredentialStore;
use OCA\OpenRegister\Support\FleetAppId;
use OCP\IAppConfig;
use OCP\IUserSession;
use OCP\Security\ICredentialsManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;
use RuntimeException;

/**
 * The real container lookup the other store tests replace with fixtures.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class DoriathCredentialStoreResolutionTest extends TestCase {

	/** @var list<string> */
	private array $registered = [];

	/** @var list<array{string, array<string, mixed>}> */
	private array $warnings = [];

	protected function tearDown(): void {
		$registry = new ReflectionProperty(\OC::$server, 'registry');
		$services = $registry->getValue(\OC::$server);
		foreach ($this->registered as $class) {
			unset($services[$class]);
		}

		$registry->setValue(\OC::$server, $services);
	}

	private function serviceClass(string $relative): string {
		$class = FleetAppId::resolveClass('keepiq', $relative);
		if ($class === null) {
			$this->markTestSkipped('No credential-app '.$relative.' stub is loaded.');
		}

		return $class;
	}

	private function container(string $class, callable $factory): void {
		\OC::$server->registerService($class, $factory);
		$this->registered[] = $class;
	}

	/**
	 * A store whose protected lookup is reachable from the test, unchanged.
	 */
	private function store(): object {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message, array $context=[]): void {
				$this->warnings[] = [$message, $context];
			}
		);
		$keys = new DoriathKeyMaterial($this->createMock(ICredentialsManager::class), $this->createMock(IAppConfig::class));

		return new class($this->createMock(NextcloudVaultCredentialStore::class), $keys, $this->createMock(IUserSession::class), $logger) extends DoriathCredentialStore {
			public function lookup(string $relativeClass): ?object {
				return $this->resolveDoriathService(relativeClass: $relativeClass);
			}
		};
	}

	public function testAServiceTheContainerHoldsIsReturned(): void {
		$class   = $this->serviceClass('Service\\SecretService');
		$service = new $class();
		$this->container($class, static fn (): object => $service);

		$this->assertSame($service, $this->store()->lookup('Service\\SecretService'));
		$this->assertSame([], $this->warnings);
	}

	public function testAServiceNoCredentialAppVersionShipsIsNullWithoutAContainerLookup(): void {
		$this->assertNull($this->store()->lookup('Service\\NoSuchService'));
		$this->assertSame([], $this->warnings);
	}

	public function testAServiceTheContainerCannotBuildIsNullAndWarnedAboutByClassAndCause(): void {
		$class = $this->serviceClass('Service\\SecretService');
		$this->container($class, static function (): object {
			throw new RuntimeException('keepiq is broken');
		});

		$this->assertNull($this->store()->lookup('Service\\SecretService'));
		$this->assertSame(
			[['[DoriathCredentialStore] failed to resolve Doriath service', ['service' => $class, 'error' => 'keepiq is broken']]],
			$this->warnings
		);
	}
}
