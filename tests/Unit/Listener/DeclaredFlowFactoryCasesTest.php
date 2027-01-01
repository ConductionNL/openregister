<?php

/**
 * Direct tests for DeclaredFlowFactory: the flow row a schema's declared flow becomes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Listener;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Listener\DeclaredFlowFactory;
use OCA\OpenRegister\Listener\DeclaredFlowRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The name check, the inert new flow and its organisation, and the declaration copied onto a flow.
 */
#[CoversClass(\OCA\OpenRegister\Listener\DeclaredFlowFactory::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Listener\DeclaredFlowRun::class)]
final class DeclaredFlowFactoryCasesTest extends TestCase {

	/**
	 * The run for app `zaakiq`, flow `intake`, schema `zaak`.
	 *
	 * @return DeclaredFlowRun
	 */
	private static function intakeRun(): DeclaredFlowRun {
		$run = new DeclaredFlowRun();
		$run->app = 'zaakiq';
		$run->name = 'intake';
		$run->schemaSlug = 'zaak';

		return $run;
	}//end intakeRun()

	/**
	 * A container whose tenancy answers the given organisation, or throws.
	 *
	 * @param string|null           $organisation The organisation for a new entity.
	 * @param RuntimeException|null $failure      Thrown instead, when given.
	 *
	 * @return ContainerInterface
	 */
	private function container(?string $organisation, ?RuntimeException $failure=null): ContainerInterface {
		$tenancy = $this->createMock(TenancyInterface::class);
		if ($failure !== null) {
			$tenancy->method('getOrganisationForNewEntity')->willThrowException($failure);
		} else {
			$tenancy->method('getOrganisationForNewEntity')->willReturn($organisation);
		}

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(TenancyInterface::class)->willReturn($tenancy);

		return $container;
	}//end container()

	/**
	 * The declared name is trimmed; a blank or missing name is refused.
	 *
	 * @return void
	 */
	public function testTheNameIsTrimmedAndRequired(): void {
		$factory = new DeclaredFlowFactory(logger: $this->createMock(LoggerInterface::class));

		$this->assertSame('intake', $factory->declaredName(declaration: ['name' => '  intake ']));
		foreach ([[], ['name' => '   ']] as $declaration) {
			try {
				$factory->declaredName(declaration: $declaration);
				$this->fail('A declared flow without a name was accepted.');
			} catch (InvalidArgumentException $refused) {
				$this->assertSame('a declared flow needs a name', $refused->getMessage());
			}
		}
	}//end testTheNameIsTrimmedAndRequired()

	/**
	 * A new flow carries the run's app, name and schema, a v4 uuid and a creation date, is disabled and ownerless,
	 * and belongs to the organisation a new entity gets.
	 *
	 * @return void
	 */
	public function testANewFlowIsInertAndBelongsToTheNewEntityOrganisation(): void {
		$factory = new DeclaredFlowFactory(logger: $this->createMock(LoggerInterface::class), container: $this->container(organisation: 'org-default'));

		$flow = $factory->newFlow(run: self::intakeRun());

		$this->assertSame(['zaakiq', 'intake', 'zaak'], [$flow->getApp(), $flow->getName(), $flow->getTriggerSchema()]);
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', (string)$flow->getUuid());
		$this->assertNotNull($flow->getCreated());
		$this->assertFalse($flow->getEnabled());
		$this->assertNull($flow->getOwner());
		$this->assertSame('org-default', $flow->getOrganisation());
		$this->assertNotSame($flow->getUuid(), $factory->newFlow(run: self::intakeRun())->getUuid());
	}//end testANewFlowIsInertAndBelongsToTheNewEntityOrganisation()

	/**
	 * Without a container, or with an empty organisation, the flow has none, and nothing is logged.
	 *
	 * @return void
	 */
	public function testNoContainerOrNoOrganisationLeavesItUnset(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->assertNull((new DeclaredFlowFactory(logger: $logger))->newFlow(run: self::intakeRun())->getOrganisation());
		$empty = new DeclaredFlowFactory(logger: $logger, container: $this->container(organisation: ''));
		$this->assertNull($empty->newFlow(run: self::intakeRun())->getOrganisation());
	}//end testNoContainerOrNoOrganisationLeavesItUnset()

	/**
	 * A tenancy that fails is a warning, and the flow is still made, without an organisation.
	 *
	 * @return void
	 */
	public function testAFailingTenancyIsAWarningAndTheFlowIsStillMade(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			message: $this->logicalAnd($this->stringContains('Could not resolve an organisation for a declared flow'), $this->stringEndsWith('no session'))
		);
		$factory = new DeclaredFlowFactory(logger: $logger, container: $this->container(organisation: null, failure: new RuntimeException('no session')));

		$flow = $factory->newFlow(run: self::intakeRun());

		$this->assertNull($flow->getOrganisation());
		$this->assertSame('intake', $flow->getName());
	}//end testAFailingTenancyIsAWarningAndTheFlowIsStillMade()

	/**
	 * The declaration's trigger, schedule, mode, graph and limits are copied onto the flow, and the flow is stamped.
	 *
	 * @return void
	 */
	public function testTheDeclarationIsCopiedOntoTheFlow(): void {
		$flow = new Flow();
		$nodes = [['id' => 'n1', 'type' => 'openregister.log']];
		$edges = [['from' => 'n1', 'to' => 'n2']];

		(new DeclaredFlowFactory(logger: $this->createMock(LoggerInterface::class)))->applyDeclaration(
			flow: $flow,
			declaration: [
				'description'     => 'Neemt een nieuwe zaak in',
				'trigger'         => 'object.created',
				'triggerRegister' => 'zaken',
				'cron'            => '0 6 * * *',
				'executionMode'   => Flow::MODE_SYNC,
				'nodes'           => $nodes,
				'edges'           => $edges,
				'limits'          => ['maxSteps' => 20],
			]
		);

		$this->assertSame(
			['Neemt een nieuwe zaak in', 'object.created', 'zaken', '0 6 * * *', Flow::MODE_SYNC, $nodes, $edges, ['maxSteps' => 20]],
			[
				$flow->getDescription(), $flow->getTrigger(), $flow->getTriggerRegister(), $flow->getCron(),
				$flow->getExecutionMode(), $flow->getNodes(), $flow->getEdges(), $flow->getLimits(),
			]
		);
		$this->assertNotNull($flow->getUpdated());
	}//end testTheDeclarationIsCopiedOntoTheFlow()

	/**
	 * A bare declaration clears the optional fields and gives an async flow with an empty graph and no limits.
	 *
	 * @return void
	 */
	public function testABareDeclarationGivesTheDefaults(): void {
		$flow = new Flow();
		$flow->setDescription('oud');
		$flow->setCron('* * * * *');

		(new DeclaredFlowFactory(logger: $this->createMock(LoggerInterface::class)))->applyDeclaration(flow: $flow, declaration: ['name' => 'intake']);

		$this->assertSame(
			[null, null, null, null, Flow::MODE_ASYNC, [], [], []],
			[
				$flow->getDescription(), $flow->getTrigger(), $flow->getTriggerRegister(), $flow->getCron(),
				$flow->getExecutionMode(), $flow->getNodes(), $flow->getEdges(), $flow->getLimits(),
			]
		);
	}//end testABareDeclarationGivesTheDefaults()
}//end class
