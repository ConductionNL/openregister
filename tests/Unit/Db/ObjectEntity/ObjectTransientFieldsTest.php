<?php

/**
 * ObjectTransientFields: merging the render-layer fields into an object array.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\ObjectEntity
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\ObjectEntity;

use OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
class ObjectTransientFieldsTest extends TestCase {

	/**
	 * A set field is written under its key; a null one is left out, not written as null.
	 *
	 * @return void
	 */
	public function testSetFieldsAreMergedAndNullFieldsOmitted(): void {
		$merged = (new ObjectTransientFields())->merge(
			objectArray: ['id' => 'abc'],
			fields: ['urn' => 'urn:x', 'relevance' => null, 'watching' => false],
			unreadCounts: null
		);

		$this->assertSame(['id' => 'abc', 'urn' => 'urn:x', 'watching' => false], $merged);
		$this->assertArrayNotHasKey('relevance', $merged);
	}//end testSetFieldsAreMergedAndNullFieldsOmitted()

	/**
	 * A transient field replaces a value the array already carried under its key.
	 *
	 * @return void
	 */
	public function testSetFieldOverridesTheArray(): void {
		$merged = (new ObjectTransientFields())->merge(
			objectArray: ['key' => 'old'],
			fields: ['key' => 'new'],
			unreadCounts: null
		);

		$this->assertSame('new', $merged['key']);
	}//end testSetFieldOverridesTheArray()

	/**
	 * Badge counts are written as one map, and only when there is something to badge.
	 *
	 * @return void
	 */
	public function testUnreadCountsOnlyWhenNotEmpty(): void {
		$helper = new ObjectTransientFields();

		$this->assertSame(['unreadCounts' => ['notes' => 2]], $helper->merge(objectArray: [], fields: [], unreadCounts: ['notes' => 2]));
		$this->assertArrayNotHasKey('unreadCounts', $helper->merge(objectArray: [], fields: [], unreadCounts: []));
		$this->assertArrayNotHasKey('unreadCounts', $helper->merge(objectArray: [], fields: [], unreadCounts: null));
	}//end testUnreadCountsOnlyWhenNotEmpty()
}//end class
