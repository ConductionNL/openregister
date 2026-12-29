<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260322000000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The lifecycle and environment columns on organisations.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260322000000::class)]
class Version1Date20260322000000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testEveryMissingColumnIsAddedAndReportedInOrder(): void {
		$calls = [];
		$lines = [];
		$this->runChange(organisations: $this->table(columns: [], indexes: [], calls: $calls), lines: $lines);

		$status      = 'Tenant lifecycle status: provisioning, active, suspended, deprovisioning, archived';
		$environment = 'OTAP environment: development, test, acceptance, production';
		$this->assertSame(
			[
				['t', 'status', Types::STRING, ['notnull' => true, 'length' => 20, 'default' => 'active', 'comment' => $status]],
				['t', 'environment', Types::STRING, ['notnull' => true, 'length' => 20, 'default' => 'production', 'comment' => $environment]],
				['t', 'provisioned_at', Types::DATETIME, ['notnull' => false, 'default' => null, 'comment' => 'Timestamp when organisation was provisioned']],
				['t', 'suspended_at', Types::DATETIME, ['notnull' => false, 'default' => null, 'comment' => 'Timestamp when organisation was suspended']],
				[
					't',
					'deprovisioned_at',
					Types::DATETIME,
					['notnull' => false, 'default' => null, 'comment' => 'Timestamp when organisation deprovisioning started'],
				],
			],
			$calls
		);
		$this->assertSame(
			[
				"Added 'status' column to openregister_organisations",
				"Added 'environment' column to openregister_organisations",
				"Added 'provisioned_at' column to openregister_organisations",
				"Added 'suspended_at' column to openregister_organisations",
				"Added 'deprovisioned_at' column to openregister_organisations",
				'Table openregister_tenant_usage already exists, skipping',
			],
			$lines
		);
	}

	public function testExistingColumnsAreLeftAlone(): void {
		$calls = [];
		$lines = [];
		$this->runChange(
			organisations: $this->table(columns: ['status', 'provisioned_at', 'deprovisioned_at'], indexes: [], calls: $calls),
			lines: $lines
		);

		$this->assertSame(['environment', 'suspended_at'], array_column($calls, 1));
	}

	public function testAMissingOrganisationsTableIsReported(): void {
		$lines = [];
		$this->runChange(organisations: null, lines: $lines);

		$this->assertSame(
			['Table openregister_organisations does not exist, skipping', 'Table openregister_tenant_usage already exists, skipping'],
			$lines
		);
	}

	/**
	 * A table double with these columns and indexes that records what is added to it.
	 *
	 * @param list<string> $columns The columns it has.
	 * @param list<string> $indexes The indexes it has.
	 * @param list<array>  $calls   Receives one entry per addition.
	 * @param string       $label   Which table.
	 *
	 * @return mixed The double.
	 */
	private function table(array $columns, array $indexes, array &$calls, string $label = 't'): mixed {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $columns, true));
		$table->method('hasIndex')->willReturnCallback(static fn (string $name): bool => in_array($name, $indexes, true));
		$table->method('addColumn')->willReturnCallback(function (string $name, string $typeName, array $options = []) use (&$calls, $label) {
			$calls[] = [$label, $name, $typeName, $options];
			return $this->createColumnMock();
		});
		$table->method('addUniqueIndex')->willReturnCallback(static function (array $columnNames, string $indexName) use (&$calls, $label, $table) {
			$calls[] = [$label, 'unique ' . $indexName, $columnNames];
			return $table;
		});
		return $table;
	}

	/**
	 * An output double that collects its info lines.
	 *
	 * @param list<string> $lines Receives each info line.
	 *
	 * @return IOutput The double.
	 */
	private function collectingOutput(array &$lines): IOutput {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$lines): void {
			$lines[] = $message;
		});
		return $output;
	}


	/**
	 * Run the change with this organisations table and an existing tenant usage table.
	 *
	 * @param mixed        $organisations The organisations table double, or null.
	 * @param list<string> $lines         Receives the info lines.
	 *
	 * @return void
	 */
	private function runChange(mixed $organisations, array &$lines): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(
			static fn (string $name): bool => $name === 'openregister_tenant_usage' || ($name === 'openregister_organisations' && $organisations !== null)
		);
		$schema->method('getTable')->willReturnCallback(static fn (): mixed => $organisations);
		$schema->expects($this->never())->method('createTable');

		$this->assertSame($schema, (new Version1Date20260322000000())->changeSchema($this->collectingOutput(lines: $lines), static fn () => $schema, []));
	}
}
