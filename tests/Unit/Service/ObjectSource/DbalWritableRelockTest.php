<?php

/**
 * Turning a database source's writable flag off locks its schemas' writes at once.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Kernel\Contracts\Core\ConnectedSourcesInterface;
use OCA\OpenRegister\Service\Dbal\DbalConnectionException;
use OCA\OpenRegister\Service\Dbal\DbalConnectionFactory;
use OCA\OpenRegister\Service\ObjectSource\DbalObjectSourceException;
use OCA\OpenRegister\Service\ObjectSource\DbalObjectSourceProvider;
use OCA\OpenRegister\Service\ObjectSource\SourcedObjectUpdate;
use OCA\OpenRegister\Service\ObjectSource\SourcedTable;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The source's live flag decides, not the schema's introspected annotations.
 */
class DbalWritableRelockTest extends TestCase {

	/**
	 * A provider over source 9 with the given writable flag and connection factory.
	 *
	 * @param mixed                 $writable The source's flag.
	 * @param DbalConnectionFactory $factory  The connection factory.
	 *
	 * @return DbalObjectSourceProvider
	 */
	private function provider(mixed $writable, DbalConnectionFactory $factory): DbalObjectSourceProvider {
		$source = new Source();
		$source->setId(9);
		$source->setUuid('00000000-0000-0000-0000-000000000009');
		$source->setType('database');
		$source->setAuthConfig(['driver' => 'pdo_sqlite', 'path' => '/nonexistent/permits.sqlite', 'writable' => $writable]);

		$sources = $this->createMock(ConnectedSourcesInterface::class);
		$sources->method('forSystem')->willReturn($source);

		return new DbalObjectSourceProvider(sources: $sources, connectionFactory: $factory, logger: new NullLogger());
	}//end provider()

	/**
	 * The permit schema as last introspected while the source was writable: its
	 * columns still say readOnly false.
	 *
	 * @return SourcedTable
	 */
	private function permits(): SourcedTable {
		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(21);
		$schema->setSlug('permit');
		$schema->setProperties(
			[
				'id' => ['type' => 'integer', 'readOnly' => true],
				'status' => ['type' => 'string', 'readOnly' => false],
			]
		);

		return new SourcedTable(new RegisterSchema($register, $schema), ['sourceId' => '9', 'table' => 'permit', 'idColumn' => 'id']);
	}//end permits()

	/**
	 * With the flag turned off, an update is refused as read-only and the
	 * external database is never contacted, whatever the annotations say.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md#scenario-disabling-the-writable-flag-re-locks-writes-immediately
	 *
	 * @return void
	 */
	public function testAnUpdateAfterTheFlagIsTurnedOffIsRefusedWithoutConnecting(): void {
		$factory = $this->createMock(DbalConnectionFactory::class);
		$factory->method('isDriverAvailable')->willReturn(true);
		$factory->expects($this->never())->method('getConnection');

		try {
			$this->provider(writable: false, factory: $factory)->update(source: $this->permits(), update: new SourcedObjectUpdate(id: '1', data: ['status' => 'verleend']));
			$this->fail('a write to a source that is no longer writable must be refused');
		} catch (RuntimeException $refused) {
			$this->assertNotInstanceOf(DbalObjectSourceException::class, $refused, 'refused as read-only, not as unreachable');
			$this->assertStringContainsString('read-only projection', $refused->getMessage());
		}
	}//end testAnUpdateAfterTheFlagIsTurnedOffIsRefusedWithoutConnecting()

	/**
	 * Control: the same schema on a writable source does go to the database
	 * (here an unreachable one), so the refusal above is the flag's.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md#scenario-disabling-the-writable-flag-re-locks-writes-immediately
	 *
	 * @return void
	 */
	public function testTheSameUpdateOnAWritableSourceAsksForAConnection(): void {
		$factory = $this->createMock(DbalConnectionFactory::class);
		$factory->method('isDriverAvailable')->willReturn(true);
		$factory->expects($this->atLeastOnce())->method('getConnection')->willThrowException(new DbalConnectionException('unreachable'));

		$this->expectException(DbalObjectSourceException::class);
		$this->provider(writable: true, factory: $factory)->update(source: $this->permits(), update: new SourcedObjectUpdate(id: '1', data: ['status' => 'verleend']));
	}//end testTheSameUpdateOnAWritableSourceAsksForAConnection()
}//end class
