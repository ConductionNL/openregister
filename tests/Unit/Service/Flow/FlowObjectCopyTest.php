<?php

/**
 * Unit tests for FlowObjectCopy.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Flow\FlowCopyRun;
use OCA\OpenRegister\Service\Flow\FlowObjectCopy;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A dry run writes nothing, --apply writes one object per flow with its uuid and owner, a second run copies nothing.
 */
class FlowObjectCopyTest extends TestCase {
	/** @var FlowMapperInterface&MockObject */
	private FlowMapperInterface $flows;

	/** @var ObjectOperationsInterface&MockObject */
	private ObjectOperationsInterface $objects;

	private FlowObjectCopy $copy;

	protected function setUp(): void {
		$this->flows   = $this->createMock(originalClassName: FlowMapperInterface::class);
		$this->objects = $this->createMock(originalClassName: ObjectOperationsInterface::class);
		$this->copy    = new FlowObjectCopy(flows: $this->flows, objects: $this->objects);
	}

	private static function flow(string $uuid): Flow {
		$flow = new Flow();
		$flow->setUuid($uuid);
		$flow->setName('Flow '.$uuid);
		$flow->setNodes([['id' => 'n1']]);
		$flow->setOwner('anna');
		$flow->setOrganisation('org-1');
		return $flow;
	}

	public function testADryRunWritesNothing(): void {
		$this->objects->expects($this->never())->method('saveObject');
		$run = new FlowCopyRun(apply: false);

		$this->assertSame(expected: FlowObjectCopy::WOULD_COPY, actual: $this->copy->copy(flow: self::flow(uuid: 'f1'), run: $run));
		$this->assertFalse(condition: $run->has(uuid: 'f1'));
	}

	public function testApplyWritesTheObjectWithItsUuidOwnerAndOrganisation(): void {
		$this->objects->expects($this->once())->method('saveObject')
			->with(
				$this->callback(callback: static fn (array $data): bool => $data['name'] === 'Flow f1' && $data['nodes'] === [['id' => 'n1']]),
				$this->callback(
					callback: static fn (ObjectSaveOptions $options): bool => $options->uuid === 'f1'
						&& $options->target->register === FlowObjectCopy::REGISTER
						&& $options->target->schema === FlowObjectCopy::SCHEMA
						&& $options->actor->owner === 'anna'
						&& $options->actor->organisation === 'org-1'
						&& $options->policy->failIfExists === true
				),
				false,
				false
			)
			->willReturn(new ObjectEntity());
		$run = new FlowCopyRun(apply: true);

		$this->assertSame(expected: FlowObjectCopy::COPIED, actual: $this->copy->copy(flow: self::flow(uuid: 'f1'), run: $run));
		$this->assertTrue(condition: $run->has(uuid: 'f1'));
	}

	public function testAFlowThatHasItsObjectIsNotCopiedTwice(): void {
		$this->objects->expects($this->never())->method('saveObject');
		$run = new FlowCopyRun(apply: true, copied: ['f1']);

		$this->assertSame(expected: FlowObjectCopy::EXISTS, actual: $this->copy->copy(flow: self::flow(uuid: 'f1'), run: $run));
	}

	public function testARowWithoutUuidIsSkipped(): void {
		$this->objects->expects($this->never())->method('saveObject');
		$this->assertSame(expected: FlowObjectCopy::NO_UUID, actual: $this->copy->copy(flow: self::flow(uuid: ''), run: new FlowCopyRun(apply: true)));
	}

	public function testARunKnowsTheFlowObjectsReadUnscoped(): void {
		$object = new ObjectEntity();
		$object->setUuid('f1');
		$this->objects->expects($this->once())->method('searchObjectsBySlug')
			->with($this->anything(), ['_limit' => false], false, false)
			->willReturn([$object, 'not an object']);

		$run = $this->copy->startRun(apply: true);
		$this->assertTrue(condition: $run->apply);
		$this->assertTrue(condition: $run->has(uuid: 'f1'));
		$this->assertFalse(condition: $run->has(uuid: 'f2'));
	}

	public function testFlowsReadsEveryPage(): void {
		$full = array_map(static fn (int $i): Flow => self::flow(uuid: 'f'.$i), range(1, FlowObjectCopy::PAGE));
		$this->flows->expects($this->exactly(count: 2))->method('findAllFlows')
			->willReturnOnConsecutiveCalls($full, [self::flow(uuid: 'last')]);

		$this->assertCount(expectedCount: (FlowObjectCopy::PAGE + 1), haystack: $this->copy->flows());
	}
}
