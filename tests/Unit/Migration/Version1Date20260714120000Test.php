<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260714120000;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The drop of the retired realtime-events table.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260714120000::class)]
class Version1Date20260714120000Test extends TestCase {

	public function testAnExistingTableIsDropped(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_realtime_events')->willReturn(true);
		$schema->expects($this->once())->method('dropTable')->with('openregister_realtime_events');

		$this->assertSame($schema, (new Version1Date20260714120000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}

	public function testAMissingTableIsLeft(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('dropTable');

		$this->assertSame($schema, (new Version1Date20260714120000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}
}
