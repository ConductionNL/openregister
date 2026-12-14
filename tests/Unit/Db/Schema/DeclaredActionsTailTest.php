<?php

/**
 * Tail test for DeclaredActions: a configuration that is not an object declares no action.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/declared-actions/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

use OCA\OpenRegister\Db\Schema\DeclaredActions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DeclaredActions::class)]
final class DeclaredActionsTailTest extends TestCase {

	public function testAConfigurationThatIsNotAnObjectDeclaresNoAction(): void {
		$this->assertSame([], (new DeclaredActions())->names('{"x-openregister-action":{"approve":{"label":"Goedkeuren"}}}'));
	}
}
