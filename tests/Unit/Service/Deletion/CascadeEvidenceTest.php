<?php

/**
 * CascadeEvidenceTest: the cascade evidence reader keeps its own contract.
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

use OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IDBConnection;
use OCA\OpenRegister\Service\Deletion\CascadeEvidence;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreRefusedException;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreService;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Reads the rows of one cascade, dedupes them and finds the objects they name.
 */
#[CoversClass(CascadeEvidence::class)]
final class CascadeEvidenceTest extends TestCase {

	/**
	 * Builds an audit row stub.
	 *
	 * @param string      $uuid     The object uuid.
	 * @param string      $action   The action.
	 * @param string|null $property The changed property, when any.
	 *
	 * @return AuditTrail The row.
	 */
	private function row(string $uuid, string $action, ?string $property = null): AuditTrail {
		$row = new AuditTrail();
		$row->setObjectUuid($uuid);
		$row->setAction($action);
		$row->setChanged($property === null ? null : ['property' => $property]);

		return $row;
	}//end row()

	/**
	 * Keeps only the first row of each object, action and property, and drops the root.
	 *
	 * @return void
	 */
	public function testDistinctRowsKeepsTheFirstOfEachAndDropsTheRoot(): void {
		$evidence = new CascadeEvidence($this->storeWith());
		$first    = $this->row('a', 'cascade_delete', 'lead');
		$rows     = [
			$first,
			$this->row('a', 'cascade_delete', 'lead'),
			$this->row('a', 'set_null', 'lead'),
			$this->row('a', 'cascade_delete', 'owner'),
			$this->row('root', 'cascade_delete', 'lead'),
			$this->row('', 'cascade_delete', 'lead'),
		];

		$distinct = $evidence->distinctRows(rows: $rows, rootUuid: 'root');

		self::assertCount(3, $distinct);
		self::assertSame($first, $distinct[0]);
	}//end testDistinctRowsKeepsTheFirstOfEachAndDropsTheRoot()

	/**
	 * Refuses a cascade over the row cap and returns one at the cap.
	 *
	 * @return void
	 */
	public function testCascadeEvidenceRefusesOnlyAboveTheCap(): void {
		$cap  = CascadeRestoreService::MAX_ROWS;
		$rows = array_fill(0, $cap, $this->row('a', 'cascade_delete'));

		$audit = $this->createMock(AuditTrailMapperInterface::class);
		$audit->expects(self::exactly(2))->method('findTriggeredActions')->with(
			self::identicalTo('root'),
			self::callback(static fn (ActionLookupOptions $options): bool => true)
		)->willReturnOnConsecutiveCalls($rows, array_merge($rows, [$this->row('b', 'cascade_delete')]));
		$evidence = new CascadeEvidence($this->storeWith($audit));

		self::assertCount($cap, $evidence->cascadeEvidence('root'));

		$this->expectException(CascadeRestoreRefusedException::class);
		$evidence->cascadeEvidence('root');
	}//end testCascadeEvidenceRefusesOnlyAboveTheCap()

	/**
	 * Builds a store whose collaborators are mocks.
	 *
	 * @param object|null $audit The audit trail mapper, when the test needs one.
	 *
	 * @return CascadeRestoreStore The store.
	 */
	private function storeWith(?object $audit = null): CascadeRestoreStore {
		return new CascadeRestoreStore(
			$audit ?? $this->createMock(AuditTrailMapperInterface::class),
			$this->createMock(MagicMapperInterface::class),
			$this->createMock(ObjectOperationsInterface::class),
			$this->createMock(IDBConnection::class)
		);
	}//end storeWith()
}//end class
