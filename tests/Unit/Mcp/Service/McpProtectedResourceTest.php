<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Service;

use OCA\OpenRegister\Mcp\Service\Mcp\McpProtectedResource;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Where an OAuth 2.1 MCP client gets a token (openregister#4374).
 *
 */
#[CoversClass(\OCA\OpenRegister\Mcp\Service\Mcp\McpProtectedResource::class)]
class McpProtectedResourceTest extends TestCase {
	/**
	 * Build the service with a setting value and whether the oidc app is enabled.
	 */
	private function service(string $setting, bool $oidc): McpProtectedResource {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturn('https://cloud.example.org/');
		$urls->method('linkToRouteAbsolute')->willReturnCallback(
			static fn (string $route): string => match ($route) {
				'openregister.mcpServer.handle' => 'https://cloud.example.org/apps/openregister/api/mcp',
				'openregister.mcpServer.protectedResource' => 'https://cloud.example.org/apps/openregister/api/mcp/oauth-protected-resource',
			}
		);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $key === McpProtectedResource::SETTING ? $setting : $default
		);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isEnabledForAnyone')->willReturnCallback(static fn (string $id): bool => $id === 'oidc' && $oidc);

		return new McpProtectedResource(urlGenerator: $urls, appConfig: $config, appManager: $apps);
	}

	public function testNoServerKnownMeansNoDocumentAndNoBearerChallenge(): void {
		$service = $this->service('', false);

		$this->assertSame([], $service->authorizationServers());
		$this->assertNull($service->document());
		$this->assertNull($service->bearerChallenge());
	}

	public function testTheInstanceIsTheServerWhenTheOidcAppIsEnabled(): void {
		$document = $this->service('', true)->document();

		$this->assertSame(
			[
				'resource' => 'https://cloud.example.org/apps/openregister/api/mcp',
				'authorization_servers' => ['https://cloud.example.org'],
				'bearer_methods_supported' => ['header'],
				'resource_name' => 'OpenRegister MCP',
			],
			$document
		);
	}

	public function testConfiguredServersWinAndJunkIsDropped(): void {
		$service = $this->service(' https://id.example.org/ , not-a-url, https://id.example.org,https://sso.example.org/realms/x ', true);

		$this->assertSame(['https://id.example.org', 'https://sso.example.org/realms/x'], $service->authorizationServers());
	}

	public function testTheBearerChallengePointsAtTheMetadata(): void {
		$this->assertSame(
			'Bearer resource_metadata="https://cloud.example.org/apps/openregister/api/mcp/oauth-protected-resource"',
			$this->service('https://id.example.org', false)->bearerChallenge()
		);
	}
}
