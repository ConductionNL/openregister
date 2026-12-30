<?php

/**
 * Tests of DeclaredShareableType: the carrier keeps the type id, name and topic, read-only.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Value;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Error;
use OCA\OpenRegister\Kernel\Contracts\Value\DeclaredShareableType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Value\DeclaredShareableType::class)]
final class DeclaredShareableTypeTest extends TestCase {

	/**
	 * The declared type keeps what it was given and refuses a later write.
	 *
	 * @return void
	 */
	public function testItKeepsIdNameAndTopic(): void {
		$type = new DeclaredShareableType('zaaktype', 'Case type', 'cases');

		$this->assertSame(['zaaktype', 'Case type', 'cases'], [$type->typeId, $type->typeName, $type->topic]);

		$this->expectException(Error::class);
		$type->topic = 'other';
	}
}//end class
