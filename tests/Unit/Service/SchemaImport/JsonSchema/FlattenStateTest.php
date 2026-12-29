<?php

/**
 * Tests for the state of one allOf flattening.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\JsonSchema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\JsonSchema;

use Error;
use OCA\OpenRegister\Service\SchemaImport\JsonSchema\FlattenState;
use PHPUnit\Framework\TestCase;

/**
 * A fresh state starts at depth zero with no notices and keeps the whole document as its scope.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
final class FlattenStateTest extends TestCase {
	/**
	 * A new state has depth 0 and no warnings.
	 *
	 * @return void
	 */
	public function testANewStateStartsAtDepthZeroWithoutWarnings(): void {
		$state = new FlattenState(scope: ['definitions' => ['A' => ['type' => 'object']]]);

		$this->assertSame(0, $state->depth);
		$this->assertSame([], $state->warnings);
	}//end testANewStateStartsAtDepthZeroWithoutWarnings()

	/**
	 * The scope is the document it was given, unchanged.
	 *
	 * @return void
	 */
	public function testTheScopeIsTheWholeDocument(): void {
		$document = ['$defs' => ['Base' => ['properties' => ['id' => ['type' => 'string']]]]];

		$this->assertSame($document, (new FlattenState(scope: $document))->scope);
	}//end testTheScopeIsTheWholeDocument()

	/**
	 * Depth and warnings can be changed while flattening, and two states do not share them.
	 *
	 * @return void
	 */
	public function testDepthAndWarningsAreOwnedByEachState(): void {
		$first  = new FlattenState(scope: []);
		$second = new FlattenState(scope: []);

		$first->depth++;
		$first->warnings[] = 'not mapped: if';

		$this->assertSame(1, $first->depth);
		$this->assertSame(['not mapped: if'], $first->warnings);
		$this->assertSame(0, $second->depth);
		$this->assertSame([], $second->warnings);
	}//end testDepthAndWarningsAreOwnedByEachState()

	/**
	 * The scope cannot be replaced once the state exists.
	 *
	 * @return void
	 */
	public function testTheScopeCannotBeReplaced(): void {
		$state = new FlattenState(scope: ['a' => 1]);

		$this->expectException(Error::class);
		$state->scope = ['b' => 2];
	}//end testTheScopeCannotBeReplaced()
}//end class
