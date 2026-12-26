<?php

/**
 * Direct tests for the temporal sweep's per-object refresh and per-schema sweep.
 *
 * TemporalObjectRefresher::refresh() and TemporalSchemaSweeper::sweep() were
 * only reached through TemporalCalculationSweepService. These tests call each
 * one by name, with the real CalculationRecomputer and LifecycleTerminals over
 * a stubbed evaluator, and pin when an object is rewritten, how the rewrite is
 * saved, and how failures and terminal cases are counted.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Db\MagicMapper\MagicTableRowReaderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluatorInterface;
use OCA\OpenRegister\Service\Calculation\CalculationPayloadBuilder;
use OCA\OpenRegister\Service\Calculation\EvaluationException;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\CalculationRecomputer;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\LifecycleTerminals;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\SweepTarget;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\TemporalObjectRefresher;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\TemporalSchemaSweeper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * refresh() and sweep() called by name.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(TemporalObjectRefresher::class)]
#[CoversClass(TemporalSchemaSweeper::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\TemporalSweep\CalculationRecomputer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\TemporalSweep\LifecycleTerminals::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\TemporalSweep\RecomputeRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\TemporalSweep\SweepTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleDeclarationForms::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class)]
#[UsesClass(EvaluationException::class)]
final class TemporalSweepDirectTest extends TestCase {

	/** @var ObjectOperationsInterface&\PHPUnit\Framework\MockObject\MockObject */
	private ObjectOperationsInterface $objects;

	/** @var LoggerInterface&\PHPUnit\Framework\MockObject\MockObject */
	private LoggerInterface $logger;

	/** @var array<string, mixed> The value the stubbed evaluator answers, by object uuid. */
	private array $computed = [];

	protected function setUp(): void {
		$this->objects  = $this->createMock(ObjectOperationsInterface::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
		$this->computed = [];
	}//end setUp()

	private function refresher(): TemporalObjectRefresher {
		$evaluator = $this->createMock(CalculationEvaluatorInterface::class);
		$evaluator->method('expressionUsesSequence')->willReturn(false);
		$evaluator->method('evaluate')->willReturnCallback(function (array $payload): mixed {
			$value = $this->computed[(string) ($payload['uuid'] ?? '')] ?? null;
			if ($value instanceof \Throwable) {
				throw $value;
			}

			return $value;
		});
		$payloads = $this->createMock(CalculationPayloadBuilder::class);
		$payloads->method('build')->willReturnCallback(
			static fn (ObjectEntity $object): array => (($object->getObject() ?? []) + ['uuid' => $object->getUuid()])
		);
		$payloads->method('unresolvedReferencesUsedBy')->willReturn([]);

		return new TemporalObjectRefresher(
			new CalculationRecomputer($evaluator, $payloads, $this->logger),
			$this->objects,
			$this->logger,
			new \OCA\OpenRegister\Service\Object\SchemaTypeConverter()
		);
	}//end refresher()

	private function target(?array $lifecycle = null): SweepTarget {
		$register = new Register();
		$register->setId(3);
		$register->setSlug('zaken');
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('zaak');
		$schema->setProperties(['status' => ['type' => 'string'], 'dagenOver' => ['type' => 'integer']]);
		if ($lifecycle !== null) {
			$schema->setConfiguration(['x-openregister-lifecycle' => $lifecycle]);
		}

		return new SweepTarget($register, $schema, ['dagenOver' => ['expression' => ['-' => [10, 2]]]]);
	}//end target()

	private function object(string $uuid, array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject($data);
		return $object;
	}//end object()

	public function testRefreshOfAnUnchangedValueWritesNothing(): void {
		$this->computed['z-1'] = 8;
		$this->objects->expects($this->never())->method('saveObject');

		$this->assertNull($this->refresher()->refresh($this->object('z-1', ['dagenOver' => 8.0]), $this->target()));
	}//end testRefreshOfAnUnchangedValueWritesNothing()

	public function testRefreshOfAChangedValueSavesTheObjectWithoutRbacOrMultitenancy(): void {
		$this->computed['z-1'] = 7;
		$target = $this->target();
		$call = [];
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			static function (array|ObjectEntity $object, ObjectSaveOptions $options, bool $_rbac, bool $_multitenancy) use (&$call): ObjectEntity {
				$call = [$object, $options, $_rbac, $_multitenancy];
				return new ObjectEntity();
			}
		);

		$counter = $this->refresher()->refresh($this->object('z-1', ['status' => 'open', 'dagenOver' => 8]), $target);

		[$object, $options, $rbac, $multitenancy] = $call;
		$this->assertSame(['id' => 'z-1', 'status' => 'open', 'dagenOver' => 8], $object);
		$this->assertSame('z-1', $options->uuid);
		$this->assertSame($target->register, $options->target->register);
		$this->assertSame($target->schema, $options->target->schema);
		$this->assertFalse($rbac);
		$this->assertFalse($multitenancy);
		$this->assertSame(TemporalObjectRefresher::REWRITTEN, $counter);
	}//end testRefreshOfAChangedValueSavesTheObjectWithoutRbacOrMultitenancy()

	public function testRefreshWhoseSaveFailsIsCountedAsAnErrorAndLogged(): void {
		$this->computed['z-1'] = 7;
		$this->objects->method('saveObject')->willThrowException(new RuntimeException('table locked'));
		$this->logger->expects($this->once())->method('warning')->with(
			$this->logicalAnd($this->stringContains('z-1'), $this->stringContains('table locked'))
		);

		$counter = $this->refresher()->refresh($this->object('z-1', ['dagenOver' => 8]), $this->target());

		$this->assertSame(TemporalObjectRefresher::FAILED, $counter);
	}//end testRefreshWhoseSaveFailsIsCountedAsAnErrorAndLogged()

	private function sweeper(): TemporalSchemaSweeper {
		return new TemporalSchemaSweeper(new LifecycleTerminals(), $this->refresher(), $this->logger);
	}//end sweeper()

	public function testSweepSkipsTerminalCasesAndCountsTheRest(): void {
		$this->computed = ['open-changed' => 1, 'open-same' => 8, 'closed' => 1];
		$target = $this->target(['field' => 'status', 'final' => ['afgesloten']]);
		$rows   = $this->createMock(MagicTableRowReaderInterface::class);
		$rows->expects($this->once())->method('findAllInRegisterSchemaTable')->with(
			$this->callback(static fn (RegisterSchema $table): bool => $table->register === $target->register && $table->schema === $target->schema)
		)->willReturn([
			$this->object('open-changed', ['status' => 'open', 'dagenOver' => 8]),
			$this->object('open-same', ['status' => 'open', 'dagenOver' => 8]),
			$this->object('closed', ['status' => 'afgesloten', 'dagenOver' => 8]),
		]);
		$saved = [];
		$this->objects->method('saveObject')->willReturnCallback(
			static function (array|ObjectEntity $object, ObjectSaveOptions $options) use (&$saved): ObjectEntity {
				$saved[] = $options->uuid;
				return new ObjectEntity();
			}
		);

		$counts = $this->sweeper()->sweep($target, $rows);

		$this->assertSame(['objectsEvaluated' => 2, TemporalObjectRefresher::REWRITTEN => 1], $counts);
		$this->assertSame(['open-changed'], $saved);
	}//end testSweepSkipsTerminalCasesAndCountsTheRest()

	public function testSweepWithoutALifecycleEvaluatesEveryObjectAndCountsFailures(): void {
		$this->computed = ['a' => 8, 'b' => new EvaluationException('bad'), 'c' => 1];
		$rows = $this->createMock(MagicTableRowReaderInterface::class);
		$rows->method('findAllInRegisterSchemaTable')->willReturn([
			$this->object('a', ['status' => 'afgesloten', 'dagenOver' => 8]),
			$this->object('b', ['dagenOver' => 8]),
			$this->object('c', ['dagenOver' => 8]),
		]);
		$this->objects->method('saveObject')->willThrowException(new RuntimeException('disk full'));

		$counts = $this->sweeper()->sweep($this->target(), $rows);

		$this->assertSame(['objectsEvaluated' => 3, TemporalObjectRefresher::FAILED => 1], $counts);
	}//end testSweepWithoutALifecycleEvaluatesEveryObjectAndCountsFailures()

	public function testSweepWhoseObjectsCannotBeReadReportsOneErrorAndLogsTheSchema(): void {
		$rows = $this->createMock(MagicTableRowReaderInterface::class);
		$rows->method('findAllInRegisterSchemaTable')->willThrowException(new RuntimeException('no table'));
		$this->objects->expects($this->never())->method('saveObject');
		$this->logger->expects($this->once())->method('warning')->with(
			$this->logicalAnd($this->stringContains('zaak'), $this->stringContains('no table'))
		);

		$this->assertSame([TemporalObjectRefresher::FAILED => 1], $this->sweeper()->sweep($this->target(), $rows));
	}//end testSweepWhoseObjectsCannotBeReadReportsOneErrorAndLogsTheSchema()

	public function testSweepOfAnEmptyTableCountsNothing(): void {
		$rows = $this->createMock(MagicTableRowReaderInterface::class);
		$rows->method('findAllInRegisterSchemaTable')->willReturn([]);

		$this->assertSame([], $this->sweeper()->sweep($this->target(['field' => 'status', 'final' => ['afgesloten']]), $rows));
	}//end testSweepOfAnEmptyTableCountsNothing()
	public function testSweepReadsTheTableInPagesUntilAShortPage(): void {
		$listings = [];
		$rows     = $this->createMock(MagicTableRowReaderInterface::class);
		$rows->expects($this->exactly(2))->method('findAllInRegisterSchemaTable')->willReturnCallback(
			function (RegisterSchema $_table, ListQuery $listing) use (&$listings): array {
				$listings[] = [$listing->limit, $listing->offset, $listing->sort];
				$size       = 50;
				if ($listing->offset === 0) {
					$size = TemporalSchemaSweeper::PAGE;
				}
				$page       = [];
				for ($i = 0; $i < $size; $i++) {
					$uuid                  = 'obj-' . ((int) $listing->offset + $i);
					$this->computed[$uuid] = 8;
					$page[]                = $this->object($uuid, ['dagenOver' => 8]);
				}

				return $page;
			}
		);
		$this->objects->expects($this->never())->method('saveObject');

		$counts = $this->sweeper()->sweep($this->target(), $rows);

		$this->assertSame(['objectsEvaluated' => TemporalSchemaSweeper::PAGE + 50], $counts);
		$this->assertSame(
			[
				[TemporalSchemaSweeper::PAGE, 0, ['@self.uuid' => 'ASC']],
				[TemporalSchemaSweeper::PAGE, TemporalSchemaSweeper::PAGE, ['@self.uuid' => 'ASC']],
			],
			$listings
		);
	}//end testSweepReadsTheTableInPagesUntilAShortPage()

	public function testSweepKeepsTheCountsOfEarlierPagesWhenALaterPageFails(): void {
		$rows = $this->createMock(MagicTableRowReaderInterface::class);
		$rows->method('findAllInRegisterSchemaTable')->willReturnCallback(
			function (RegisterSchema $_table, ListQuery $listing): array {
				if ($listing->offset !== 0) {
					throw new RuntimeException('connection lost');
				}

				$page = [];
				for ($i = 0; $i < TemporalSchemaSweeper::PAGE; $i++) {
					$this->computed['obj-' . $i] = 8;
					$page[] = $this->object('obj-' . $i, ['dagenOver' => 8]);
				}

				return $page;
			}
		);

		$counts = $this->sweeper()->sweep($this->target(), $rows);

		$this->assertSame(['objectsEvaluated' => TemporalSchemaSweeper::PAGE, TemporalObjectRefresher::FAILED => 1], $counts);
	}//end testSweepKeepsTheCountsOfEarlierPagesWhenALaterPageFails()
}//end class
