<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/dashboard-orphan-walk-reads-schemas-once/tasks.md#task-1.1
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\WebhookLogMapper;
use OCA\OpenRegister\Search\Service\DashboardMappers;
use OCA\OpenRegister\Search\Service\DashboardService;
use OCA\OpenRegister\Search\Service\DashboardSizes;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The orphaned-items walk finds every register's schemas one by one; they are
 * loaded in one query first, and a failed bulk read leaves each to its own read.
 */
class DashboardServiceOrphanWalkPreloadTest extends TestCase {

	/**
	 * Calls made to the schema mapper, in order.
	 *
	 * @var array<int, string>
	 */
	private array $calls = [];

	public function testTheOrphanWalkLoadsEveryLinkedSchemaInOneQueryFirst(): void {
		$entries = $this->service(preloadFails: false)->getDashboardTotals(registerId: 5);

		$this->assertSame(['totals', 'orphaned'], array_column($entries, 'id'));
		$this->assertSame('preload:9,10,11', $this->calls[0], 'one bulk read of the linked numeric ids, each once');
		$this->assertSame(['find:9', 'find:10', 'find:9', 'find:11'], array_slice($this->calls, 1), 'the walk then finds them as before');
	}

	public function testAFailedBulkReadLeavesEachSchemaToItsOwnRead(): void {
		$entries = $this->service(preloadFails: true)->getDashboardTotals(registerId: 5);

		$this->assertSame(['totals', 'orphaned'], array_column($entries, 'id'));
		$this->assertSame(['preload:9,10,11', 'find:9', 'find:10', 'find:9', 'find:11'], $this->calls);
	}

	private function service(bool $preloadFails): DashboardService {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('preloadUnfiltered')->willReturnCallback(function (array $ids) use ($preloadFails): void {
			$this->calls[] = 'preload:' . implode(',', $ids);
			if ($preloadFails === true) {
				throw new RuntimeException('bulk read failed');
			}
		});
		$schemas->method('find')->willReturnCallback(function (int|string $id): Schema {
			$this->calls[] = 'find:' . $id;
			$schema = new Schema();
			$schema->setId((int) $id);
			return $schema;
		});

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('findAll')->willReturn([$this->register(id: 5, schemas: [9, 10, 'x']), $this->register(id: 6, schemas: ['9', 11])]);
		$registers->method('getSchemasOfRegister')->willReturnCallback(
			static function (Register $register) use ($schemas): array {
				$found = [];
				foreach ($register->getSchemas() as $id) {
					if (is_numeric($id) === true) {
						$found[] = $schemas->find((int) $id);
					}
				}

				return $found;
			}
		);

		$tables = $this->createMock(MagicMapper::class);
		$tables->method('rememberPairCounts')->willReturnCallback(static fn (callable $work): mixed => $work());
		$tables->method('getStatistics')->willReturn(['total' => 0, 'size' => 0, 'invalid' => 0, 'deleted' => 0, 'locked' => 0]);
		$audit = $this->createMock(AuditTrailMapperInterface::class);
		$audit->method('statisticsTotals')->willReturn(['total' => 0, 'size' => 0]);

		return new DashboardService(
			new DashboardMappers(
				new SchemaCatalog(registers: $registers, schemas: $schemas, tables: $tables),
				$audit,
				$this->createMock(WebhookLogMapper::class)
			),
			$this->createMock(DashboardSizes::class),
			$this->createMock(LoggerInterface::class)
		);
	}

	private function register(int $id, array $schemas): Register {
		$register = new Register();
		$register->setId($id);
		$ref = new \ReflectionProperty($register, 'schemas');
		$ref->setValue($register, $schemas);
		return $register;
	}
}//end class
