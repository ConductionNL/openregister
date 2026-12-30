<?php

/**
 * The field types SyncRecord registers from sync-record-field-types.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\SyncRecord;
use PHPUnit\Framework\TestCase;

/**
 * Pins the types a new SyncRecord registers, as the class constant listed them.
 */
class SyncRecordFieldTypesFileTest extends TestCase {

	/**
	 * A new record registers these eighteen fields with these types, in this order.
	 *
	 * @return void
	 */
	public function testRegisteredFieldTypes(): void {
		$this->assertSame(
			expected: [
				'id'             => 'integer',
				'uuid'           => 'string',
				'sourceId'       => 'integer',
				'executionId'    => 'string',
				'externalId'     => 'string',
				'status'         => 'string',
				'objectUuid'     => 'string',
				'contentHash'    => 'string',
				'rawData'        => 'json',
				'errorMessage'   => 'string',
				'attempts'       => 'integer',
				'organisation'   => 'string',
				'conflictReason' => 'string',
				'tombstoned'     => 'boolean',
				'tombstonedAt'   => 'datetime',
				'lastAppliedAt'  => 'datetime',
				'resolutions'    => 'json',
				'updated'        => 'datetime',
				'created'        => 'datetime',
			],
			actual: (new SyncRecord())->getFieldTypes()
		);
	}//end testRegisteredFieldTypes()

	/**
	 * Every registered field is a declared property of the entity.
	 *
	 * @return void
	 */
	public function testEveryTypedFieldIsAProperty(): void {
		foreach (array_keys((new SyncRecord())->getFieldTypes()) as $field) {
			$this->assertTrue(condition: property_exists(SyncRecord::class, $field), message: $field . ' is no SyncRecord field');
		}
	}//end testEveryTypedFieldIsAProperty()
}//end class
