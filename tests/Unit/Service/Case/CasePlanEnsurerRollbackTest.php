<?php

/**
 * CasePlanEnsurer: a plan write whose commit fails is rolled back and the failure passed on.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Case
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

use OCA\OpenRegister\Db\CaseItemAuditMapperInterface;
use OCA\OpenRegister\Db\CaseItemMapperInterface;
use OCA\OpenRegister\Service\Case\CaseEnsureRun;
use OCA\OpenRegister\Service\Case\CasePlanDefinition;
use OCA\OpenRegister\Service\Case\CasePlanEnsurer;
use OCA\OpenRegister\Service\Case\CasePlanStore;
use OCA\OpenRegister\Service\Case\CasePlanTransitions;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Case\CasePlanEnsurer
 * @uses   \OCA\OpenRegister\Service\Case\CasePlanStore
 */
class CasePlanEnsurerRollbackTest extends TestCase {

	/**
	 * A failed commit rolls the transaction back and rethrows the failure.
	 *
	 * @return void
	 */
	public function testAFailedCommitIsRolledBackAndRethrown(): void {
		$failure = new RuntimeException('deadlock');
		$db      = $this->createMock(IDBConnection::class);
		$db->expects($this->once())->method('beginTransaction');
		$db->expects($this->once())->method('commit')->willThrowException($failure);
		$db->expects($this->once())->method('rollBack');

		$ensurer = new CasePlanEnsurer(
			new CasePlanStore($this->createMock(CaseItemMapperInterface::class), $this->createMock(CaseItemAuditMapperInterface::class), $db, $this->createMock(LoggerInterface::class)),
			$this->createMock(CasePlanDefinition::class),
			$this->createMock(CasePlanTransitions::class)
		);
		$run = (new ReflectionClass(CaseEnsureRun::class))->newInstanceWithoutConstructor();

		try {
			(new ReflectionMethod(CasePlanEnsurer::class, 'write'))->invoke($ensurer, [], $run);
			$this->fail('The failed commit was swallowed');
		} catch (RuntimeException $thrown) {
			$this->assertSame($failure, $thrown);
		}
	}//end testAFailedCommitIsRolledBackAndRethrown()
}//end class
