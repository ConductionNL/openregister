<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251216000000;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The drop of the retired authorization-exceptions table.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251216000000::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class Version1Date20251216000000Test extends TestCase {

	public function testAnExistingTableIsDroppedAndReported(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_authorization_exceptions')->willReturn(true);
		$schema->expects($this->once())->method('dropTable')->with('openregister_authorization_exceptions');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Dropped openregister_authorization_exceptions table');

		$this->assertSame($schema, (new Version1Date20251216000000())->changeSchema($output, static fn () => $schema, []));
	}

	public function testAMissingTableIsLeftQuietly(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('dropTable');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');

		$this->assertSame($schema, (new Version1Date20251216000000())->changeSchema($output, static fn () => $schema, []));
	}
}
