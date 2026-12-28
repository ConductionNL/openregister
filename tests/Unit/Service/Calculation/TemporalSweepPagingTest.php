<?php

/**
 * Paged reads, the page budget and the resume cursor of the temporal sweep.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\MagicMapper\MagicTableRowReaderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluatorInterface;
use OCA\OpenRegister\Service\Calculation\CalculationPayloadBuilder;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\CalculationRecomputer;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\LifecycleTerminals;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\SweepPages;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\SweepRun;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\SweepTarget;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\TemporalObjectRefresher;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\TemporalSchemaSweeper;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\TemporalSweepCursor;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The sweep reads a table in pages, stops at its page budget and resumes from the cursor.
 *
 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(TemporalSchemaSweeper::class)]
#[CoversClass(SweepPages::class)]
#[CoversClass(SweepRun::class)]
#[CoversClass(TemporalSweepCursor::class)]
#[UsesClass(TemporalObjectRefresher::class)]
#[UsesClass(CalculationRecomputer::class)]
#[UsesClass(LifecycleTerminals::class)]
#[UsesClass(SweepTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\TemporalSweep\RecomputeRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleDeclarationForms::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(Register::class)]
#[UsesClass(RegisterSchema::class)]
#[UsesClass(Schema::class)]
#[UsesClass(ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class)]
final class TemporalSweepPagingTest extends TestCase {

	/**
	 * Stored app-config values of the in-memory cursor.
	 *
	 * @var array<string, string>
	 */
	private array $stored = [];

	private function sweeper(): TemporalSchemaSweeper {
		$evaluator = $this->createMock(CalculationEvaluatorInterface::class);
		$evaluator->method('expressionUsesSequence')->willReturn(false);
		$evaluator->method('evaluate')->willReturn(8);
		$payloads = $this->createMock(CalculationPayloadBuilder::class);
		$payloads->method('build')->willReturnCallback(static fn (ObjectEntity $object): array => ($object->getObject() ?? []));
		$payloads->method('unresolvedReferencesUsedBy')->willReturn([]);
		$logger = $this->createMock(LoggerInterface::class);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('saveObject');

		return new TemporalSchemaSweeper(
			new LifecycleTerminals(),
			new TemporalObjectRefresher(new CalculationRecomputer($evaluator, $payloads, $logger), $objects, $logger, new \OCA\OpenRegister\Service\Object\SchemaTypeConverter()),
			$logger
		);
	}//end sweeper()

	private function target(?array $lifecycle = null): SweepTarget {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('zaak');
		$schema->setProperties(['dagenOver' => ['type' => 'integer'], 'status' => ['type' => 'string'], 'toelichting' => ['type' => 'string']]);
		if ($lifecycle !== null) {
			$schema->setConfiguration(['x-openregister-lifecycle' => $lifecycle]);
		}

		return new SweepTarget($register, $schema, ['dagenOver' => ['expression' => ['-' => [10, 2]]]]);
	}//end target()

	/**
	 * A reader over a table of $total rows, recording every listing it is asked for.
	 *
	 * Each row carries 2 KB of text, so holding the whole table costs memory a page does not.
	 */
	private function table(int $total, array &$listings): MagicTableRowReaderInterface {
		$rows = $this->createMock(MagicTableRowReaderInterface::class);
		$rows->method('findAllInRegisterSchemaTable')->willReturnCallback(
			static function (RegisterSchema $table, ListQuery $listing) use ($total, &$listings): array {
				$listings[] = [$listing->limitOrNull(), $listing->offset];
				$from = (int) $listing->offset;
				$to   = min($total, ($from + ($listing->limitOrNull() ?? $total)));
				$page = [];
				for ($i = $from; $i < $to; $i++) {
					$object = new ObjectEntity();
					$object->setUuid('zaak-' . $i);
					$object->setObject(['dagenOver' => 8, 'toelichting' => str_repeat(chr(97 + ($i % 26)), 2048)]);
					$page[] = $object;
				}

				return $page;
			}
		);

		return $rows;
	}//end table()

	private function cursor(): TemporalSweepCursor {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->stored[$key] ?? $default)
		);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->stored[$key] = $value;
				return true;
			}
		);
		$config->method('deleteKey')->willReturnCallback(
			function (string $app, string $key): void {
				unset($this->stored[$key]);
			}
		);

		return new TemporalSweepCursor($config);
	}//end cursor()

	public function testATableIsReadInPagesUntilAShortPage(): void {
		$listings = [];

		$counts = $this->sweeper()->sweep($this->target(), $this->table(450, $listings));

		$this->assertSame([[200, 0], [200, 200], [200, 400]], $listings);
		$this->assertSame(450, $counts['objectsEvaluated']);
	}//end testATableIsReadInPagesUntilAShortPage()

	public function testTheSweepStopsAtItsPageBudgetAndSaysWhere(): void {
		$listings = [];
		$pages    = new SweepPages(pagesLeft: 2);
		$pages->start(offset: 0);

		$counts = $this->sweeper()->sweepFrom(new SweepRun($this->target(), $this->table(1000, $listings), $pages));

		$this->assertSame([[200, 0], [200, 200]], $listings);
		$this->assertSame(400, $counts['objectsEvaluated']);
		$this->assertFalse($pages->complete);
		$this->assertSame(400, $pages->offset);
	}//end testTheSweepStopsAtItsPageBudgetAndSaysWhere()

	public function testASweepStartsAtTheGivenOffset(): void {
		$listings = [];
		$pages    = new SweepPages(pagesLeft: 10);
		$pages->start(offset: 800);

		$counts = $this->sweeper()->sweepFrom(new SweepRun($this->target(), $this->table(1000, $listings), $pages));

		$this->assertSame([[200, 800], [200, 1000]], $listings);
		$this->assertSame(200, $counts['objectsEvaluated']);
		$this->assertTrue($pages->complete);
		$this->assertSame(1000, $pages->offset);
	}//end testASweepStartsAtTheGivenOffset()

	public function testAFailedPageIsCountedOnceAndEndsTheTable(): void {
		$rows = $this->createMock(MagicTableRowReaderInterface::class);
		$rows->method('findAllInRegisterSchemaTable')->willThrowException(new \RuntimeException('gone'));
		$pages = new SweepPages(pagesLeft: 10);
		$pages->start(offset: 0);

		$this->assertSame([TemporalObjectRefresher::FAILED => 1], $this->sweeper()->sweepFrom(new SweepRun($this->target(), $rows, $pages)));
		$this->assertTrue($pages->complete);
	}//end testAFailedPageIsCountedOnceAndEndsTheTable()

	/**
	 * Ten thousand rows of 2 KB: the paged sweep's peak stays near one page, not the table.
	 *
	 * The same rows read in one unbounded call (what the sweep did before) are the baseline.
	 * The reader is a plain class and every row is in a terminal state, because a PHPUnit
	 * mock keeps every call it answers and would hold all rows itself.
	 */
	public function testTenThousandRowsSweepWithFlatPeakMemory(): void {
		$table    = $this->plainTable(10000);
		$sweeper  = $this->sweeper();
		$target   = $this->target(['field' => 'status', 'final' => ['afgesloten']]);

		gc_collect_cycles();
		memory_reset_peak_usage();
		$base = memory_get_usage();
		$all  = $table->findAllInRegisterSchemaTable(new RegisterSchema($target->register, $target->schema), new ListQuery(limit: ListQuery::UNBOUNDED, offset: 0));
		$wholeTable = (memory_get_peak_usage() - $base);
		$this->assertCount(10000, $all);
		unset($all);
		gc_collect_cycles();

		$table->reads = 0;
		memory_reset_peak_usage();
		$base = memory_get_usage();
		$sweeper->sweep($target, $table);
		$paged = (memory_get_peak_usage() - $base);

		$this->assertSame(51, $table->reads);
		$this->assertLessThan(($wholeTable / 10), $paged, sprintf('paged peak %d bytes against %d bytes for the whole table', $paged, $wholeTable));
	}//end testTenThousandRowsSweepWithFlatPeakMemory()

	/**
	 * A table of $total closed rows of 2 KB each, read without recording the calls.
	 */
	private function plainTable(int $total): MagicTableRowReaderInterface {
		return new class ($total) implements MagicTableRowReaderInterface {

			public int $reads = 0;

			public function __construct(private readonly int $total) {
			}

			public function findInTable(RegisterSchema $table, MagicIdentifierFind $find, bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				throw new \RuntimeException('not used');
			}

			public function findAllInRegisterSchemaTable(RegisterSchema $table, ListQuery $listing = new ListQuery(limit: ListQuery::UNBOUNDED)): array {
				$this->reads++;
				$from = (int) $listing->offset;
				$to   = min($this->total, ($from + ($listing->limitOrNull() ?? $this->total)));
				$page = [];
				for ($i = $from; $i < $to; $i++) {
					$object = new ObjectEntity();
					$object->setUuid('zaak-' . $i);
					$object->setObject(['status' => 'afgesloten', 'toelichting' => str_repeat(chr(97 + ($i % 26)), 2048)]);
					$page[] = $object;
				}

				return $page;
			}

			public function findObjectsByUuidsInRegisterSchema(Register $register, Schema $schema, array $uuids, bool $includeDeleted = false): array {
				return [];
			}

			public function convertRowToObjectEntity(array $row, Register $_register, Schema $_schema): ?ObjectEntity {
				return null;
			}

			public function searchObjectsInRegisterSchemaTable(RegisterSchema $table, array $query): array {
				return [];
			}

			public function countObjectsInRegisterSchemaTable(array $query, Register $register, Schema $schema): int {
				return $this->total;
			}

			public function countObjectsOrFail(array $query, Register $register, Schema $schema): int {
				return $this->total;
			}

			public function getIgnoredFilters(): array {
				return [];
			}
		};
	}//end plainTable()

	public function testTheCursorRemembersTheSchemaAndOffsetAndIsClearedAtTheEnd(): void {
		$first = new Schema();
		$first->setId(4);
		$second = new Schema();
		$second->setId(9);
		$cursor = $this->cursor();

		$this->assertSame([0, 0], $cursor->position([$first, $second]));

		$cursor->stopAt($second, 10000);
		$this->assertSame('9:10000', $this->stored[TemporalSweepCursor::CONFIG_KEY]);
		$this->assertSame([1, 10000], $cursor->position([$first, $second]));

		$cursor->clear();
		$this->assertArrayNotHasKey(TemporalSweepCursor::CONFIG_KEY, $this->stored);
	}//end testTheCursorRemembersTheSchemaAndOffsetAndIsClearedAtTheEnd()

	public function testACursorOnASchemaThatIsGoneStartsOver(): void {
		$schema = new Schema();
		$schema->setId(4);
		$cursor = $this->cursor();
		$this->stored[TemporalSweepCursor::CONFIG_KEY] = '99:400';

		$this->assertSame([0, 0], $cursor->position([$schema]));

		$this->stored[TemporalSweepCursor::CONFIG_KEY] = 'not a cursor';
		$this->assertSame([0, 0], $cursor->position([$schema]));
	}//end testACursorOnASchemaThatIsGoneStartsOver()
}//end class
