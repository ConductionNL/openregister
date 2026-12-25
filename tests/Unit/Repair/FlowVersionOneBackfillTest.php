<?php

/**
 * FlowVersionOneBackfill publishes version 1 of a flow that predates versioning, once, and pins its live runs.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Db\FlowVersionMapperInterface;
use OCA\OpenRegister\Repair\FlowVersionOneBackfill;
use OCA\OpenRegister\Service\Flow\FlowDefinitionPinInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

#[CoversClass(FlowVersionOneBackfill::class)]
#[UsesClass(Flow::class)]
#[UsesClass(FlowVersion::class)]
class FlowVersionOneBackfillTest extends TestCase {

	private FlowVersionMapperInterface&MockObject $versions;

	private FlowMapperInterface&MockObject $flows;

	private FlowRunMapperInterface&MockObject $runs;

	private FlowDefinitionPinInterface&MockObject $pins;

	private function backfill(): FlowVersionOneBackfill {
		$this->versions = $this->createMock(FlowVersionMapperInterface::class);
		$this->flows = $this->createMock(FlowMapperInterface::class);
		$this->runs = $this->createMock(FlowRunMapperInterface::class);
		$this->pins = $this->createMock(FlowDefinitionPinInterface::class);
		$services = [
			FlowVersionMapperInterface::class => $this->versions,
			FlowMapperInterface::class => $this->flows,
			FlowRunMapperInterface::class => $this->runs,
			FlowDefinitionPinInterface::class => $this->pins,
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): object => $services[$id]);

		return new FlowVersionOneBackfill($container);
	}

	private function flow(): Flow {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setNodes([['id' => 'a']]);
		$flow->setEdges([]);
		$flow->setOwner('anna');
		$flow->setOrganisation('org-1');
		$flow->setEnabled(true);

		return $flow;
	}

	public function testAnUnversionedFlowIsPublishedAsVersionOneAndItsLiveRunsArePinned(): void {
		$backfill = $this->backfill();
		$flow = $this->flow();
		$this->versions->method('highestVersion')->with('flow-1')->willReturn(0);
		$this->pins->expects($this->once())->method('pin')->with(
			$this->callback(static fn (array $graph): bool => $graph['nodes'] === [['id' => 'a']] && $graph['edges'] === [] && $graph['limits'] === [] && $graph['executionMode'] === Flow::MODE_ASYNC),
			'flow-1'
		)->willReturn('hash-abc');
		$this->versions->expects($this->once())->method('insert')->with(
			$this->callback(
				static fn (FlowVersion $v): bool => $v->getFlowUuid() === 'flow-1' && $v->getVersion() === 1 && $v->getStatus() === FlowVersion::STATUS_PUBLISHED
					&& $v->getDefinitionHash() === 'hash-abc' && $v->getOwner() === 'anna' && $v->getOrganisation() === 'org-1' && $v->getPublishedAt() !== null
			)
		);
		$this->flows->expects($this->once())->method('update')->with($flow);
		$this->runs->expects($this->once())->method('pinUnversionedActive')->with('flow-1', 1)->willReturn(4);

		$result = $backfill->backfill($flow);

		$this->assertSame(['published' => true, 'pinned' => 4], $result);
		$this->assertSame(1, $flow->getVersion());
		$this->assertSame(FlowVersion::STATUS_PUBLISHED, $flow->getLifecycleStatus());
	}

	public function testAFlowThatAlreadyHasAnyVersionIsLeftAloneEvenAsADraft(): void {
		$backfill = $this->backfill();
		$flow = $this->flow();
		$this->versions->method('highestVersion')->willReturn(2);
		$this->versions->expects($this->never())->method('insert');
		$this->flows->expects($this->never())->method('update');
		$this->runs->expects($this->never())->method('pinUnversionedActive');

		$this->assertSame(['published' => false, 'pinned' => 0], $backfill->backfill($flow));
		$this->assertNotSame(FlowVersion::STATUS_PUBLISHED, $flow->getLifecycleStatus(), 'a draft stays a draft');
	}

	public function testADisabledFlowStaysADraft(): void {
		$backfill = $this->backfill();
		$flow = $this->flow();
		$flow->setEnabled(false);
		$this->versions->method('highestVersion')->willReturn(0);
		$this->pins->expects($this->never())->method('pin');
		$this->versions->expects($this->never())->method('insert');
		$this->flows->expects($this->never())->method('update');
		$this->runs->expects($this->never())->method('pinUnversionedActive');

		$this->assertSame(['published' => false, 'pinned' => 0], $backfill->backfill($flow));
		$this->assertNotSame(FlowVersion::STATUS_PUBLISHED, $flow->getLifecycleStatus());
	}

	public function testADefinitionThatCannotBeStoredPublishesNothing(): void {
		$backfill = $this->backfill();
		$this->versions->method('highestVersion')->willReturn(0);
		$this->pins->method('pin')->willReturn(null);
		$this->versions->expects($this->never())->method('insert');
		$this->flows->expects($this->never())->method('update');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('the definition could not be stored');

		$backfill->backfill($this->flow());
	}
}
