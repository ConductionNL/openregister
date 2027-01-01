<?php

/**
 * AuthorizationControlKeysTest: which authorization keys are settings rather than verbs, and their values.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

use OCA\OpenRegister\Db\Schema\AuthorizationControlKeys;
use OCA\OpenRegister\Db\Schema\AuthorizationEntry;
use OCA\OpenRegister\Exception\InvalidAuthorizationRuleException;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogueInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\Schema\AuthorizationControlKeys::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\AuthorizationEntry::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UndecidablePosture::class)]
class AuthorizationControlKeysTest extends TestCase {

	/**
	 * Whether the key is a control key, for an entry at the schema level.
	 *
	 * @param int|string $key   The key.
	 * @param mixed      $value The value.
	 *
	 * @return bool
	 */
	private static function isControl(int|string $key, mixed $value): bool {
		return (new AuthorizationControlKeys())->isControlKey(new AuthorizationEntry(key: $key, value: $value, context: 'schema "zaak"'));
	}//end isControl()

	/**
	 * @return array<string, array{0: string, 1: mixed}>
	 */
	public static function validControls(): array {
		return [
			'inheritFromPublic true' => ['inheritFromPublic', true],
			'inheritFromPublic false' => ['inheritFromPublic', false],
			'scope organisation' => ['scope', 'organisation'],
			'scope private' => ['scope', 'private'],
			'onUndecidable closed' => ['onUndecidable', 'closed'],
			'onUndecidable open' => ['onUndecidable', 'open'],
			'roles map' => ['roles', ['behandelaar' => ['grp-zaken', 'grp-kcc']]],
			'empty roles map' => ['roles', []],
			'reveal explicit' => ['reveal', 'explicit'],
			'matrix, shape checked elsewhere' => ['matrix', 'anything'],
			'deny, shape checked elsewhere' => ['deny', ['x']],
			'public' => ['public', true],
		];
	}//end validControls()

	/**
	 * Control keys with a valid value are control keys.
	 *
	 * @param string $key   The key.
	 * @param mixed  $value The value.
	 *
	 * @return void
	 */
	#[DataProvider('validControls')]
	public function testValidControlKeysAreControlKeys(string $key, mixed $value): void {
		$this->assertTrue(self::isControl($key, $value));
	}//end testValidControlKeysAreControlKeys()

	/**
	 * Every key the catalogue names as a control key is one here too, so a key added there is never read as a verb.
	 *
	 * @return void
	 */
	public function testEveryCatalogueControlKeyIsRecognised(): void {
		$valid = [
			'inheritFromPublic' => true,
			'scope' => 'organisation',
			'onUndecidable' => 'closed',
			'roles' => [],
			'reveal' => 'explicit',
		];

		foreach (PermissionCatalogueInterface::CONTROL_KEYS as $key) {
			$this->assertTrue(self::isControl($key, ($valid[$key] ?? null)), $key);
		}
	}//end testEveryCatalogueControlKeyIsRecognised()

	/**
	 * @return array<string, array{0: int|string}>
	 */
	public static function verbs(): array {
		return [
			'read' => ['read'],
			'update' => ['update'],
			'unknown' => ['matrices'],
			'list index' => [0],
		];
	}//end verbs()

	/**
	 * Verbs and unknown keys are not control keys.
	 *
	 * @param int|string $key The key.
	 *
	 * @return void
	 */
	#[DataProvider('verbs')]
	public function testVerbsAreNotControlKeys(int|string $key): void {
		$this->assertFalse(self::isControl($key, ['authenticated']));
	}//end testVerbsAreNotControlKeys()

	/**
	 * @return array<string, array{0: string, 1: mixed, 2: string}>
	 */
	public static function invalidControls(): array {
		return [
			'flag not a boolean' => ['inheritFromPublic', 'yes', "Authorization flag 'inheritFromPublic' in schema \"zaak\" must be a boolean"],
			'unknown scope' => ['scope', 'public', 'Authorization scope in schema "zaak" must be one of: organisation, private'],
			'scope not a string' => ['scope', ['organisation'], 'must be one of: organisation, private'],
			'scope as a boolean' => ['scope', true, 'must be one of: organisation, private'],
			'unknown posture' => ['onUndecidable', 'maybe', "Authorization key 'onUndecidable' in schema \"zaak\" must be \"closed\" or \"open\""],
			'reveal not explicit' => ['reveal', true, "Authorization key 'reveal' in schema \"zaak\" must be \"explicit\""],
			'roles not a map' => ['roles', 'behandelaar', "Authorization 'roles' in schema \"zaak\" must be a map of role name to group ids"],
			'role without a name' => ['roles', ['  ' => ['grp']], "Authorization 'roles' in schema \"zaak\" names a role with no name"],
			'role as a list entry' => ['roles', [['grp']], 'names a role with no name'],
			'role with no groups' => ['roles', ['behandelaar' => []], "Role 'behandelaar' in schema \"zaak\" must list at least one group id"],
			'role groups not a list' => ['roles', ['behandelaar' => 'grp'], 'must list at least one group id'],
			'blank group id' => ['roles', ['behandelaar' => ['grp', ' ']], "Role 'behandelaar' in schema \"zaak\" lists a group id that is not"],
			'numeric group id' => ['roles', ['behandelaar' => [5]], 'lists a group id that is not a non-empty string'],
		];
	}//end invalidControls()

	/**
	 * A control key with a malformed value is refused with a message naming the key and its place.
	 *
	 * @param string $key     The key.
	 * @param mixed  $value   The value.
	 * @param string $message A part of the refusal.
	 *
	 * @return void
	 */
	#[DataProvider('invalidControls')]
	public function testMalformedControlValuesAreRefused(string $key, mixed $value, string $message): void {
		$this->expectException(InvalidAuthorizationRuleException::class);
		$this->expectExceptionMessage($message);

		self::isControl($key, $value);
	}//end testMalformedControlValuesAreRefused()
}//end class
