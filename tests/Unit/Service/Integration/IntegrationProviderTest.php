<?php

/**
 * Tests for IntegrationProvider interface contract and AbstractIntegrationProvider defaults.
 *
 * @spec openspec/specs/integration-openproject/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

use OCA\OpenRegister\Service\Integration\AbstractIntegrationProvider;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Integration\IntegrationProvider;
use PHPUnit\Framework\TestCase;

/**
 * Concrete test implementation of AbstractIntegrationProvider.
 */
class ConcreteTestProvider extends AbstractIntegrationProvider {
	public function getId(): string {
		return 'test';
	}
	public function getLabel(): string {
		return 'Test Integration';
	}
	public function getIcon(): string {
		return 'TestIcon';
	}
	public function getGroup(): ?string {
		return 'builtin';
	}
	public function isEnabled(): bool {
		return true;
	}

	public function getRequiredApp(): ?string {
		return null;
	}

	public function getStorageStrategy(): string {
		return 'local';
	}

	public function list(ObjectRef $ref, array $filters = []): array {
		return [];
	}
}

/**
 * Tests for AbstractIntegrationProvider default method implementations.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
 *
 * @author   Conduction Development Team <info@conduction.nl>
 */
class IntegrationProviderTest extends TestCase {

	private ConcreteTestProvider $provider;

	protected function setUp(): void {
		$this->provider = new ConcreteTestProvider();
	}

	/**
	 * @spec openspec/specs/integration-openproject/spec.md
	 */
	public function testImplementsInterface(): void {
		$this->assertInstanceOf(IntegrationProvider::class, $this->provider);
	}

	/**
	 * @spec openspec/specs/integration-openproject/spec.md
	 */
	public function testGetIdReturnsConcreteValue(): void {
		$this->assertSame('test', $this->provider->getId());
	}

	/**
	 * @spec openspec/specs/integration-openproject/spec.md
	 */
	public function testGetRequiredAppDefaultsToNull(): void {
		$this->assertNull($this->provider->getRequiredApp());
	}

	/**
	 * @spec openspec/specs/integration-openproject/spec.md
	 */
	public function testGetStorageStrategyDefaultsToLocal(): void {
		$this->assertSame('local', $this->provider->getStorageStrategy());
	}

	/**
	 * @spec openspec/specs/integration-openproject/spec.md
	 */
	public function testAuthRequirementsDefaultsToNone(): void {
		$this->assertSame(['type' => 'none'], $this->provider->authRequirements());
	}

	/**
	 * @spec openspec/specs/integration-openproject/spec.md
	 */
	public function testRequiresPermissionDefaultsToNull(): void {
		$this->assertNull($this->provider->requiresPermission());
	}

	/**
	 * Default getOpenConnectorSource() returns null for non-external providers.
	 *
	 * @spec openspec/specs/integration-openproject/spec.md
	 */
	public function testGetOpenConnectorSourceDefaultsToNull(): void {
		$this->assertNull($this->provider->getOpenConnectorSource());
	}

	/**
	 * @spec openspec/specs/integration-openproject/spec.md
	 */
	public function testHealthDefaultsToOkConfigured(): void {
		$this->assertSame(
			[
				'status' => 'ok',
				'authStatus' => 'configured',
				'message' => null,
			],
			$this->provider->health()
		);
	}

	/**
	 * @spec openspec/specs/integration-openproject/spec.md
	 */
	public function testLabelAndIconAreAccessible(): void {
		$this->assertSame('Test Integration', $this->provider->getLabel());
		$this->assertSame('TestIcon', $this->provider->getIcon());
		$this->assertSame('builtin', $this->provider->getGroup());
		$this->assertTrue($this->provider->isEnabled());
	}

}//end class
