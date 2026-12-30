<?php

/**
 * Tests for the fail-closed write gate of the database object source.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use Doctrine\DBAL\DriverManager;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Kernel\Contracts\Core\ConnectedSourcesInterface;
use OCA\OpenRegister\Service\Dbal\DbalConnectionException;
use OCA\OpenRegister\Service\Dbal\DbalConnectionFactory;
use OCA\OpenRegister\Service\ObjectSource\DbalObjectRef;
use OCA\OpenRegister\Service\ObjectSource\DbalObjectSourceException;
use OCA\OpenRegister\Service\ObjectSource\DbalSourceConfig;
use OCA\OpenRegister\Service\ObjectSource\DbalSourceConnector;
use OCA\OpenRegister\Service\ObjectSource\DbalSourceResolver;
use OCA\OpenRegister\Service\ObjectSource\DbalWriteException;
use OCA\OpenRegister\Service\ObjectSource\DbalWriteOpener;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * A write opens a table only when the schema is a plain table and its source exists and allows writes.
 */
final class DbalWriteOpenerTest extends TestCase {

	/**
	 * The opener under test.
	 *
	 * @param array<string, mixed>|null $authConfig The source's auth config; null when no source resolves.
	 * @param bool                      $reachable  Whether the source's database can be reached.
	 *
	 * @return DbalWriteOpener
	 */
	private function opener(?array $authConfig = ['writable' => true], bool $reachable = true): DbalWriteOpener {
		$source = null;
		if ($authConfig !== null) {
			$source = new Source();
			$source->setType('database');
			$source->setAuthConfig($authConfig);
		}

		$sources = $this->createMock(ConnectedSourcesInterface::class);
		$sources->method('forSystem')->willReturn($source);

		$factory = $this->createMock(DbalConnectionFactory::class);
		if ($reachable === true) {
			$factory->method('getConnection')->willReturn(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
		} else {
			$factory->method('getConnection')->willThrowException(new DbalConnectionException('down'));
		}

		$config = new DbalSourceConfig();
		return new DbalWriteOpener(
			providerId: 'dbal-test',
			config: $config,
			resolver: new DbalSourceResolver(sources: $sources, config: $config, logger: new NullLogger()),
			connector: new DbalSourceConnector(connectionFactory: $factory)
		);
	}//end opener()

	/**
	 * A reference to a schema "people" with the given config block.
	 *
	 * @param array<string, mixed> $config The config block.
	 *
	 * @return DbalObjectRef
	 */
	private function ref(array $config): DbalObjectRef {
		$schema = new Schema();
		$schema->setSlug('people');
		$schema->setProperties(['name' => ['type' => 'string'], 'tags' => ['type' => 'array']]);

		return new DbalObjectRef(register: new Register(), schema: $schema, config: $config + ['sourceId' => 3], id: '1');
	}//end ref()

	/**
	 * Assert that opening is refused as read-only, naming the schema and the provider.
	 *
	 * @param callable $open The open call.
	 *
	 * @return void
	 */
	private function assertReadOnly(callable $open): void {
		try {
			$open();
			$this->fail('The write was not refused.');
		} catch (DbalWriteException | DbalObjectSourceException $e) {
			$this->fail('Expected the read-only refusal, got ' . $e::class);
		} catch (RuntimeException $e) {
			$this->assertSame(
				'Schema "people" is a read-only projection of object-source provider "dbal-test"; writes are not allowed.',
				$e->getMessage()
			);
		}
	}//end assertReadOnly()

	/**
	 * A writable source on a keyed table opens with the schema's scalar columns.
	 *
	 * @return void
	 */
	public function testWritableTableOpens(): void {
		$ref    = $this->ref(config: ['table' => 'people', 'idColumn' => 'id']);
		$target = $this->opener()->openForRowWrite(ref: $ref);

		$this->assertSame($ref, $target->ref);
		$this->assertSame(['name'], $target->columns);
		$this->assertSame(['name'], $this->opener()->openForWrite(ref: $ref)->columns);
	}//end testWritableTableOpens()

	/**
	 * A view and a query-backed schema are refused as read-only, before the key check.
	 *
	 * @return void
	 */
	public function testViewAndQueryBackedSchemasAreReadOnly(): void {
		$opener = $this->opener();

		$this->assertReadOnly(fn () => $opener->openForWrite(ref: $this->ref(config: ['table' => 'v', 'isView' => true])));
		$this->assertReadOnly(fn () => $opener->openForRowWrite(ref: $this->ref(config: ['table' => 'v', 'isView' => true])));
		$this->assertReadOnly(fn () => $opener->openForWrite(ref: $this->ref(config: ['query' => 'SELECT 1'])));
	}//end testViewAndQueryBackedSchemasAreReadOnly()

	/**
	 * An update or delete on a keyless table is refused (400); an insert is not.
	 *
	 * @return void
	 */
	public function testRowWriteNeedsAPrimaryKey(): void {
		$ref = $this->ref(config: ['table' => 'notes']);

		try {
			$this->opener()->openForRowWrite(ref: $ref);
			$this->fail('A keyless row write was not refused.');
		} catch (DbalWriteException $e) {
			$this->assertSame(400, $e->getStatusCode());
		}

		$this->assertSame(['name'], $this->opener()->openForWrite(ref: $ref)->columns);
	}//end testRowWriteNeedsAPrimaryKey()

	/**
	 * A source that does not resolve, or does not currently allow writes, is refused as read-only.
	 *
	 * @return void
	 */
	public function testSourceMustExistAndAllowWrites(): void {
		$ref = $this->ref(config: ['table' => 'people', 'idColumn' => 'id']);

		$this->assertReadOnly(fn () => $this->opener(authConfig: null)->openForWrite(ref: $ref));
		$this->assertReadOnly(fn () => $this->opener(authConfig: [])->openForWrite(ref: $ref));
		$this->assertReadOnly(fn () => $this->opener(authConfig: ['writable' => 'yes'])->openForRowWrite(ref: $ref));
	}//end testSourceMustExistAndAllowWrites()

	/**
	 * An unreachable writable source fails closed with a 503.
	 *
	 * @return void
	 */
	public function testUnreachableSourceAnswers503(): void {
		try {
			$this->opener(reachable: false)->openForWrite(ref: $this->ref(config: ['table' => 'people']));
			$this->fail('An unreachable source was opened.');
		} catch (DbalObjectSourceException $e) {
			$this->assertSame(503, $e->getStatusCode());
		}
	}//end testUnreachableSourceAnswers503()
}//end class
