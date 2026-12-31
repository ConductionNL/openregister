<?php

declare(strict_types=1);

/**
 * Unit tests for EntityRelationRows and DecisionMetadataChange::auditEntry().
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\DecisionMetadataChange;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\EntityRelationRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\EntityRelationRows::class)]
#[CoversClass(\OCA\OpenRegister\Db\DecisionMetadataChange::class)]
#[UsesClass(\OCA\OpenRegister\Db\EntityRelation::class)]
class EntityRelationRowsTest extends TestCase {

	/**
	 * Stored bases decode to an array and the driver's flag values become booleans.
	 *
	 * @return void
	 */
	public function testAnAnonymisedRowDecodesItsBasesAndFlags(): void {
		$row = (new EntityRelationRows())->normaliseAnonymised(
			row: ['relation_id' => 3, 'bases' => '["art. 5.1"]', 'skip_anonymization' => '0', 'anonymized' => 1]
		);

		$this->assertSame(['relation_id' => 3, 'bases' => ['art. 5.1'], 'skip_anonymization' => false, 'anonymized' => true], $row);
	}//end testAnAnonymisedRowDecodesItsBasesAndFlags()

	/**
	 * Bases that are not a JSON array or object read as null; absent keys stay absent.
	 *
	 * @return void
	 */
	public function testBasesThatAreNotAListReadAsNull(): void {
		$rows = new EntityRelationRows();

		$this->assertSame(['bases' => null], $rows->normaliseAnonymised(row: ['bases' => '"text"']));
		$this->assertSame(['bases' => null], $rows->normaliseAnonymised(row: ['bases' => 'not json']));
		$this->assertSame(['relation_id' => 1], $rows->normaliseAnonymised(row: ['relation_id' => 1]));
	}//end testBasesThatAreNotAListReadAsNull()

	/**
	 * A position row becomes three integers, missing ones zero.
	 *
	 * @return void
	 */
	public function testAPositionRecordIsIntegers(): void {
		$this->assertSame(
			['entity_id' => 7, 'file_id' => 3, 'position_start' => 0],
			(new EntityRelationRows())->positionRecord(row: ['entity_id' => '7', 'file_id' => '3'])
		);
	}//end testAPositionRecordIsIntegers()

	/**
	 * An insert row sets only the fields it carries, casting each one.
	 *
	 * @return void
	 */
	public function testAnInsertRowSetsItsCastFields(): void {
		$relation = (new EntityRelationRows())->fromInsertRow(row: ['entityId' => '9', 'fileId' => '4', 'confidence' => '0.5', 'chunkId' => null]);

		$this->assertSame(9, $relation->getEntityId());
		$this->assertSame(4, $relation->getFileId());
		$this->assertSame(0.5, $relation->getConfidence());
		$this->assertNull($relation->getChunkId());
	}//end testAnInsertRowSetsItsCastFields()

	/**
	 * Without an acting user the audit entry names the system, never a display name.
	 *
	 * @return void
	 */
	public function testAnAuditEntryWithoutAUserNamesTheSystem(): void {
		$change = new DecisionMetadataChange(relation: new EntityRelation(), changedFields: ['decision' => ['previous' => 'a', 'new' => 'b']], actingUser: null);

		$entry = $change->auditEntry(changed: ['subjectId' => 5]);

		$this->assertSame('system', $entry->getUser());
		$this->assertNull($entry->getUserName());
		$this->assertSame('entity_relation_decision_updated', $entry->getAction());
		$this->assertSame(['subjectId' => 5], $entry->getChanged());
		$this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string)$entry->getUuid());
	}//end testAnAuditEntryWithoutAUserNamesTheSystem()
}//end class
