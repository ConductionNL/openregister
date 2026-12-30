<?php

/**
 * MagicMapper's statistics front and its table memos.
 *
 * The statistics calls are answered by the statistics handler with the arguments unchanged;
 * the size distribution chart is an empty series (magic tables keep no size per object); and
 * invalidating the table memos clears all three of them, the statistics handler's own list
 * included, so a table created later in the request is counted.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicRequestMemo;
use OCA\OpenRegister\Db\MagicMapper\MagicStatisticsHandler;
use OCA\OpenRegister\Db\MagicMapper\StatisticsScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
final class MagicMapperStatisticsFrontDirectTest extends TestCase {

	/**
	 * The mapper under test, built without its constructor.
	 *
	 * @var MagicMapper
	 */
	private MagicMapper $mapper;

	/**
	 * The statistics handler double.
	 *
	 * @var MagicStatisticsHandler&MockObject
	 */
	private MagicStatisticsHandler&MockObject $statistics;

	/**
	 * A mapper with a statistics handler double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->mapper = (new ReflectionClass(MagicMapper::class))->newInstanceWithoutConstructor();
		$this->statistics = $this->createMock(MagicStatisticsHandler::class);
		$this->set(name: 'statisticsHandler', value: $this->statistics);
	}//end setUp()

	/**
	 * Set a private property of the mapper.
	 *
	 * @param string $name The property.
	 * @param mixed $value The value.
	 *
	 * @return void
	 */
	private function set(string $name, mixed $value): void {
		if (property_exists(MagicRequestMemo::class, $name) === true) {
			$this->memo()->$name = $value;
			return;
		}

		(new ReflectionProperty(MagicMapper::class, $name))->setValue($this->mapper, $value);
	}//end set()

	/**
	 * Read a private property of the mapper.
	 *
	 * @param string $name The property.
	 *
	 * @return mixed The value.
	 */
	private function get(string $name): mixed {
		if (property_exists(MagicRequestMemo::class, $name) === true) {
			return $this->memo()->$name;
		}

		return (new ReflectionProperty(MagicMapper::class, $name))->getValue($this->mapper);
	}//end get()

	/**
	 * The mapper's request-scoped memos.
	 *
	 * @return MagicRequestMemo
	 */
	private function memo(): MagicRequestMemo {
		return (new \ReflectionMethod(MagicMapper::class, 'requestMemo'))->invoke($this->mapper);
	}//end memo()

	/**
	 * The statistics calls reach the handler with their arguments and return its answer.
	 *
	 * @return void
	 */
	public function testStatisticsCallsAreAnsweredByTheHandler(): void {
		$scope = new StatisticsScope();
		$this->statistics->expects($this->once())->method('getStatistics')->with($scope)->willReturn(['total' => 4]);
		$this->statistics->expects($this->once())->method('getStatisticsGroupedBySchema')->with([2, 5])
			->willReturn([2 => ['total' => 1, 'size' => 0]]);
		$this->statistics->expects($this->once())->method('getRegisterChartData')->with(1, 2)
			->willReturn(['labels' => ['R'], 'series' => [3]]);
		$this->statistics->expects($this->once())->method('getSchemaChartData')->with(null, 7)
			->willReturn(['labels' => ['S'], 'series' => [9]]);
		$this->statistics->expects($this->once())->method('rememberPairCounts')
			->willReturnCallback(static fn (callable $work): mixed => $work());

		$this->assertSame(['total' => 4], $this->mapper->getStatistics($scope));
		$this->assertSame([2 => ['total' => 1, 'size' => 0]], $this->mapper->getStatisticsGroupedBySchema([2, 5]));
		$this->assertSame(['labels' => ['R'], 'series' => [3]], $this->mapper->getRegisterChartData(1, 2));
		$this->assertSame(['labels' => ['S'], 'series' => [9]], $this->mapper->getSchemaChartData(schemaId: 7));
		$this->assertSame('counted', $this->mapper->rememberPairCounts(static fn (): string => 'counted'));
	}//end testStatisticsCallsAreAnsweredByTheHandler()

	/**
	 * The size distribution chart is an empty series, whatever the filter.
	 *
	 * @return void
	 */
	public function testSizeDistributionIsEmpty(): void {
		$this->assertSame(['labels' => [], 'series' => []], $this->mapper->getSizeDistributionChartData());
		$this->assertSame(['labels' => [], 'series' => []], $this->mapper->getSizeDistributionChartData(1, 2));
	}//end testSizeDistributionIsEmpty()

	/**
	 * Invalidating clears the existence memo, the listing mark, the live table list and the handler's list.
	 *
	 * @return void
	 */
	public function testInvalidateTableMemosClearsAllThree(): void {
		$this->set(name: 'tableExists', value: ['oc_openregister_table_1_2' => true]);
		$this->set(name: 'listedTablesMarked', value: 5);
		$this->set(name: 'liveMagicTables', value: ['oc_openregister_table_1_2']);
		$this->statistics->expects($this->once())->method('forgetMagicTableList');

		$this->mapper->invalidateTableMemos();

		$this->assertSame([], $this->get('tableExists'));
		$this->assertSame(-1, $this->get('listedTablesMarked'));
		$this->assertNull($this->get('liveMagicTables'));
	}//end testInvalidateTableMemosClearsAllThree()

	/**
	 * Without a statistics handler the memos are still cleared.
	 *
	 * @return void
	 */
	public function testInvalidateTableMemosWithoutAStatisticsHandler(): void {
		$this->set(name: 'statisticsHandler', value: null);
		$this->set(name: 'tableExists', value: ['t' => false]);

		$this->mapper->invalidateTableMemos();

		$this->assertSame([], $this->get('tableExists'));
	}//end testInvalidateTableMemosWithoutAStatisticsHandler()
}//end class
