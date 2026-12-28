<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Controller;

use OCA\OpenRegister\Mcp\Controller\McpServerController;
use OCA\OpenRegister\Mcp\Service\Mcp\McpProtectedResource;
use OCA\OpenRegister\Mcp\Service\Mcp\McpProtocolService;
use OCA\OpenRegister\Mcp\Service\Mcp\McpResourcesService;
use OCA\OpenRegister\Mcp\Service\Mcp\McpToolsService;
use OCA\OpenRegister\Service\Mcp\McpAgentScope;
use OCA\OpenRegister\Tests\Unit\Controller\Support\McpServerControllerFactory;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * OAuth 2.1 Bearer clients can reach the MCP endpoint (openregister#4374).
 *
 */
#[CoversClass(\OCA\OpenRegister\Mcp\Controller\McpServerController::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Controller\Support\JsonRpcError::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Controller\Support\McpServerControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Controller\Support\McpServerDomain::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Controller\Support\McpServerPlatform::class)]
class McpServerControllerBearerTest extends TestCase {
	/**
	 * A controller with nobody logged in and the given metadata service.
	 */
	private function controller(?McpProtectedResource $resource): McpServerController {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		return McpServerControllerFactory::create(
			$this->createMock(IRequest::class),
			$this->createMock(McpProtocolService::class),
			$this->createMock(McpToolsService::class),
			$this->createMock(McpResourcesService::class),
			$this->createMock(LoggerInterface::class),
			$session,
			$this->createMock(McpAgentScope::class),
			$resource
		);
	}

	/**
	 * A metadata service that knows (or does not know) an authorization server.
	 */
	private function resource(bool $known): McpProtectedResource {
		$resource = $this->createMock(McpProtectedResource::class);
		$resource->method('bearerChallenge')->willReturn($known === true ? 'Bearer resource_metadata="https://x/meta"' : null);
		$resource->method('document')->willReturn($known === true ? ['resource' => 'https://x/apps/openregister/api/mcp', 'authorization_servers' => ['https://x']] : null);

		return $resource;
	}

	public function testTheEndpointIsNotACorsRouteSoBearerLoginsReachIt(): void {
		$doc = (string) (new ReflectionMethod(McpServerController::class, 'handle'))->getDocComment();

		$this->assertStringNotContainsString('@CORS', $doc);
		$this->assertStringNotContainsString('@PublicPage', $doc);
		$this->assertStringContainsString('@NoCSRFRequired', $doc);
	}

	public function testA401NamesTheBearerMetadataBesideBasic(): void {
		$response = $this->controller($this->resource(true))->handle();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(
			'Bearer resource_metadata="https://x/meta", Basic realm="Nextcloud", charset="UTF-8"',
			$response->getHeaders()['WWW-Authenticate']
		);
	}

	public function testA401WithoutAnAuthorizationServerOffersBasicOnly(): void {
		$response = $this->controller($this->resource(false))->handle();

		$this->assertSame('Basic realm="Nextcloud", charset="UTF-8"', $response->getHeaders()['WWW-Authenticate']);
	}

	public function testTheMetadataRouteServesTheDocument(): void {
		$response = $this->controller($this->resource(true))->protectedResource();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['https://x'], $response->getData()['authorization_servers']);
	}

	public function testTheMetadataRouteIs404WithoutAnAuthorizationServer(): void {
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller($this->resource(false))->protectedResource()->getStatus());
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller(null)->protectedResource()->getStatus());
	}

	public function testTheMetadataRouteIsPublic(): void {
		$doc = (string) (new ReflectionMethod(McpServerController::class, 'protectedResource'))->getDocComment();

		$this->assertStringContainsString('@PublicPage', $doc);
	}
}
