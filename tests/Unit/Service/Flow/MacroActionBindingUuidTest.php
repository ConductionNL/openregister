<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\MacroActionBinding;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A macro's `flow` names a stored flow only when it is exactly one uuid;
 * everything else is the name of a flow its schema declares.
 *
 * @spec openspec/specs/declared-actions/spec.md#requirement-a-macro-can-name-a-flow-its-schema-declares
 */
#[CoversClass(MacroActionBinding::class)]
final class MacroActionBindingUuidTest extends TestCase {

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function uuids(): array {
		return [
			'lower case' => ['0f6a1b2c-0000-4000-8000-000000000001'],
			'upper case' => ['0F6A1B2C-ABCD-4000-8000-00000000000F'],
			'mixed case' => ['0f6A1b2C-aBcD-4000-8000-00000000000f'],
			'the nil uuid' => ['00000000-0000-0000-0000-000000000000'],
		];
	}//end uuids()

	#[DataProvider('uuids')]
	public function testAUuidNamesAStoredFlow(string $flow): void {
		$this->assertTrue(MacroActionBinding::namesUuid(flow: $flow));
	}//end testAUuidNamesAStoredFlow()

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function names(): array {
		return [
			'a declared name' => ['Opschorten voor aanvulling'],
			'empty' => [''],
			'a trailing newline' => ["0f6a1b2c-0000-4000-8000-000000000001\n"],
			'a leading space' => [' 0f6a1b2c-0000-4000-8000-000000000001'],
			'a trailing space' => ['0f6a1b2c-0000-4000-8000-000000000001 '],
			'braces' => ['{0f6a1b2c-0000-4000-8000-000000000001}'],
			'no hyphens' => ['0f6a1b2c000040008000000000000001'],
			'one digit short' => ['0f6a1b2c-0000-4000-8000-00000000001'],
			'one digit long' => ['0f6a1b2c-0000-4000-8000-0000000000012'],
			'a non-hex letter' => ['0f6a1b2g-0000-4000-8000-000000000001'],
			'a urn' => ['urn:uuid:0f6a1b2c-0000-4000-8000-000000000001'],
			'two uuids' => ['0f6a1b2c-0000-4000-8000-000000000001,0f6a1b2c-0000-4000-8000-000000000002'],
		];
	}//end names()

	#[DataProvider('names')]
	public function testAnythingElseIsADeclaredName(string $flow): void {
		$this->assertFalse(MacroActionBinding::namesUuid(flow: $flow));
	}//end testAnythingElseIsADeclaredName()
}//end class
