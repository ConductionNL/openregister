<?php

/**
 * CascadeRelinkerTest: the cascade relinker keeps its own contract.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Deletion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Deletion;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Deletion\CascadeRelink;
use OCA\OpenRegister\Service\Deletion\CascadeRelinker;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreItem;
use OCA\OpenRegister\Service\Deletion\CascadeRestorePlan;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreRefusedException;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreService;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreStore;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreSubject;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Restores the dependants and relinks, all in one transaction, and refuses a forbidden plan first.
 */
#[CoversClass(CascadeRelinker::class)]
final class CascadeRelinkerTest extends TestCase {

	/**
	 * @var MagicMapperInterface&MockObject
	 */
	private MagicMapperInterface $objects;

	/**
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface $operations;

	/**
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection $db;

	/**
	 * Builds the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects    = $this->createMock(MagicMapperInterface::class);
		$this->operations = $this->createMock(ObjectOperationsInterface::class);
		$this->db         = $this->createMock(IDBConnection::class);
	}//end setUp()

	/**
	 * Builds the relinker over the mocks.
	 *
	 * @return CascadeRelinker The relinker.
	 */
	private function relinker(): CascadeRelinker {
		return new CascadeRelinker(
			new CascadeRestoreStore($this->createMock(AuditTrailMapperInterface::class), $this->objects, $this->operations, $this->db)
		);
	}//end relinker()

	/**
	 * Builds a plan item.
	 *
	 * @param string $class The class.
	 * @param string $uuid  The subject uuid.
	 *
	 * @return CascadeRestoreItem The item.
	 */
	private function item(string $class, string $uuid): CascadeRestoreItem {
		return new CascadeRestoreItem(
			class: $class,
			reason: 'test',
			subject: new CascadeRestoreSubject(uuid: $uuid, schema: 'quote', visible: true),
			relink: new CascadeRelink(property: 'lead', relinkTo: ['a'], register: 4, schemaRef: '9')
		);
	}//end item()

	/**
	 * A restore writes the root first, then each dependant and each relink, and commits once.
	 *
	 * @return void
	 */
	public function testARestoreRunsInOneTransactionAndCountsTheRelinks(): void {
		$plan = new CascadeRestorePlan('root', true, [
			$this->item(CascadeRestoreService::CLASS_RESTORE, 'd1'),
			$this->item(CascadeRestoreService::CLASS_RELINK, 'd2'),
			$this->item(CascadeRestoreService::CLASS_ALREADY, 'd3'),
		]);
		$root = new ObjectEntity();
		$root->setUuid('root');

		$this->db->expects(self::once())->method('beginTransaction');
		$this->db->expects(self::once())->method('commit');
		$this->db->expects(self::never())->method('rollBack');
		$restored = [];
		$this->objects->expects(self::exactly(2))->method('restoreObject')->willReturnCallback(
			function (string $uuid) use (&$restored): ObjectEntity {
				$restored[] = $uuid;
				return new ObjectEntity();
			}
		);
		$this->operations->expects(self::once())->method('patchObject');

		$result = $this->relinker()->restoreInOneTransaction($root, $plan);

		self::assertSame(['root', 'd1'], $restored);
		self::assertCount(1, $result->dependants);
		self::assertSame(1, $result->relinked);
	}//end testARestoreRunsInOneTransactionAndCountsTheRelinks()

	/**
	 * A forbidden plan is refused before any transaction opens or any write happens.
	 *
	 * @return void
	 */
	public function testAForbiddenPlanIsRefusedBeforeAnyWrite(): void {
		$plan = new CascadeRestorePlan('root', true, [$this->item(CascadeRestoreService::CLASS_FORBIDDEN, 'd1')]);

		$this->db->expects(self::never())->method('beginTransaction');
		$this->objects->expects(self::never())->method('restoreObject');

		$this->expectException(CascadeRestoreRefusedException::class);
		$this->relinker()->restoreInOneTransaction(new ObjectEntity(), $plan);
	}//end testAForbiddenPlanIsRefusedBeforeAnyWrite()

	/**
	 * A failing write rolls the transaction back and rethrows the failure.
	 *
	 * @return void
	 */
	public function testAFailingWriteRollsBackAndRethrows(): void {
		$plan = new CascadeRestorePlan('root', true, [$this->item(CascadeRestoreService::CLASS_RESTORE, 'd1')]);
		$this->objects->method('restoreObject')->willThrowException(new RuntimeException('disk full'));

		$this->db->expects(self::once())->method('rollBack');
		$this->db->expects(self::never())->method('commit');

		$this->expectExceptionMessage('disk full');
		$this->relinker()->restoreInOneTransaction(new ObjectEntity(), $plan);
	}//end testAFailingWriteRollsBackAndRethrows()
}//end class
