<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Service\Object\DraftOwner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A scoped draft owner's scope is a lower-case letter, then lower-case
 * letters, digits and hyphens; nothing else, not even a trailing newline.
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
 */
#[CoversClass(DraftOwner::class)]
final class DraftOwnerScopeTest extends TestCase {

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function scopes(): array {
		return [
			'one letter' => ['p'],
			'a word' => ['portal'],
			'digits and hyphens' => ['portal-2-zuid'],
		];
	}//end scopes()

	#[DataProvider('scopes')]
	public function testAPlainScopeIsAccepted(string $scope): void {
		$this->assertInstanceOf(DraftOwner::class, DraftOwner::scoped(scope: $scope, reference: 'abc'));
	}//end testAPlainScopeIsAccepted()

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function badScopes(): array {
		return [
			'empty' => [''],
			'upper case' => ['Portal'],
			'a leading digit' => ['2portal'],
			'a leading hyphen' => ['-portal'],
			'an underscore' => ['portal_x'],
			'a colon' => ['portal:x'],
			'a trailing newline' => ["portal\n"],
		];
	}//end badScopes()

	#[DataProvider('badScopes')]
	public function testAnyOtherScopeIsRefused(string $scope): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A draft owner scope is lower case letters, digits and hyphens.');
		DraftOwner::scoped(scope: $scope, reference: 'abc');
	}//end testAnyOtherScopeIsRefused()
}//end class
