<?php

declare(strict_types=1);

/**
 * GetObject single-read golden (characterisation) test
 *
 * Pins, on the code as it stood before the D06 complexity refactor, where a
 * single read goes (an object source or the magic table), with which
 * arguments, whether it is registered on the audit trail, and what a missing
 * object source answers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\ObjectSource\SourcedTable;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadHistoryInterface;
use OCA\OpenRegister\Service\Object\GetObject;
use OCA\OpenRegister\Service\Object\ObjectFindRequest;
use OCA\OpenRegister\Service\Object\ReadScope;
use OCA\OpenRegister\Service\Object\GetObjectSources;
use OCA\OpenRegister\Service\Object\ObjectReadChecks;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceProvider;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Golden routes of GetObject::find() and GetObject::findSilent().
 */
class GetObjectFindGoldenTest extends TestCase {
	/** @var list<array> Every call made to the mapper, the provider or the read history. */
	private array $calls = [];

	/** @var bool Whether the read history answers with an audit row. */
	private bool $auditRow = true;

	/**
	 * Build a GetObject over doubles that record every call.
	 *
	 * @return GetObject
	 */
	private function getObject(): GetObject {
		$mapper = $this->createMock(MagicMapper::class);
		$mapper->method('find')->willReturnCallback(
			function (...$args): ObjectEntity {
				$this->calls[] = ['table', $args[0], $args[1]?->getId(), $args[2]?->getId(), $args[3], $args[4], $args[5]];
				$row = new ObjectEntity();
				$row->setUuid('t-1');
				$row->setObject(['a' => 1]);
				return $row;
			}
		);

		$readHistory = $this->createMock(ReadHistoryInterface::class);
		$readHistory->method('registerAuditRead')->willReturnCallback(
			function (ObjectEntity $object): ?AuditTrail {
				$this->calls[] = ['audit', $object->getUuid(), true];
				if ($this->auditRow === false) {
					return null;
				}

				$log = new AuditTrail();
				$log->setAction('read');
				return $log;
			}
		);

		$calls = &$this->calls;
		$provider = static function (bool $enabled) use (&$calls): object {
			return new class($enabled, $calls) implements ObjectSourceProvider {
				public function __construct(private bool $enabled, private array &$calls) {
				}

				public function getId(): string {
					return 'live';
				}

				public function find(SourcedTable $source, string $id): ?ObjectEntity {
					$register = $source->table->register;
					$schema   = $source->table->schema;
					$config   = $source->config;
					$this->calls[] = ['source', $register->getId(), $schema->getId(), $id, $config];
					if ($id === 'missing') {
						return null;
					}

					$row = new ObjectEntity();
					$row->setUuid('v-' . $id);
					return $row;
				}

				public function count(SourcedTable $source, array $query = []): int {
					return 0;
				}

				public function isEnabled(): bool {
					return $this->enabled;
				}

				public function findAll(SourcedTable $source, array $query = []): array {
					return [];
				}
			};
		};
		$registry = $this->createMock(ObjectSourceRegistry::class);
		$registry->method('get')->willReturnCallback(
			static fn (string $name): ?object => match ($name) {
				'live' => $provider(true),
				'off' => $provider(false),
				default => null,
			}
		);

		return new GetObject(
			objectMapper: $mapper,
			audit: new \OCA\OpenRegister\Service\Object\GetObjectReadAudit(
				auditTrailMapper: $this->createMock(AuditTrailMapperInterface::class),
				readHistory: $readHistory
			),
			sources: new GetObjectSources(objectSourceRegistry: $registry, logger: new NullLogger())
		);
	}//end getObject()

	/**
	 * A schema, optionally served from an object source.
	 *
	 * @param array|null $source The object-source declaration.
	 *
	 * @return Schema
	 */
	private static function schema(?array $source): Schema {
		$schema = new Schema();
		$schema->setId(4);
		$schema->setSlug('s');
		if ($source !== null) {
			$schema->setConfiguration(['x-openregister-object-source' => $source]);
		}

		return $schema;
	}//end schema()

	/**
	 * A register with id 2.
	 *
	 * @return Register
	 */
	private static function register(): Register {
		$register = new Register();
		$register->setId(2);
		return $register;
	}//end register()

	/**
	 * Run one read, returning [uuid or exception message, calls, lastLog].
	 *
	 * @param callable $read The read.
	 *
	 * @return array
	 */
	private function route(callable $read): array {
		$this->calls = [];
		try {
			$object = $read($this->getObject());
			return [$object->getUuid(), $this->calls, $object->getLastLog()];
		} catch (DoesNotExistException $e) {
			return ['404: ' . $e->getMessage(), $this->calls, null];
		}
	}//end route()

