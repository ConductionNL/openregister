<?php

/**
 * QualityAuditService names a population register and schema that do not resolve.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Quality;

use OCA\OpenRegister\Db\QualityAuditMapperInterface;
use OCA\OpenRegister\Db\QualityAuditRunMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Quality\QualityAuditEvaluator;
use OCA\OpenRegister\Service\Quality\QualityAuditService;
use OCA\OpenRegister\Service\Quality\QualityAuditStores;
use OCA\OpenRegister\Service\Quality\QualityScopeMappers;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Quality\QualityAuditService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Quality\QualityAuditStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Quality\QualityScopeMappers::class)]
final class QualityAuditServiceTargetFaultsTest extends TestCase {

	/**
	 * A register and schema that do not exist are both named as faults.
	 *
	 * @return void
	 */
	public function testMissingRegisterAndSchemaAreFaults(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->once())->method('find')->with(9, false, false)->willThrowException(new DoesNotExistException('no'));
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('find')->with('zaak', $this->anything(), false, false)->willThrowException(new DoesNotExistException('no'));

		$service = new QualityAuditService(
			new QualityAuditStores($this->createMock(QualityAuditMapperInterface::class), $this->createMock(QualityAuditRunMapperInterface::class)),
			$this->getMockBuilder(QualityAuditEvaluator::class)->disableOriginalConstructor()->getMock(),
			$this->createMock(ObjectOperationsInterface::class),
			new QualityScopeMappers($schemas, $registers),
			$this->createMock(LoggerInterface::class)
		);

		$faults = (new \ReflectionMethod(QualityAuditService::class, 'populationTargetFaults'))
			->invoke($service, ['register' => 9, 'schema' => 'zaak']);

		$this->assertSame(['population.register: no register "9".', 'population.schema: no schema "zaak".'], $faults);
	}//end testMissingRegisterAndSchemaAreFaults()
}//end class
