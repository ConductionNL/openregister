<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Aggregation\ThresholdRun;
use OCA\OpenRegister\Search\Service\Aggregation\ThresholdValueReader;
use OCA\OpenRegister\Service\Aggregation\AggregationRunnerInterface;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
class ThresholdValueReaderTest extends TestCase {

	private function run_(mixed $value): int|float|null {
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->method('run')->willReturn(['value' => $value]);
		$schema = $this->createMock(Schema::class);
		$object = $this->createMock(ObjectEntity::class);

		return (new ThresholdValueReader(aggregationRunner: $runner))->read(
			run: new ThresholdRun(schema: $schema, object: $object, notificationName: 'n'),
			aggregationName: 'total'
		);
	}

	public function testReturnsNumericValues(): void {
		$this->assertSame(5, $this->run_(5));
		$this->assertSame(2.5, $this->run_(2.5));
	}

	public function testReturnsNullForNonNumericValue(): void {
		$this->assertNull($this->run_('5'));
		$this->assertNull($this->run_(null));
	}
}
