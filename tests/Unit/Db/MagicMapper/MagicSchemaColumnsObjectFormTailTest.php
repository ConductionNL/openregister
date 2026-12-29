<?php

/**
 * Tail test for MagicSchemaColumns: calendar ranges and image URLs are stored in their object form.
 *
 * A `calendar-range` (`{ start, end }`) and an `image-url` (`{ url, ... }`)
 * property each get a nullable JSON column under the property's own name.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicSchemaColumns;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectReferenceShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(MagicSchemaColumns::class)]
#[UsesClass(MagicObjectReferenceShape::class)]
final class MagicSchemaColumnsObjectFormTailTest extends TestCase {

	public function testACalendarRangeAndAnImageUrlAreNullableJsonColumns(): void {
		$columns = new MagicSchemaColumns(logger: $this->createMock(LoggerInterface::class));

		$this->assertSame(
			['name' => 'openingstijden', 'type' => 'json', 'nullable' => true],
			$columns->forProperty(propertyName: 'openingstijden', propertyConfig: ['type' => 'calendar-range'])
		);
		$this->assertSame(
			['name' => 'logo', 'type' => 'json', 'nullable' => true],
			$columns->forProperty(propertyName: 'logo', propertyConfig: ['type' => 'image-url'])
		);
	}
}
