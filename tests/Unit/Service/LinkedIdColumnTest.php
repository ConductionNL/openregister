<?php

/**
 * LinkedIdColumnTest: the linked ids are written into the entity's column of their type.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\LinkedIdColumn;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * One linked type's ids, stored through the entity's setter for that type.
 */
#[CoversClass(LinkedIdColumn::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class LinkedIdColumnTest extends TestCase {

	public function testTheIdsLandInTheColumnOfTheirType(): void {
		$object = new ObjectEntity();
		$object->setNotes(['n-1']);

		(new LinkedIdColumn(type: 'mail', ids: ['m-1', 'm-2']))->storeOn(entity: $object);

		$this->assertSame(['m-1', 'm-2'], $object->getMail());
		$this->assertSame(['n-1'], $object->getNotes());
	}

	public function testAnEmptyListClearsTheColumn(): void {
		$object = new ObjectEntity();
		$object->setMail(['m-1']);

		(new LinkedIdColumn(type: 'mail', ids: []))->storeOn(entity: $object);

		$this->assertSame([], $object->getMail());
	}

	public function testItKeepsTheTypeAndIdsAsGiven(): void {
		$column = new LinkedIdColumn(type: 'notes', ids: ['n-1']);

		$this->assertSame('notes', $column->type);
		$this->assertSame(['n-1'], $column->ids);
	}
}//end class
