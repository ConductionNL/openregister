<?php

/**
 * Unit tests for AgentsControllerServices: paging and organisation scoping of the agents list.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\AgentsControllerServices;
use OCA\OpenRegister\Kernel\Contracts\AgentMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\OrganisationInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\AgentAudience;
use OCA\OpenRegister\Mcp\Service\ToolRegistryInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The agents page reads its limit and offset from the request and lists the active organisation's agents.
 */
final class AgentsControllerServicesTest extends TestCase {

	private AgentMapperInterface&MockObject $agentMapper;

	private TenancyInterface&MockObject $tenancy;

	private AgentsControllerServices $services;

	protected function setUp(): void {
		parent::setUp();
		$this->agentMapper = $this->createMock(AgentMapperInterface::class);
		$this->tenancy     = $this->createMock(TenancyInterface::class);
		$this->services    = new AgentsControllerServices(
			agentMapper: $this->agentMapper,
			organisationService: $this->tenancy,
			toolRegistry: $this->createMock(ToolRegistryInterface::class),
			logger: $this->createMock(LoggerInterface::class),
		);
	}

	public function testWithoutActiveOrganisationAllAgentsAreListedWithTheDefaultPage(): void {
		$this->tenancy->method('getActiveOrganisation')->willReturn(null);
		$this->agentMapper->expects($this->never())->method('findByOrganisation');
		$this->agentMapper->expects($this->once())
			->method('findAll')
			->with($this->callback(static fn (ListQuery $q): bool => $q->limit === 50 && $q->offset === 0))
			->willReturn(['all']);

		$this->assertSame(['all'], $this->services->agentsPage(params: [], userId: 'alice'));
	}

	public function testActiveOrganisationScopesTheListToItAndTheUser(): void {
		// The Kernel interface is a marker; the Core entity answers getUuid() through its magic accessors.
		$organisation = new class implements OrganisationInterface {
			public function getUuid(): string {
				return 'org-1';
			}

			public function jsonSerialize(): array {
				return [];
			}
		};
		$this->tenancy->method('getActiveOrganisation')->willReturn($organisation);
		$this->agentMapper->expects($this->never())->method('findAll');
		$this->agentMapper->expects($this->once())
			->method('findByOrganisation')
			->with(
				$this->callback(static fn (AgentAudience $a): bool => $a->organisationUuid === 'org-1' && $a->userId === 'bob'),
				$this->callback(static fn (ListQuery $q): bool => $q->limit === 10 && $q->offset === 30)
			)
			->willReturn(['scoped']);

		$this->assertSame(['scoped'], $this->services->agentsPage(params: ['_limit' => '10', '_offset' => '30'], userId: 'bob'));
	}

	public function testPageTakesPrecedenceOverOffset(): void {
		$this->tenancy->method('getActiveOrganisation')->willReturn(null);
		$this->agentMapper->expects($this->once())
			->method('findAll')
			->with($this->callback(static fn (ListQuery $q): bool => $q->limit === 20 && $q->offset === 40))
			->willReturn([]);

		$this->assertSame([], $this->services->agentsPage(params: ['_limit' => 20, '_page' => '3', '_offset' => 5], userId: null));
	}

	public function testFirstPageStartsAtZero(): void {
		$this->tenancy->method('getActiveOrganisation')->willReturn(null);
		$this->agentMapper->expects($this->once())
			->method('findAll')
			->with($this->callback(static fn (ListQuery $q): bool => $q->offset === 0 && $q->limit === 50))
			->willReturn([]);

		$this->services->agentsPage(params: ['_page' => 1], userId: null);
	}
}//end class
