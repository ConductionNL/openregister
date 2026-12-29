<?php

/**
 * The flow run active-runs index: added once on (organisation, status, id), left alone when present.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260730120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Version1Date20260730120000::class)]
class Version1Date20260730120000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testTheIndexIsAddedAndExplained(): void {
		$table = $this->createTableMock();
		$table->method('hasIndex')->with('or_flowrun_org_status_idx')->willReturn(false);
		$table->expects($this->once())->method('addIndex')->with(['organisation', 'status', 'id'], 'or_flowrun_org_status_idx');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')
			->with($this->stringStartsWith('Added or_flowrun_org_status_idx on openregister_flow_runs(organisation, status, id): '));

		$schema = $this->schemaWith(table: $table);
		$this->assertSame($schema, (new Version1Date20260730120000())->changeSchema($output, static fn () => $schema, []));
	}

	public function testAPresentIndexIsLeftAlone(): void {
		$table = $this->createTableMock();
		$table->method('hasIndex')->with('or_flowrun_org_status_idx')->willReturn(true);
		$table->expects($this->never())->method('addIndex');

		$schema = $this->schemaWith(table: $table);
		$this->assertSame($schema, (new Version1Date20260730120000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}

	public function testAMissingTableIsLeftAlone(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_flow_runs')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, (new Version1Date20260730120000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}

	private function schemaWith($table): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_flow_runs')->willReturn(true);
		$schema->method('getTable')->with('openregister_flow_runs')->willReturn($table);
		return $schema;
	}
}
