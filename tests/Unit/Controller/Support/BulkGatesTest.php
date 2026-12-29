<?php

/**
 * BulkGates unit tests
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\BulkGates;
use OCA\OpenRegister\Controller\Support\BulkRefusals;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Rbac\SchemaManageGateInterface;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(BulkGates::class)]
#[UsesClass(BulkRefusals::class)]
final class BulkGatesTest extends TestCase {

	private SchemaMapperInterface&MockObject $schemas;

	private SchemaManageGateInterface&MockObject $gate;

	private BulkGates $gates;

	protected function setUp(): void {
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->gate    = $this->createMock(SchemaManageGateInterface::class);
		$this->gates   = new BulkGates(
			schemaMapper: $this->schemas,
			registerMapper: $this->createMock(RegisterMapperInterface::class),
			userSession: $this->createMock(IUserSession::class),
			groupManager: $this->createMock(IGroupManager::class),
			schemaManageGate: $this->gate
		);
	}//end setUp()

	public function testAMixedSchemaWriteNeedsNoSchemaGate(): void {
		$this->schemas->expects($this->never())->method('find');

		$this->assertNull($this->gates->refusedSchemaGate(schemaId: 0));
	}//end testAMixedSchemaWriteNeedsNoSchemaGate()

	public function testAnUnknownSchemaIsRefusedWith404(): void {
		$this->schemas->method('find')->willThrowException(new \RuntimeException('gone'));

		$refusal = $this->gates->refusedSchemaGate(schemaId: 5);

		$this->assertSame(404, $refusal->getStatus());
		$this->assertSame(['error' => 'Schema not found'], $refusal->getData());
	}//end testAnUnknownSchemaIsRefusedWith404()

	public function testACallerWhoCannotManageTheSchemaIsRefusedWith403(): void {
		$this->schemas->method('find')->willReturn(new Schema());
		$this->gate->method('mayManage')->willReturn(false);

		$refusal = $this->gates->refusedSchemaGate(schemaId: 5);

		$this->assertSame(403, $refusal->getStatus());
		$this->assertSame('User does not have permission to bulk-write objects on this schema', $refusal->getData()['error']);
	}//end testACallerWhoCannotManageTheSchemaIsRefusedWith403()

	public function testACallerWhoManagesTheSchemaPasses(): void {
		$this->schemas->method('find')->willReturn(new Schema());
		$this->gate->method('mayManage')->willReturn(true);

		$this->assertNull($this->gates->refusedSchemaGate(schemaId: 5));
	}//end testACallerWhoManagesTheSchemaPasses()

	public function testRowSchemasAreOnlyCheckedForAMixedSchemaBatch(): void {
		$this->gate->expects($this->never())->method('firstUnmanageableRowSchema');

		$this->assertNull($this->gates->refusedRowSchemas(isMixedSchema: false, objects: [['name' => 'a']]));
	}//end testRowSchemasAreOnlyCheckedForAMixedSchemaBatch()

	public function testAMixedBatchWhoseRowsAllPassIsNotRefused(): void {
		$this->gate->method('firstUnmanageableRowSchema')->willReturn(null);

		$this->assertNull($this->gates->refusedRowSchemas(isMixedSchema: true, objects: [['name' => 'a']]));
	}//end testAMixedBatchWhoseRowsAllPassIsNotRefused()

	public function testARowWithoutASchemaIsRefusedInAMixedBatch(): void {
		$this->gate->method('firstUnmanageableRowSchema')->willReturn(SchemaManageGateInterface::NO_SCHEMA);

		$refusal = $this->gates->refusedRowSchemas(isMixedSchema: true, objects: [['name' => 'a']]);

		$this->assertSame(BulkRefusals::rowWithoutSchema()->getStatus(), $refusal->getStatus());
		$this->assertSame(BulkRefusals::rowWithoutSchema()->getData(), $refusal->getData());
	}//end testARowWithoutASchemaIsRefusedInAMixedBatch()

	public function testARowOfAnUnmanageableSchemaNamesTheSchema(): void {
		$this->gate->method('firstUnmanageableRowSchema')->willReturn('invoices');

		$refusal = $this->gates->refusedRowSchemas(isMixedSchema: true, objects: [['name' => 'a']]);

		$this->assertSame(403, $refusal->getStatus());
		$this->assertSame('User does not have permission to bulk-write objects on schema invoices', $refusal->getData()['error']);
	}//end testARowOfAnUnmanageableSchemaNamesTheSchema()

	public function testASingleSchemaBatchKeepsItsRowsAsTheyAre(): void {
		$rows = [['name' => 'a']];

		$this->assertSame($rows, $this->gates->scopedRows(objects: $rows, resolved: ['register' => 1, 'schema' => 4]));
	}//end testASingleSchemaBatchKeepsItsRowsAsTheyAre()

	public function testWholeTableDeletesAreRefusedForANonAdministrator(): void {
		$this->gate->method('callerIsAdministrator')->willReturn(false);

		$refusal = $this->gates->wholeTableDeleteRefusal();

		$this->assertSame(403, $refusal->getStatus());
		$this->assertFalse($this->gates->callerIsAdministrator());
	}//end testWholeTableDeletesAreRefusedForANonAdministrator()

	public function testWholeTableDeletesPassForAnAdministrator(): void {
		$this->gate->method('callerIsAdministrator')->willReturn(true);

		$this->assertNull($this->gates->wholeTableDeleteRefusal());
		$this->assertTrue($this->gates->callerIsAdministrator());
	}//end testWholeTableDeletesPassForAnAdministrator()
}//end class
