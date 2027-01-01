<?php

/**
 * ReferencedOrder: one ordering on a field of a referenced object and its join alias.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Error;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Query\ReferencedField;
use OCA\OpenRegister\Service\Query\ReferencedOrder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Query\ReferencedOrder::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\ReferencedField::class)]
class ReferencedOrderTest extends TestCase {

	public function testTheOrderKeepsTheReferenceAndTheAliasItWasGiven(): void {
		$schema    = new Schema();
		$reference = new ReferencedField(schema: $schema, property: 'organisation', field: 'name');

		$order = new ReferencedOrder(reference: $reference, alias: 'ref_organisation_0');

		self::assertSame($reference, $order->reference);
		self::assertSame('ref_organisation_0', $order->alias);
		self::assertSame($schema, $order->reference->schema);
		self::assertSame('organisation', $order->reference->property);
		self::assertSame('name', $order->reference->field);
	}

	public function testTwoOrdersOnTheSameReferenceCarryTheirOwnAlias(): void {
		$reference = new ReferencedField(schema: new Schema(), property: 'organisation', field: 'name');

		$first  = new ReferencedOrder(reference: $reference, alias: 'ref_organisation_0');
		$second = new ReferencedOrder(reference: $reference, alias: 'ref_organisation_1');

		self::assertSame($first->reference, $second->reference);
		self::assertNotSame($first->alias, $second->alias);
	}

	public function testTheOrderIsReadOnly(): void {
		$order = new ReferencedOrder(
			reference: new ReferencedField(schema: new Schema(), property: 'organisation', field: 'name'),
			alias: 'ref_organisation_0'
		);

		$this->expectException(Error::class);
		$order->alias = 'other';
	}
}
