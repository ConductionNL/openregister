<?php

/**
 * HeldGrantChangeLog records the applied grant on the right log, and a failing row is only warned about.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\HeldGrantChangeLog;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterAccessChangeLogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaAccessChangeLogInterface;
use OCA\OpenRegister\Service\AuthorizationChange;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(HeldGrantChangeLog::class)]
#[UsesClass(\OCA\OpenRegister\Service\AuthorizationChange::class)]
final class HeldGrantChangeLogTest extends TestCase {

	/**
	 * A schema grant is recorded as a schema change.
	 *
	 * @return void
	 */
	public function testASchemaGrantIsRecordedAsASchemaChange(): void {
		$change = $this->change();
		$schemaLog   = $this->createMock(SchemaAccessChangeLogInterface::class);
		$registerLog = $this->createMock(RegisterAccessChangeLogInterface::class);
		$schemaLog->expects($this->once())->method('recordSchemaChange')->with($change);
		$registerLog->expects($this->never())->method('recordRegisterChange');

		$changeLog = new HeldGrantChangeLog(
			registerLog: $registerLog,
			schemaLog: $schemaLog,
			logger: $this->createMock(LoggerInterface::class)
		);
		$changeLog->schemaChanged(change: $change);
	}//end testASchemaGrantIsRecordedAsASchemaChange()

	/**
	 * A register grant is recorded as a register change.
	 *
	 * @return void
	 */
	public function testARegisterGrantIsRecordedAsARegisterChange(): void {
		$change = $this->change();
		$schemaLog   = $this->createMock(SchemaAccessChangeLogInterface::class);
		$registerLog = $this->createMock(RegisterAccessChangeLogInterface::class);
		$registerLog->expects($this->once())->method('recordRegisterChange')->with($change);
		$schemaLog->expects($this->never())->method('recordSchemaChange');

		$changeLog = new HeldGrantChangeLog(
			registerLog: $registerLog,
			schemaLog: $schemaLog,
			logger: $this->createMock(LoggerInterface::class)
		);
		$changeLog->registerChanged(change: $change);
	}//end testARegisterGrantIsRecordedAsARegisterChange()

	/**
	 * A row that cannot be written is warned about and does not throw.
	 *
	 * @return void
	 */
	public function testAFailingRowIsWarnedAboutAndDoesNotThrow(): void {
		$log = $this->createMock(RegisterAccessChangeLogInterface::class);
		$log->method('recordRegisterChange')->willThrowException(new RuntimeException('log table gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with($this->stringContains('not written to the access change log'), ['exception' => 'log table gone']);

		$changeLog = new HeldGrantChangeLog(
			registerLog: $log,
			schemaLog: $this->createMock(SchemaAccessChangeLogInterface::class),
			logger: $logger
		);
		$changeLog->registerChanged(change: $this->change());
	}//end testAFailingRowIsWarnedAboutAndDoesNotThrow()

	/**
	 * An authorization change.
	 *
	 * @return AuthorizationChange
	 */
	private function change(): AuthorizationChange {
		return new AuthorizationChange(entityId: 7, entityTitle: 'Zaken', before: ['read' => ['admin']], after: ['read' => ['admin', 'staff']]);
	}//end change()
}//end class
