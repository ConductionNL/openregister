<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialFieldChanges;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A field update names what to set and unset, and applies it to a JSON object document only.
 */
#[CoversClass(CredentialFieldChanges::class)]
class CredentialFieldChangesTest extends TestCase {

	public function testAnUpdateThatNamesNoFieldIsRefused(): void {
		$this->expectException(CredentialAccessDeniedException::class);
		$this->expectExceptionMessage('names no field');
		new CredentialFieldChanges();
	}

	public function testAFieldBothSetAndUnsetIsRefused(): void {
		$this->expectException(CredentialAccessDeniedException::class);
		$this->expectExceptionMessage('both set and unset');
		new CredentialFieldChanges(set: ['token' => 'a'], unset: ['token']);
	}

	public function testAnEmptyFieldNameIsRefused(): void {
		$this->expectException(CredentialAccessDeniedException::class);
		$this->expectExceptionMessage('non-empty string');
		new CredentialFieldChanges(set: ['  ' => 'a']);
	}

	public function testANumericFieldNameToUnsetIsRefused(): void {
		$this->expectException(CredentialAccessDeniedException::class);
		new CredentialFieldChanges(unset: [3]);
	}

	public function testSetNamesListsTheFieldsButNeverTheirValues(): void {
		$changes = new CredentialFieldChanges(set: ['user' => 'alice', 'token' => 'secret']);

		$this->assertSame(['user', 'token'], $changes->setNames());
		$this->assertStringNotContainsString('secret', implode(',', $changes->setNames()));
	}

	public function testTheVersionIsTheSha256OfTheDocumentAndOfTheEmptyStringForNothing(): void {
		$changes = new CredentialFieldChanges(set: ['a' => 1]);

		$this->assertSame(hash('sha256', '{"a":1}'), $changes->versionOf('{"a":1}'));
		$this->assertSame(hash('sha256', ''), $changes->versionOf(null));
	}

	public function testApplyStartsAnEmptyObjectWhenNothingIsStored(): void {
		$changes = new CredentialFieldChanges(set: ['user' => 'alice']);

		$this->assertSame('{"user":"alice"}', $changes->apply(null));
		$this->assertSame('{"user":"alice"}', $changes->apply('   '));
	}

	public function testApplySetsAndUnsetsFieldsAndKeepsTheRest(): void {
		$changes = new CredentialFieldChanges(set: ['token' => 'new', 'scopes' => ['a', 'b']], unset: ['old', 'missing']);

		$result = $changes->apply('{"token":"x","old":1,"keep":{"n":true}}');

		$this->assertSame('{"token":"new","keep":{"n":true},"scopes":["a","b"]}', $result);
	}

	public function testApplyWritesSlashesAndUnicodeUnescaped(): void {
		$changes = new CredentialFieldChanges(set: ['url' => 'https://example.nl/é']);

		$this->assertSame('{"url":"https://example.nl/é"}', $changes->apply('{}'));
	}

	public function testApplyRefusesAStoredValueThatIsNotAJsonObject(): void {
		$changes = new CredentialFieldChanges(set: ['a' => 1]);

		foreach (['plain-secret', '[1,2]', '"text"', '42'] as $stored) {
			try {
				$changes->apply($stored);
				$this->fail('A stored value that is not an object must be refused: ' . $stored);
			} catch (CredentialAccessDeniedException $e) {
				$this->assertStringContainsString('JSON object', $e->getMessage());
			}
		}
	}
}
