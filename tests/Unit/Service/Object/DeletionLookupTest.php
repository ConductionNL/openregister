<?php

/**
 * DeletionLookup unit tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\DeletionLookup;
use OCA\OpenRegister\Service\Object\DeletionOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The lookup carries the scope flag and the fetched entity into the deletion options.
 */
#[CoversClass(DeletionLookup::class)]
#[UsesClass(DeletionOptions::class)]
final class DeletionLookupTest extends TestCase {

	/**
	 * Options without a lookup use the legacy cross-table lookup and no fetched entity.
	 *
	 * @return void
	 */
	public function testNoLookupMeansTheCrossTableLookup(): void {
		$options = new DeletionOptions(originalObjectId: 'parent-1');

		$this->assertFalse($options->scoped);
		$this->assertNull($options->preResolved);
		$this->assertFalse($options->isRoot());
	}//end testNoLookupMeansTheCrossTableLookup()

	/**
	 * Options built on a lookup read its scope flag and the same entity.
	 *
	 * @return void
	 */
	public function testOptionsReadTheLookupTheyWereBuiltOn(): void {
		$entity  = new ObjectEntity();
		$options = new DeletionOptions(lookup: new DeletionLookup(scoped: true, preResolved: $entity), permanent: true);

		$this->assertTrue($options->scoped);
		$this->assertSame($entity, $options->preResolved);
		$this->assertTrue($options->permanent);
		$this->assertNull($options->actingUserId);
	}//end testOptionsReadTheLookupTheyWereBuiltOn()
}//end class
