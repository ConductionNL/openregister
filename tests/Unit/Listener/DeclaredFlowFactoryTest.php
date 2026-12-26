<?php

/**
 * Unit tests for DeclaredFlowFactory.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Listener\DeclaredFlowFactory;
use OCA\OpenRegister\Listener\DeclaredFlowRun;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for DeclaredFlowFactory: the declared name, a new flow's starting state and applying a declaration.
 */
class DeclaredFlowFactoryTest extends TestCase {

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Mock the logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	/**
	 * A run for app "zaken", flow "intake", schema "case".
	 *
	 * @return DeclaredFlowRun
	 */
	private function declaredRun(): DeclaredFlowRun {
		$run = new DeclaredFlowRun();
		$run->app        = 'zaken';
		$run->name       = 'intake';
		$run->schemaSlug = 'case';
		return $run;
	}

	/**
	 * A container whose tenancy service answers $organisation, or throws.
	 *
	 * @param string|null     $organisation The organisation for a new entity.
	 * @param \Throwable|null $error        What the tenancy service throws instead.
	 *
	 * @return ContainerInterface
	 */
	private function container(?string $organisation, ?\Throwable $error=null): ContainerInterface {
		$tenancy = $this->createMock(TenancyInterface::class);
		if ($error !== null) {
			$tenancy->method('getOrganisationForNewEntity')->willThrowException($error);
		} else {
			$tenancy->method('getOrganisationForNewEntity')->willReturn($organisation);
		}

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(TenancyInterface::class)->willReturn($tenancy);
		return $container;
	}

	/**
	 * The declared name is trimmed; a blank or missing one is refused.
	 *
	 * @return void
	 */
	public function testDeclaredName(): void {
		$factory = new DeclaredFlowFactory(logger: $this->logger);
		$this->assertSame('intake', $factory->declaredName(['name' => '  intake ']));

		foreach ([[], ['name' => '   ']] as $declaration) {
			try {
				$factory->declaredName($declaration);
				$this->fail('a nameless declaration was accepted');
			} catch (InvalidArgumentException $e) {
				$this->assertSame('a declared flow needs a name', $e->getMessage());
			}
		}
	}

	/**
	 * A new flow belongs to the declaring app, starts disabled and ownerless, in the active organisation.
	 *
	 * @return void
	 */
	public function testNewFlowStartsDisabledInTheActiveOrganisation(): void {
		$flow = (new DeclaredFlowFactory(logger: $this->logger, container: $this->container('org-1')))->newFlow($this->declaredRun());

		$this->assertSame('zaken', $flow->getApp());
		$this->assertSame('intake', $flow->getName());
		$this->assertSame('case', $flow->getTriggerSchema());
		$this->assertFalse($flow->getEnabled());
		$this->assertNull($flow->getOwner());
		$this->assertSame('org-1', $flow->getOrganisation());
		$this->assertNotNull($flow->getCreated());
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $flow->getUuid());
	}

	/**
	 * New flows get fresh, well-formed version 4 uuids.
	 *
	 * @return void
	 */
	public function testNewFlowsGetFreshUuids(): void {
		$factory = new DeclaredFlowFactory(logger: $this->logger);
		$uuids   = [];
		for ($i = 0; $i < 32; $i++) {
			$uuid = $factory->newFlow($this->declaredRun())->getUuid();
			$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $uuid);
			$uuids[] = $uuid;
		}

		$this->assertCount(32, array_unique($uuids));
	}

	/**
	 * Without a container, or with an empty organisation, the flow has no organisation.
	 *
	 * @return void
	 */
	public function testNoOrganisationWhenNoneResolves(): void {
		$this->assertNull((new DeclaredFlowFactory(logger: $this->logger))->newFlow($this->declaredRun())->getOrganisation());
		$this->assertNull(
			(new DeclaredFlowFactory(logger: $this->logger, container: $this->container('')))->newFlow($this->declaredRun())->getOrganisation()
		);
	}

	/**
	 * A failing tenancy lookup is logged and leaves the flow without an organisation.
	 *
	 * @return void
	 */
	public function testAFailingTenancyLookupIsLogged(): void {
		$this->logger->expects($this->once())->method('warning')
			->with($this->logicalAnd($this->stringContains('stay unlisted'), $this->stringContains('no session')));
		$factory = new DeclaredFlowFactory(logger: $this->logger, container: $this->container(null, new RuntimeException('no session')));
		$this->assertNull($factory->newFlow($this->declaredRun())->getOrganisation());
	}

	/**
	 * A declaration sets the description, trigger, cron, mode, graph and limits.
	 *
	 * @return void
	 */
	public function testApplyDeclaration(): void {
		$flow = new Flow();
		(new DeclaredFlowFactory(logger: $this->logger))->applyDeclaration(
			$flow,
			[
				'description'     => 'Intake of a case',
				'trigger'         => 'object.created',
				'triggerRegister' => 'zaken',
				'cron'            => '0 * * * *',
				'executionMode'   => 'sync',
				'nodes'           => [['id' => 'n1']],
				'edges'           => [['from' => 'n1', 'to' => 'n2']],
				'limits'          => ['maxRuns' => 5],
			]
		);

		$this->assertSame('Intake of a case', $flow->getDescription());
		$this->assertSame('object.created', $flow->getTrigger());
		$this->assertSame('zaken', $flow->getTriggerRegister());
		$this->assertSame('0 * * * *', $flow->getCron());
		$this->assertSame('sync', $flow->getExecutionMode());
		$this->assertSame([['id' => 'n1']], $flow->getNodes());
		$this->assertSame([['from' => 'n1', 'to' => 'n2']], $flow->getEdges());
		$this->assertSame(['maxRuns' => 5], $flow->getLimits());
		$this->assertNotNull($flow->getUpdated());
	}

	/**
	 * An empty declaration clears the optional fields and runs asynchronously with an empty graph.
	 *
	 * @return void
	 */
	public function testApplyAnEmptyDeclaration(): void {
		$flow = new Flow();
		$flow->setDescription('old');
		(new DeclaredFlowFactory(logger: $this->logger))->applyDeclaration($flow, []);

		$this->assertNull($flow->getDescription());
		$this->assertNull($flow->getCron());
		$this->assertSame(Flow::MODE_ASYNC, $flow->getExecutionMode());
		$this->assertSame([], $flow->getNodes());
		$this->assertSame([], $flow->getEdges());
		$this->assertSame([], $flow->getLimits());
	}
}