	/**
	 * Every route of find().
	 *
	 * @return void
	 */
	public function testFindRoutes(): void {
		$live = self::schema(['provider' => 'live', 'config' => ['k' => 'v']]);

		$this->assertSame(
			['v-x', [['source', 2, 4, 'x', ['k' => 'v']]], null],
			$this->route(fn (GetObject $g) => $g->find(request: new ObjectFindRequest(id: 'x', extend: [], files: false, checks: new ObjectReadChecks(rbac: true, multitenancy: true, audit: true)), scope: new ReadScope(register: self::register(), schema: $live)))
		);
		$this->assertSame(
			['404: Object missing not found', [['source', 2, 4, 'missing', ['k' => 'v']]], null],
			$this->route(fn (GetObject $g) => $g->find(request: new ObjectFindRequest(id: 'missing', extend: [], files: false, checks: new ObjectReadChecks(rbac: true, multitenancy: true, audit: true)), scope: new ReadScope(register: self::register(), schema: $live)))
		);
		$this->assertSame(
			['404: Object x not found', [], null],
			$this->route(fn (GetObject $g) => $g->find(request: new ObjectFindRequest(id: 'x', extend: [], files: false, checks: new ObjectReadChecks(rbac: true, multitenancy: true, audit: true)), scope: new ReadScope(register: self::register(), schema: self::schema(['provider' => 'off']))))
		);
		$this->assertSame(
			['404: Object x not found', [], null],
			$this->route(fn (GetObject $g) => $g->find(request: new ObjectFindRequest(id: 'x', extend: [], files: false, checks: new ObjectReadChecks(rbac: true, multitenancy: true, audit: true)), scope: new ReadScope(register: self::register(), schema: self::schema(['provider' => 'gone']))))
		);
		$this->assertSame(
			['v-y', [['source', 2, 4, 'y', []]], null],
			$this->route(fn (GetObject $g) => $g->find(request: new ObjectFindRequest(id: 'y', extend: [], files: false, checks: new ObjectReadChecks(rbac: true, multitenancy: true, audit: true)), scope: new ReadScope(register: self::register(), schema: self::schema(['provider' => 'live']))))
		);

		$table = $this->route(
			fn (GetObject $g) => $g->find(request: new ObjectFindRequest(id: 'x', extend: [], files: true, checks: new ObjectReadChecks(rbac: false, multitenancy: false, audit: false)), scope: new ReadScope(register: self::register(), schema: self::schema(null)))
		);
		$this->assertSame('t-1', $table[0]);
		// An unaudited find does not register a read, so the object carries no last log.
		$this->assertSame([['table', 'x', 2, 4, false, false, false]], $table[1]);
		$this->assertNull($table[2]);

		$this->auditRow = false;
		$this->assertSame(
			['t-1', [['table', 'x', null, null, false, true, true], ['audit', 't-1', true]], null],
			$this->route(fn (GetObject $g) => $g->find(request: new ObjectFindRequest(id: 'x', extend: [], files: false, checks: new ObjectReadChecks(rbac: true, multitenancy: true, audit: true))))
		);
	}//end testFindRoutes()

	/**
	 * A schema with `x-openregister-audit-reads: false` registers no read; any other value registers one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-every-user-facing-read-of-an-object-is-logged-as-a-read
	 */
	public function testASchemaCanStopReadAudit(): void {
		$quiet = self::schema(null);
		$quiet->setConfiguration([Schema::AUDIT_READS_ANNOTATION => false]);
		$read = $this->route(
			fn (GetObject $g) => $g->find(request: new ObjectFindRequest(id: 'x', extend: [], files: false, checks: new ObjectReadChecks(rbac: true, multitenancy: true, audit: true)), scope: new ReadScope(register: self::register(), schema: $quiet))
		);
		$this->assertCount(1, $read[1], 'a schema that does not audit reads registers no read');

		$loud = self::schema(null);
		$loud->setConfiguration([Schema::AUDIT_READS_ANNOTATION => true]);
		$read = $this->route(
			fn (GetObject $g) => $g->find(request: new ObjectFindRequest(id: 'x', extend: [], files: false, checks: new ObjectReadChecks(rbac: true, multitenancy: true, audit: true)), scope: new ReadScope(register: self::register(), schema: $loud))
		);
		$this->assertSame(['audit', 't-1', true], $read[1][1]);
	}//end testASchemaCanStopReadAudit()

	/**
	 * Every route of findSilent(): the same reads, never an audit call.
	 *
	 * @return void
	 */
	public function testFindSilentRoutes(): void {
		$live = self::schema(['provider' => 'live', 'config' => ['k' => 'v']]);

		$this->assertSame(
			['v-x', [['source', 2, 4, 'x', ['k' => 'v']]], null],
			$this->route(fn (GetObject $g) => $g->findSilent(request: new ObjectFindRequest(id: 'x', extend: [], files: false, checks: new ObjectReadChecks(rbac: true, multitenancy: true, audit: false)), scope: new ReadScope(register: self::register(), schema: $live)))
		);
		$this->assertSame(
			['404: Object missing not found', [['source', 2, 4, 'missing', ['k' => 'v']]], null],
			$this->route(fn (GetObject $g) => $g->findSilent(request: new ObjectFindRequest(id: 'missing', extend: [], files: false, checks: new ObjectReadChecks(rbac: true, multitenancy: true, audit: false)), scope: new ReadScope(register: self::register(), schema: $live)))
		);
		$this->assertSame(
			['404: Object x not found', [], null],
			$this->route(fn (GetObject $g) => $g->findSilent(request: new ObjectFindRequest(id: 'x', extend: [], files: false, checks: new ObjectReadChecks(rbac: true, multitenancy: true, audit: false)), scope: new ReadScope(register: self::register(), schema: self::schema(['provider' => 'off']))))
		);
		$this->assertSame(
			['t-1', [['table', 'x', 2, 4, false, false, true]], null],
			$this->route(fn (GetObject $g) => $g->findSilent(request: new ObjectFindRequest(id: 'x', extend: [], files: true, checks: new ObjectReadChecks(rbac: false, multitenancy: true, audit: false)), scope: new ReadScope(register: self::register(), schema: self::schema(null))))
		);
		$this->assertSame(
			['t-1', [['table', 'x', null, null, false, true, true]], null],
			$this->route(fn (GetObject $g) => $g->findSilent(request: new ObjectFindRequest(id: 'x', extend: [], files: false, checks: new ObjectReadChecks(rbac: true, multitenancy: true, audit: false))))
		);
	}//end testFindSilentRoutes()
}//end class
