<?php

/**
 * IntegrationRegistryRows: configure links when OpenConnector is missing or unrouted, and a failing health check.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Settings;

use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Integration\AbstractIntegrationProvider;
use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouter;
use OCA\OpenRegister\Kernel\Contracts\Integrations\IntegrationCatalogueInterface;
use OCA\OpenRegister\Settings\IntegrationLinks;
use OCA\OpenRegister\Settings\IntegrationRegistryRows;
use OCP\App\IAppManager;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each row stays usable when a link or a health check cannot be made the normal way.
 */
class IntegrationRegistryRowsLinksTest extends TestCase {
	/**
	 * A provider with the given storage, OpenConnector source and health.
	 *
	 * @param string        $storage 'external' or a native strategy.
	 * @param string|null   $source  The OpenConnector source id.
	 * @param \Closure|null $health  Answers health(), when given.
	 *
	 * @return AbstractIntegrationProvider
	 */
	private function provider(string $storage, ?string $source = null, ?\Closure $health = null): AbstractIntegrationProvider {
		return new class($storage, $source, $health) extends AbstractIntegrationProvider {
			public function __construct(private string $storage, private ?string $source, private ?\Closure $healthAnswer) {
			}

			public function getId(): string {
				return 'wiki pages';
			}

			public function getLabel(): string {
				return 'Wiki';
			}

			public function getIcon(): string {
				return 'Book';
			}

			public function getRequiredApp(): ?string {
				return null;
			}

			public function getStorageStrategy(): string {
				return $this->storage;
			}

			public function getOpenConnectorSource(): ?string {
				return $this->source;
			}

			public function isEnabled(): bool {
				return true;
			}

			public function list(ObjectRef $ref, array $filters = []): array {
				return [];
			}

			public function health(): array {
				if ($this->healthAnswer !== null) {
					return ($this->healthAnswer)();
				}

				return parent::health();
			}
		};
	}

	/**
	 * The rows of one provider, with the given installed apps and route behaviour.
	 *
	 * @param AbstractIntegrationProvider $provider  The provider.
	 * @param list<string>                $installed The installed app ids.
	 * @param bool                        $routed    Whether the sources.show route resolves.
	 *
	 * @return array<string, mixed> The one row.
	 */
	private function row(AbstractIntegrationProvider $provider, array $installed, bool $routed = true): array {
		$url = $this->createMock(IURLGenerator::class);
		if ($routed === true) {
			$url->method('linkToRouteAbsolute')->willReturnCallback(static fn (string $route, array $args): string => 'route:' . $route . '/' . $args['id']);
		} else {
			$url->method('linkToRouteAbsolute')->willThrowException(new RuntimeException('no such route'));
		}

		$url->method('getAbsoluteURL')->willReturnCallback(static fn (string $path): string => 'http://nc' . $path);
		$url->method('linkToOCSRouteAbsolute')->willReturn('http://nc/ocs/integrations/x');

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturnCallback(static fn (string $id): bool => in_array($id, $installed, true));

		$router = $this->createMock(ExternalIntegrationRouter::class);
		$router->method('probe')->willReturn(['status' => 'ok', 'authStatus' => 'configured', 'message' => null]);

		// A stub catalogue: IntegrationRegistry itself refuses an external provider without a source.
		$registry = $this->createMock(IntegrationCatalogueInterface::class);
		$registry->method('list')->willReturn([$provider]);

		$rows = (new IntegrationRegistryRows(
			registry: $registry,
			router: $router,
			links: new IntegrationLinks(appManager: $appManager, urlGenerator: $url),
		))->rows();

		$this->assertCount(1, $rows);
		return $rows[0];
	}

	public function testAnExternalProviderWithoutASourceHasNoConfigureLink(): void {
		$row = $this->row($this->provider(storage: 'external'), installed: ['integriq']);

		$this->assertNull($row['configureUrl']);
		$this->assertSame('http://nc/ocs/integrations/x', $row['testConnectionUrl']);
	}

	public function testTheConfigureLinkFollowsTheInstalledConnectorApp(): void {
		$provider = $this->provider(storage: 'external', source: 'wiki/main');

		$this->assertSame('route:integriq.sources.show/wiki/main', $this->row($provider, installed: ['integriq'])['configureUrl']);
		$this->assertSame('route:openconnector.sources.show/wiki/main', $this->row($provider, installed: ['openconnector'])['configureUrl']);
	}

	public function testWithoutTheConnectorAppTheLinkOpensItsInstallPage(): void {
		$row = $this->row($this->provider(storage: 'external', source: 'wiki'), installed: []);

		$this->assertSame('http://nc/index.php/settings/apps/integration/openconnector', $row['configureUrl']);
	}

	public function testAnUnknownRouteFallsBackToTheConventionalSourcePath(): void {
		$row = $this->row($this->provider(storage: 'external', source: 'wiki/main page'), installed: ['integriq'], routed: false);

		$this->assertSame('http://nc/index.php/apps/integriq/sources/wiki%2Fmain%20page', $row['configureUrl']);
	}

	public function testANativeHealthCheckThatThrowsReadsUnavailable(): void {
		$row = $this->row(
			$this->provider(storage: 'native', health: static fn (): array => throw new RuntimeException('disk gone')),
			installed: []
		);

		$this->assertSame('unavailable', $row['status']);
		$this->assertSame('unknown', $row['authStatus']);
		$this->assertSame('Provider health check threw', $row['message']);
		$this->assertNull($row['configureUrl']);
	}
}
