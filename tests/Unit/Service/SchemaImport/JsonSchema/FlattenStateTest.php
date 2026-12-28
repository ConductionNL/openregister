<?php

/**
 * FlattenState: the scope, depth and notices one allOf flattening carries.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\JsonSchema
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

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\JsonSchema;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Error;
use OCA\OpenRegister\Service\SchemaImport\JsonSchema\FlattenState;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\SchemaImport\JsonSchema\FlattenState
 */
class FlattenStateTest extends TestCase {

	public function testAFreshStateStartsAtDepthZeroWithNoNotices(): void {
		$state = new FlattenState(scope: []);

		self::assertSame(0, $state->depth);
		self::assertSame([], $state->warnings);
	}

	public function testTheScopeIsTheWholeDocumentAsGiven(): void {
		$document = [
			'$defs' => ['Address' => ['type' => 'object']],
			'allOf' => [['$ref' => '#/$defs/Address']],
		];

		$state = new FlattenState(scope: $document);

		self::assertSame($document, $state->scope);
	}

	public function testDepthAndNoticesAccumulateOnTheSameState(): void {
		$state = new FlattenState(scope: ['type' => 'object']);

		$state->depth++;
		$state->depth++;
		$state->warnings[] = ['keyword' => 'not', 'reason' => 'not mapped'];
		$state->warnings[] = ['keyword' => 'if', 'reason' => 'not mapped'];

		self::assertSame(2, $state->depth);
		self::assertCount(2, $state->warnings);
		self::assertSame('if', $state->warnings[1]['keyword']);
		self::assertSame(['type' => 'object'], $state->scope);
	}

	public function testTheScopeCannotBeReplacedDuringAFlattening(): void {
		$state = new FlattenState(scope: ['type' => 'object']);

		$this->expectException(Error::class);
		$state->scope = [];
	}
}
