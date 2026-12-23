<?php

/**
 * CategoryChange: when a record may change its selectielijst category.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the selectielijst category change guard.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ObjectStateWriteException;
use OCA\OpenRegister\Service\Archival\CategoryChange;
use OCA\OpenRegister\Service\RecordUpdate;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CategoryChange.
 */
class CategoryChangeTest extends TestCase {

	/**
	 * Build an update for a schema with the given archive block and data.
	 *
	 * @param array      $archive       The schema's archive block.
	 * @param array      $data          The record's new data.
	 * @param array      $previous      The record's previous data.
	 * @param array|null $configuration The schema configuration.
	 *
	 * @return RecordUpdate
	 */
	private function update(array $archive, array $data=[], array $previous=[], ?array $configuration=null): RecordUpdate {
		$schema = $this->createMock(Schema::class);
		$schema->method('getArchive')->willReturn($archive);
		$schema->method('getConfiguration')->willReturn($configuration);
		$object = $this->createMock(ObjectEntity::class);
		$object->method('getObject')->willReturn($data);
		return new RecordUpdate(object: $object, schema: $schema, previousData: $previous);
	}

	/**
	 * An enabled archive names its classification property.
	 *
	 * @return void
	 */
	public function testPropertyOfAnEnabledArchive(): void {
		$update = $this->update(archive: ['enabled' => true, 'classificationProperty' => 'categorie']);
		$this->assertSame('categorie', (new CategoryChange())->property($update));
	}

	/**
	 * The archival annotation's categoryProperty is the fallback.
	 *
	 * @return void
	 */
	public function testPropertyFallsBackToTheAnnotation(): void {
		$update = $this->update(
			archive: ['enabled' => true],
			configuration: ['x-openregister-archival' => ['categoryProperty' => 'selectielijst']]
		);
		$this->assertSame('selectielijst', (new CategoryChange())->property($update));
	}

	/**
	 * A disabled or absent archive has no category property, even when one is named.
	 *
	 * @return void
	 */
	public function testPropertyIsNullWithoutAnEnabledArchive(): void {
		$change = new CategoryChange();
		$this->assertNull($change->property($this->update(archive: ['classificationProperty' => 'categorie'])));
		$this->assertNull($change->property($this->update(archive: ['enabled' => false, 'classificationProperty' => 'categorie'])));
		$this->assertNull($change->property($this->update(archive: ['enabled' => 'true', 'classificationProperty' => 'categorie'])));
	}

	/**
	 * Equal requested values (after trimming) are unchanged; a different one is a change.
	 *
	 * @return void
	 */
	public function testUnchangedComparesTheRequestedValues(): void {
		$change = new CategoryChange();
		$this->assertTrue($change->unchanged($this->update(archive: [], data: ['c' => ' 1.1 '], previous: ['c' => '1.1']), 'c'));
		$this->assertTrue($change->unchanged($this->update(archive: [], data: ['c' => ''], previous: []), 'c'));
		$this->assertFalse($change->unchanged($this->update(archive: [], data: ['c' => '1.2'], previous: ['c' => '1.1']), 'c'));
		$this->assertFalse($change->unchanged($this->update(archive: [], data: ['c' => '1.2'], previous: []), 'c'));
	}

	/**
	 * A live record that was never nominated may change its category.
	 *
	 * @return void
	 */
	public function testALiveUnnominatedRecordMayChange(): void {
		$change = new CategoryChange();
		$change->assertMayChange(retention: [], effective: '1.1');
		$change->assertMayChange(retention: ['archiefstatus' => 'nog_te_archiveren'], effective: '1.1');
		$change->assertMayChange(retention: ['archiefstatus' => 'active'], effective: null);
		$this->addToAssertionCount(3);
	}

	/**
	 * A nominated record refuses, naming both categories.
	 *
	 * @return void
	 */
	public function testANominatedRecordRefuses(): void {
		$this->expectException(ObjectStateWriteException::class);
		$this->expectExceptionMessage('Cannot change the selectielijst category to "1.2": this record was already nominated under "1.1". Recompute its nomination instead.');
		(new CategoryChange())->assertMayChange(retention: ['nomination' => [], 'classification' => '1.1'], effective: '1.2');
	}

	/**
	 * A record that left the active state refuses too.
	 *
	 * @return void
	 */
	public function testARecordPastActiveRefuses(): void {
		$this->expectException(ObjectStateWriteException::class);
		(new CategoryChange())->assertMayChange(retention: ['archiefstatus' => 'semi_static'], effective: '1.2');
	}
}
