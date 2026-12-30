<?php

/**
 * SchemaReadTrace when tracing is on: the shutdown flush is registered, and
 * flushing appends the counts as one JSON line and empties them.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

use OCA\OpenRegister\Db\SchemaMapper\SchemaReadTrace;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaReadTrace::class)]
class SchemaReadTraceFlushTest extends TestCase {

	/**
	 * The trace file flush() appends to.
	 */
	private const TRACE_FILE = '/tmp/or-schema-reads.jsonl';

	/**
	 * Reset the static trace state so no other test inherits it.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		(new ReflectionProperty(SchemaReadTrace::class, 'perfCounts'))->setValue(null, []);
		(new ReflectionProperty(SchemaReadTrace::class, 'perfTrace'))->setValue(null, null);
		parent::tearDown();
	}//end tearDown()

	/**
	 * Run the private static flush().
	 *
	 * @return void
	 */
	private function flush(): void {
		(new ReflectionMethod(SchemaReadTrace::class, 'flush'))->invoke(null);
	}//end flush()

	/**
	 * With the setting on, a read is counted under its method and the setting is read once.
	 *
	 * @return void
	 */
	public function testEnabledTracingCountsReadsAndReadsTheSettingOnce(): void {
		(new ReflectionProperty(SchemaReadTrace::class, 'perfTrace'))->setValue(null, null);
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->once())->method('getValueString')
			->with('openregister', 'perf_trace_schema_reads', '')->willReturn('1');
		$trace = new SchemaReadTrace($config);

		$trace->record('find');
		$trace->record('find');

		$counts = (new ReflectionProperty(SchemaReadTrace::class, 'perfCounts'))->getValue();
		$this->assertCount(1, $counts);
		$this->assertStringStartsWith('find|', (string) array_key_first($counts));
		$this->assertSame(2, array_values($counts)[0]);
	}//end testEnabledTracingCountsReadsAndReadsTheSettingOnce()

	/**
	 * Flushing nothing writes nothing.
	 *
	 * @return void
	 */
	public function testFlushWithNoCountsWritesNothing(): void {
		clearstatcache();
		$before = (file_exists(self::TRACE_FILE) === true) ? filesize(self::TRACE_FILE) : null;

		$this->flush();

		clearstatcache();
		$after = (file_exists(self::TRACE_FILE) === true) ? filesize(self::TRACE_FILE) : null;
		$this->assertSame($before, $after);
	}//end testFlushWithNoCountsWritesNothing()

	/**
	 * Flushing appends the counts as one JSON line and empties them.
	 *
	 * @return void
	 */
	public function testFlushAppendsTheCountsAndEmptiesThem(): void {
		$counts = ['find|A->b' => 3];
		(new ReflectionProperty(SchemaReadTrace::class, 'perfCounts'))->setValue(null, $counts);
		clearstatcache();
		$existed = file_exists(self::TRACE_FILE);
		$offset = ($existed === true) ? (int) filesize(self::TRACE_FILE) : 0;

		$this->flush();

		$written = (string) file_get_contents(self::TRACE_FILE, false, null, $offset);
		if ($existed === true) {
			$handle = fopen(self::TRACE_FILE, 'r+');
			ftruncate($handle, $offset);
			fclose($handle);
		} else {
			unlink(self::TRACE_FILE);
		}

		$this->assertSame(json_encode($counts).PHP_EOL, $written);
		$this->assertSame([], (new ReflectionProperty(SchemaReadTrace::class, 'perfCounts'))->getValue());
	}//end testFlushAppendsTheCountsAndEmptiesThem()
}//end class
