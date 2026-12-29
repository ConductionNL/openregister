<?php

/**
 * ReferencedOrderTest
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use Error;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Query\ReferencedField;
use OCA\OpenRegister\Service\Query\ReferencedOrder;
use PHPUnit\Framework\TestCase;

/**
 * An order on a referenced field bundles the field with the alias its join is read under.
 */
class ReferencedOrderTest extends TestCase {

	/**
	 * The order hands back the referenced field and the alias it was built with.
	 *
	 * @return void
	 */
	public function testItKeepsTheReferenceAndTheAlias(): void {
		$schema    = new Schema();
		$reference = new ReferencedField(schema: $schema, property: 'zaak', field: 'title');
		$order     = new ReferencedOrder(reference: $reference, alias: 'ref0');

		$this->assertSame($reference, $order->reference);
		$this->assertSame($schema, $order->reference->schema);
		$this->assertSame('zaak', $order->reference->property);
		$this->assertSame('title', $order->reference->field);
		$this->assertSame('ref0', $order->alias);
	}//end testItKeepsTheReferenceAndTheAlias()

	/**
	 * The alias cannot be swapped once the order is built, so the ORDER BY names the join it was planned with.
	 *
	 * @return void
	 */
	public function testTheAliasCannotChangeAfterwards(): void {
		$order = new ReferencedOrder(reference: new ReferencedField(schema: new Schema(), property: 'zaak', field: 'title'), alias: 'ref0');

		$this->expectException(Error::class);
		$order->alias = 'ref1';
	}//end testTheAliasCannotChangeAfterwards()

	/**
	 * The referenced field cannot be swapped once the order is built.
	 *
	 * @return void
	 */
	public function testTheReferenceCannotChangeAfterwards(): void {
		$order = new ReferencedOrder(reference: new ReferencedField(schema: new Schema(), property: 'zaak', field: 'title'), alias: 'ref0');

		$this->expectException(Error::class);
		$order->reference = new ReferencedField(schema: new Schema(), property: 'besluit', field: 'code');
	}//end testTheReferenceCannotChangeAfterwards()
}//end class
