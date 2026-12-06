<?php

/**
 * The schemas OpenRegister's own registers open to anonymous readers, by name.
 *
 * Task 2 of rbac-default-authenticated: before the absent-authorization default
 * flips to authenticated, every intended-public schema carries an explicit
 * `public` read rule, and each app asserts that set BY NAME. A count passes
 * while the wrong schemas are marked.
 *
 * The audit (docs/rbac-unmarked-schema-audit.md, re-run 29 Nov 2026) found no
 * unmarked OpenRegister schema that a `#[PublicPage]` endpoint reads with RBAC
 * on: `form` and `journey` are read with `_rbac: false` behind the form's own
 * `access` field, and `tree` is a query parameter. So this pins the set that is
 * already declared, and that no schema anywhere grants `public` a write.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/rbac-default-authenticated/specs/rbac-default-authenticated/spec.md#requirement-an-unmarked-schema-must-require-an-authenticated-caller
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class RegisterPublicReadSetTest extends TestCase {

	/**
	 * Every schema an OpenRegister register lets `public` read, as "<file>#<schema>".
	 *
	 * Adding a row here is the deliberate act the default flip asks for. Removing
	 * one turns that surface off for anonymous readers.
	 *
	 * @var list<string>
	 */
	private const PUBLIC_READ = [
		'bag_register.json#nummeraanduiding',
		'bag_register.json#pand',
		'bag_register.json#verblijfsobject',
		'brp_register.json#ingeschreven-persoon',
		'kvk_register.json#maatschappelijke-activiteit',
		'kvk_register.json#vestiging',
		'openregister_mock_register.json#concept',
		'openregister_mock_register.json#conceptScheme',
		'ori_register.json#agendapunt',
		'ori_register.json#fractie',
		'ori_register.json#raadsdocument',
		'ori_register.json#raadslid',
		'ori_register.json#stemming',
		'ori_register.json#vergadering',
		'vocabulary_register.json#concept',
		'vocabulary_register.json#conceptScheme',
	];

	/**
	 * The set of schemas granting `public` read is exactly the declared one, by name.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/rbac-default-authenticated/specs/rbac-default-authenticated/spec.md#requirement-an-unmarked-schema-must-require-an-authenticated-caller
	 */
	public function testThePublicReadSetIsExactlyTheDeclaredOneByName(): void {
		$found = [];
		foreach (self::schemasByFile() as $key => $schema) {
			if (self::grantsPublic(authorization: $schema['authorization'] ?? null, action: 'read') === true) {
				$found[] = $key;
			}
		}

		sort($found);
		$this->assertSame(self::PUBLIC_READ, $found);
	}//end testThePublicReadSetIsExactlyTheDeclaredOneByName()

	/**
	 * No schema grants an anonymous caller a write, and none opts in with `public: true`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/rbac-default-authenticated/specs/rbac-default-authenticated/spec.md#requirement-an-unmarked-schema-must-require-an-authenticated-caller
	 */
	public function testNoSchemaGrantsAnAnonymousWrite(): void {
		$writes = [];
		foreach (self::schemasByFile() as $key => $schema) {
			$authorization = $schema['authorization'] ?? null;
			if (is_array($authorization) === true && ($authorization['public'] ?? null) === true) {
				$writes[] = $key . ' public:true';
			}

			foreach (['create', 'update', 'delete', 'destroy'] as $action) {
				if (self::grantsPublic(authorization: $authorization, action: $action) === true) {
					$writes[] = $key . ' ' . $action;
				}
			}
		}

		$this->assertSame([], $writes);
	}//end testNoSchemaGrantsAnAnonymousWrite()

	/**
	 * The reader of this test recognises a public rule in each shape a register writes it.
	 *
	 * Without this, a reader that missed a shape would report an empty set and the
	 * write assertion above would pass for the wrong reason.
	 *
	 * @return void
	 */
	public function testEveryRuleShapeIsRecognised(): void {
		$this->assertTrue(self::grantsPublic(authorization: ['read' => ['public']], action: 'read'));
		$this->assertTrue(self::grantsPublic(authorization: ['read' => [['group' => 'public', 'match' => ['a' => 1]]]], action: 'read'));
		$this->assertFalse(self::grantsPublic(authorization: ['read' => ['authenticated']], action: 'read'));
		$this->assertFalse(self::grantsPublic(authorization: ['read' => ['public']], action: 'create'));
		$this->assertFalse(self::grantsPublic(authorization: null, action: 'read'));
	}//end testEveryRuleShapeIsRecognised()

	/**
	 * Every schema of every register file, keyed "<file>#<schema>".
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function schemasByFile(): array {
		$out   = [];
		$files = glob(__DIR__ . '/../../../lib/Settings/*register*.json');
		self::assertNotEmpty($files);
		foreach ($files as $file) {
			$decoded = json_decode((string)file_get_contents($file), true);
			self::assertIsArray($decoded, basename($file) . ' must be valid JSON');
			foreach (($decoded['components']['schemas'] ?? []) as $name => $schema) {
				if (is_array($schema) === true) {
					$out[basename($file) . '#' . $name] = $schema;
				}
			}
		}

		return $out;
	}//end schemasByFile()

	/**
	 * Whether an authorization block lets the `public` group perform an action.
	 *
	 * @param mixed  $authorization The schema's authorization block.
	 * @param string $action        The action.
	 *
	 * @return bool True when a rule for the action names `public`.
	 */
	private static function grantsPublic(mixed $authorization, string $action): bool {
		if (is_array($authorization) === false || is_array($authorization[$action] ?? null) === false) {
			return false;
		}

		foreach ($authorization[$action] as $rule) {
			$group = $rule;
			if (is_array($rule) === true) {
				$group = ($rule['group'] ?? null);
			}

			if ($group === 'public') {
				return true;
			}
		}

		return false;
	}//end grantsPublic()
}//end class
