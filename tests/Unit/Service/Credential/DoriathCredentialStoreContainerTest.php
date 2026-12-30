<?php

/**
 * DoriathCredentialStore: the real service resolution when the server container throws.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\DoriathCredentialStore;
use OCA\OpenRegister\Service\Credential\DoriathKeyMaterial;
use OCA\OpenRegister\Service\Credential\NextcloudVaultCredentialStore;
use OCP\IAppConfig;
use OCP\IUserSession;
use OCP\Security\ICredentialsManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;
use RuntimeException;

/**
 * A container that cannot build the Doriath service answers null and logs why.
 */
#[CoversClass(\OCA\OpenRegister\Service\Credential\DoriathCredentialStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\DoriathKeyMaterial::class)]
#[UsesClass(\OCA\OpenRegister\Support\FleetAppId::class)]
#[UsesClass(\OCA\OpenRegister\Support\FleetApp\FleetAppProbe::class)]
#[UsesClass(\OCA\OpenRegister\Support\FleetApp\FleetAppCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class DoriathCredentialStoreContainerTest extends TestCase {

	/**
	 * The server container before the test swapped it.
	 *
	 * @var object|null
	 */
	private ?object $originalServer = null;

	/**
	 * Skip outside the pure-unit bootstrap, keep the container to restore.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		if (class_exists(\OC_FakeServer::class) === false
			|| (new ReflectionProperty(\OC::class, 'server'))->getType()?->getName() !== \OC_FakeServer::class
		) {
			$this->markTestSkipped('Needs the pure-unit bootstrap (\OC::$server typed OC_FakeServer).');
		}

		$this->originalServer = \OC::$server;
	}//end setUp()

	/**
	 * Put the original container back.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ($this->originalServer !== null) {
			\OC::$server = $this->originalServer;
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * A throwing container resolves to null, logged with the class it was asked for.
	 *
	 * @return void
	 */
	public function testAThrowingContainerResolvesToNullAndLogs(): void {
		\OC::$server = new class extends \OC_FakeServer {
			/**
			 * Refuse every service.
			 *
			 * @param string $id The service id.
			 *
			 * @return mixed Never.
			 */
			public function get(string $id): mixed {
				throw new RuntimeException('container refused '.$id);
			}//end get()
		};

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[DoriathCredentialStore] failed to resolve Doriath service',
			$this->callback(
				static fn (array $context): bool => str_ends_with($context['service'], '\\Service\\SecretService')
					&& str_starts_with($context['error'], 'container refused ')
			)
		);

		$store = new class(
			$this->createMock(NextcloudVaultCredentialStore::class),
			new DoriathKeyMaterial($this->createMock(ICredentialsManager::class), $this->createMock(IAppConfig::class)),
			$this->createMock(IUserSession::class),
			$logger
		) extends DoriathCredentialStore {
			/**
			 * Expose the protected resolver.
			 *
			 * @param string $relativeClass The relative class.
			 *
			 * @return object|null The service.
			 */
			public function resolve(string $relativeClass): ?object {
				return $this->resolveDoriathService(relativeClass: $relativeClass);
			}//end resolve()
		};

		$this->assertNull($store->resolve('Service\\SecretService'));
	}//end testAThrowingContainerResolvesToNullAndLogs()
}//end class
