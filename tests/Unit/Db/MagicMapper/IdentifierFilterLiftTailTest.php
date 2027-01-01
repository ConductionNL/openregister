<?php

/**
 * Tail test for IdentifierFilterLift: a `@self` that is not an object is replaced by the lifted identifier.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\IdentifierFilterLift;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(IdentifierFilterLift::class)]
final class IdentifierFilterLiftTailTest extends TestCase {

	public function testASelfThatIsNotAnObjectIsReplacedByTheLiftedIdentifier(): void {
		$lifted = (new IdentifierFilterLift())->lift(['uuid' => 'obj-1', '@self' => 'kapot'], ['title' => ['type' => 'string']]);

		$this->assertSame(['@self' => ['uuid' => 'obj-1']], $lifted);
	}
}
