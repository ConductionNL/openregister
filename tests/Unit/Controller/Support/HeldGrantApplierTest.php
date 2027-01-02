<?php

/**
 * A confirmed held grant is written to its register or schema and logged.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\HeldGrantApplier;
use OCA\OpenRegister\Controller\Support\HeldGrantChangeLog;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\AuthorizationAuditService;
use OCA\OpenRegister\Service\AuthorizationChange;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterCacheHandlerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Controller\Support\HeldGrantApplier::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Service\AuthorizationChange::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\HeldGrantChangeLog::class)]
class HeldGrantApplierTest extends TestCase {

	/**
	 * A register grant is written, the register's cache dropped and the change logged with the before and after.
	 *
	 * @return void
	 */
	public function testARegisterGrantIsWrittenTheCacheDroppedAndLogged(): void {
		$stored = new Register();
		$stored->setId(3);
		$stored->setAuthorization(['manage' => ['beheer']]);
		$updated = new Register();
		$updated->setId(3);
		$updated->setTitle('Personeel');
		$updated->setAuthorization(['manage' => ['hr']]);

		$registers = $this->createMock(RegisterServiceInterface::class);
		$registers->method('find')->willReturn($stored);
		$registers->expects($this->once())->method('updateFromArray')->with(3, ['authorization' => ['manage' => ['hr']]])->willReturn($updated);
		$cache = $this->createMock(RegisterCacheHandlerInterface::class);
		$cache->expects($this->once())->method('invalidate')->with(3);
		$log = $this->createMock(AuthorizationAuditService::class);
		$log->expects($this->never())->method('recordSchemaChange');
		$log->expects($this->once())->method('recordRegisterChange')->with(
			$this->callback(
				fn (AuthorizationChange $change): bool => $change->entityId === 3
					&& $change->entityTitle === 'Personeel'
					&& $change->before === ['manage' => ['beheer']]
					&& $change->after === ['manage' => ['hr']]
			)
		);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->never())->method('updateFromArray');

		$applier = new HeldGrantApplier(registers: $registers, schemas: $schemas, registerCache: $cache, changeLog: new HeldGrantChangeLog(registerLog: $log, schemaLog: $log, logger: $this->createMock(LoggerInterface::class)));
		$applier->apply(held: ['kind' => 'register', 'targetId' => 3, 'authorization' => ['manage' => ['hr']]]);
	}//end testARegisterGrantIsWrittenTheCacheDroppedAndLogged()

	/**
	 * A schema grant is written and logged; no register cache is touched, and a failing log only warns.
	 *
	 * @return void
	 */
	public function testASchemaGrantIsWrittenAndAFailingLogOnlyWarns(): void {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setAuthorization(['read' => ['public']]);

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);
		$schemas->expects($this->once())->method('updateFromArray')->with(7, ['authorization' => ['read' => ['staff']]])->willReturn($schema);
		$cache = $this->createMock(RegisterCacheHandlerInterface::class);
		$cache->expects($this->never())->method('invalidate');
		$log = $this->createMock(AuthorizationAuditService::class);
		$log->method('recordSchemaChange')->willThrowException(new \RuntimeException('audit table gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$applier = new HeldGrantApplier(registers: $this->createMock(RegisterServiceInterface::class), schemas: $schemas, registerCache: $cache, changeLog: new HeldGrantChangeLog(registerLog: $log, schemaLog: $log, logger: $logger));
		$applier->apply(held: ['kind' => 'schema', 'targetId' => 7, 'authorization' => ['read' => ['staff']]]);

		$this->assertSame(['read' => ['public']], $applier->storedAuthorization(held: ['kind' => 'schema', 'targetId' => 7]));
	}//end testASchemaGrantIsWrittenAndAFailingLogOnlyWarns()
}//end class
