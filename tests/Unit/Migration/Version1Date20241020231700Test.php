<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20241020231700;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The audit trail table and the objects' text_representation column.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20241020231700::class)]
class Version1Date20241020231700Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Every call on the audit trail table, as [method, arguments...], in order.
	 *
	 * @var list<list<mixed>>
	 */
	private array $calls = [];

	public function testTheAuditTrailTableIsCreatedWithItsColumnsKeyAndIndexesInOrder(): void {
		$objects = $this->createTableMock();
		$objects->method('hasColumn')->willReturn(true);
		$objects->expects($this->never())->method('addColumn');

		$this->change(auditTrailExists: false, objects: $objects);

		$columns = array_values(array_filter($this->calls, static fn (array $call): bool => $call[0] === 'addColumn'));
		$this->assertSame(
			['id', 'uuid', 'schema', 'regsiter', 'object', 'action', 'changed', 'user', 'user_name', 'session', 'request', 'ip_address', 'version', 'created'],
			array_column($columns, 1)
		);
		$this->assertSame(['addColumn', 'id', Types::INTEGER, ['autoincrement' => true, 'notnull' => true]], $columns[0]);
		$this->assertSame(['addColumn', 'action', Types::STRING, ['notnull' => true, 'default' => 'update']], $columns[5]);
		$this->assertSame(['addColumn', 'changed', Types::JSON, ['notnull' => true]], $columns[6]);
		$this->assertSame(['addColumn', 'created', Types::DATETIME, ['notnull' => true]], $columns[13]);
		$this->assertSame(
			[
				['setPrimaryKey', ['id']],
				['addIndex', ['user'], 'openregister_logs_user_index'],
				['addIndex', ['uuid'], 'openregister_logs_uuid_index'],
			],
			array_slice($this->calls, 14)
		);
	}

	public function testAnExistingAuditTrailTableIsLeftAloneAndTheTextColumnAdded(): void {
		$objects = $this->createTableMock();
		$objects->method('hasColumn')->with('text_representation')->willReturn(false);
		$objects->expects($this->once())->method('addColumn')
			->with('text_representation', Types::TEXT, ['notnull' => false]);

		$this->change(auditTrailExists: true, objects: $objects);

		$this->assertSame([], $this->calls);
	}

	/**
	 * Run the change on a schema where the audit trail table does or does not exist.
	 *
	 * @param bool       $auditTrailExists Whether openregister_audit_trails exists.
	 * @param MockObject $objects          The openregister_objects table.
	 *
	 * @return void
	 */
	private function change(bool $auditTrailExists, MockObject $objects): void {
		$trail = $this->createTableMock();
		// The arguments the migration passes; the mock adds the defaults of the rest.
		foreach (['addColumn' => 3, 'setPrimaryKey' => 1, 'addIndex' => 2] as $method => $arity) {
			$trail->method($method)->willReturnCallback(function (...$args) use ($method, $arity, $trail) {
				$this->calls[] = array_merge([$method], array_slice($args, 0, $arity));
				if ($method === 'addColumn') {
					return $this->createColumnMock();
				}

				return $trail;
			});
		}

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_audit_trails')->willReturn($auditTrailExists);
		$creates = $this->once();
		if ($auditTrailExists === true) {
			$creates = $this->never();
		}

		$schema->expects($creates)->method('createTable')->with('openregister_audit_trails')->willReturn($trail);
		$schema->method('getTable')->with('openregister_objects')->willReturn($objects);

		$this->assertSame($schema, (new Version1Date20241020231700())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}
}
