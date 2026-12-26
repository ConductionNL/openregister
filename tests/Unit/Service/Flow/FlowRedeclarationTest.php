<?php

/**
 * Taking over the runAs declaration of a flow: the four scenarios of the story.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-runas-redeclare/specs/delegation-grants/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\DelegationGrant;
use OCA\OpenRegister\Service\Delegation\DelegationRequest;
use OCA\OpenRegister\Service\Delegation\DelegationService;
use OCA\OpenRegister\Service\Delegation\DelegationVerdict;
use OCA\OpenRegister\Service\Flow\FlowRedeclaration;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Service\Flow\FlowRedeclaration
 */
class FlowRedeclarationTest extends TestCase {

	/**
	 * Build the service with a delegation service that answers from the grants.
	 *
	 * @param array<string, bool>      $grants Which runAs accounts the caller may act as.
	 * @param FlowMapperInterface|null $mapper The mapper, a mock by default.
	 * @param LoggerInterface|null     $logger The logger, a mock by default.
	 *
	 * @return FlowRedeclaration The service.
	 */
	private function service(array $grants, ?FlowMapperInterface $mapper = null, ?LoggerInterface $logger = null): FlowRedeclaration {
		$delegation = $this->createMock(DelegationService::class);
		$delegation->method('verdictFor')->willReturnCallback(
			static function (DelegationRequest $request) use ($grants): DelegationVerdict {
				if (($grants[$request->actingAs] ?? false) === true) {
					return DelegationVerdict::granted(grant: new DelegationGrant());
				}

				return DelegationVerdict::refused(reason: DelegationVerdict::REASON_NONE, detail: 'No grant exists.');
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($delegation);

		return new FlowRedeclaration(
			mapper: ($mapper ?? $this->createMock(FlowMapperInterface::class)),
			container: $container,
			logger: ($logger ?? $this->createMock(LoggerInterface::class))
		);
	}

	/**
	 * A flow with one schedule trigger.
	 *
	 * @param string      $runAs      The account the trigger runs as.
	 * @param string|null $declaredBy Who declared it, null for nobody.
	 *
	 * @return Flow The flow.
	 */
	private function flow(string $runAs = 'admin', ?string $declaredBy = 'temp'): Flow {
		$config = ['runAs' => $runAs, 'cron' => '0 3 * * *'];
		if ($declaredBy !== null) {
			$config['runAsDeclaredBy'] = $declaredBy;
		}
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setNodes([['id' => 'start', 'type' => 'trigger.schedule', 'config' => $config]]);

		return $flow;
	}

	public function testCallerWithGrantTakesOverInPlaceAndAudits(): void {
		$mapper = $this->createMock(FlowMapperInterface::class);
		$mapper->expects($this->once())->method('update')->willReturnArgument(0);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			$this->stringContains('flow-1'),
			$this->callback(static fn (array $c): bool => $c['newDeclarer'] === 'alice' && $c['oldDeclarers'] === ['temp'])
		);
		$flow = $this->flow();

		$result = $this->service(grants: ['admin' => true], mapper: $mapper, logger: $logger)->redeclare(flow: $flow, caller: 'alice');

		$this->assertSame('ok', $result['status']);
		$this->assertSame('alice', $flow->getNodes()[0]['config']['runAsDeclaredBy']);
		$this->assertSame('admin', $flow->getNodes()[0]['config']['runAs']);
	}

	public function testRunAsUserDropsTheDeclaration(): void {
		$flow = $this->flow();

		$result = $this->service(grants: [])->redeclare(flow: $flow, caller: 'admin');

		$this->assertSame('ok', $result['status']);
		$this->assertArrayNotHasKey('runAsDeclaredBy', $flow->getNodes()[0]['config']);
	}

	public function testCallerWithoutGrantIsRefusedAndFlowIsUnchanged(): void {
		$mapper = $this->createMock(FlowMapperInterface::class);
		$mapper->expects($this->never())->method('update');
		$flow = $this->flow();

		$result = $this->service(grants: [], mapper: $mapper)->redeclare(flow: $flow, caller: 'bob');

		$this->assertSame('refused', $result['status']);
		$this->assertSame(DelegationVerdict::REASON_NONE, $result['reason']);
		$this->assertSame('temp', $flow->getNodes()[0]['config']['runAsDeclaredBy']);
	}

	public function testBulkAnswersPerFlow(): void {
		$service = $this->service(grants: ['admin' => true, 'other' => false]);
		$results = [
			$service->redeclare(flow: $this->flow(runAs: 'admin'), caller: 'alice')['status'],
			$service->redeclare(flow: $this->flow(runAs: 'admin'), caller: 'alice')['status'],
			$service->redeclare(flow: $this->flow(runAs: 'other'), caller: 'alice')['status'],
		];

		$this->assertSame(['ok', 'ok', 'refused'], $results);
	}

	public function testFlowWithoutRunAsHasNothingToRedeclare(): void {
		$flow = new Flow();
		$flow->setNodes([['id' => 'start', 'type' => 'trigger.manual', 'config' => []]]);

		$result = $this->service(grants: [])->redeclare(flow: $flow, caller: 'alice');

		$this->assertSame('refused', $result['status']);
		$this->assertSame(FlowRedeclaration::REASON_NOTHING_TO_DECLARE, $result['reason']);
	}
}
