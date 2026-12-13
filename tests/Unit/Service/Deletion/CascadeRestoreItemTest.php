<?php

/**
 * CascadeRestoreItemTest: an item reads the same whether built for a relink or for a destroyed object.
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

use OCA\OpenRegister\Service\Deletion\CascadeRelink;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreItem;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The item carries its subject and its relink; a gone item's relink is empty.
 */
#[CoversClass(CascadeRestoreItem::class)]
#[CoversClass(CascadeRestoreSubject::class)]
#[CoversClass(CascadeRelink::class)]
final class CascadeRestoreItemTest extends TestCase {

	/**
	 * A relink item reads every field from its subject and its relink.
	 *
	 * @return void
	 */
	public function testARelinkItemReadsItsSubjectAndItsWrite(): void {
		$item = new CascadeRestoreItem(
			class: 'relink',
			reason: 'the field still holds what the delete wrote',
			subject: new CascadeRestoreSubject(uuid: 'quote-1', schema: 'quote', visible: true),
			relink: new CascadeRelink(property: 'lead', relinkTo: ['a', 'root'], register: 4, schemaRef: '9')
		);

		self::assertSame(
			['quote-1', 'relink', 'the field still holds what the delete wrote', 'quote', true, 'lead', ['a', 'root'], 4, '9'],
			[$item->subject->uuid, $item->class, $item->reason, $item->subject->schema, $item->subject->visible, $item->relink->property, $item->relink->relinkTo, $item->relink->register, $item->relink->schemaRef]
		);
		self::assertSame(['uuid' => 'quote-1', 'reason' => 'the field still holds what the delete wrote', 'schema' => 'quote', 'property' => 'lead'], $item->toArray());
	}//end testARelinkItemReadsItsSubjectAndItsWrite()

	/**
	 * An item without a relink is hidden and carries no write, as before.
	 *
	 * @return void
	 */
	public function testAnItemWithoutARelinkCarriesNoWriteAndHidesItsUuid(): void {
		$item = new CascadeRestoreItem(class: 'gone', reason: 'destroyed', subject: new CascadeRestoreSubject(uuid: 'act-1'));

		self::assertSame([null, false, null, null, null, null], [$item->subject->schema, $item->subject->visible, $item->relink->property, $item->relink->relinkTo, $item->relink->register, $item->relink->schemaRef]);
		self::assertSame(['reason' => 'destroyed', 'schema' => null], $item->toArray());
	}//end testAnItemWithoutARelinkCarriesNoWriteAndHidesItsUuid()
}//end class
