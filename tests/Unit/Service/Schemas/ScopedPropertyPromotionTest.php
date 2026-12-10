<?php

/**
 * ScopedPropertyPromotion carries the schema and the scoped field.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Schemas\ScopedField;
use OCA\OpenRegister\Service\Schemas\ScopedPropertyPromotion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * ScopedPropertyPromotion carries the schema and the scoped field.
 */
#[CoversClass(ScopedPropertyPromotion::class)]
#[UsesClass(ScopedField::class)]
final class ScopedPropertyPromotionTest extends TestCase {
	public function testCarriesSchemaAndField(): void {
		$schema = $this->createMock(Schema::class);
		$field  = new ScopedField(property: 'kleur', scope: 'org-1');

		$promotion = new ScopedPropertyPromotion(schema: $schema, field: $field);

		self::assertSame($schema, $promotion->schema);
		self::assertSame($field, $promotion->field);
	}
}
