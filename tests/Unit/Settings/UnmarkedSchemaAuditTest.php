<?php

/**
 * Every OpenRegister schema without an authorization block has a stated intent.
 *
 * The audit table for openregister in docs/rbac-unmarked-schema-audit.md lists, by
 * name, every schema of lib/Settings/*register*.json that declares no authorization
 * and whose register declares none, as docs/scripts/rbac-public-endpoint-survey.py
 * counts them. This test compares the two, so a new unmarked schema fails until it
 * is added to the table with an intent.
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
 * @spec openspec/specs/rbac-default-authenticated/spec.md#requirement-an-unmarked-schema-must-require-an-authenticated-caller
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class UnmarkedSchemaAuditTest extends TestCase {

	private const INTENTS = ['public', 'authenticated', 'restricted'];

	/**
	 * The unmarked schemas in the register files are exactly those in the audit table, by name.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-default-authenticated/spec.md#requirement-an-unmarked-schema-must-require-an-authenticated-caller
	 */
	public function testTheAuditTableListsEveryUnmarkedSchemaByName(): void {
		$unmarked = self::unmarkedSchemas();
		$listed   = array_keys(self::auditTable());

		sort($unmarked);
		sort($listed);

		$this->assertSame($unmarked, $listed);
	}//end testTheAuditTableListsEveryUnmarkedSchemaByName()

	/**
	 * Every row of the audit table names a known intent.
	 *
	 * @return void
	 */
	public function testEveryRowStatesAKnownIntent(): void {
		foreach (self::auditTable() as $schema => $intent) {
			$this->assertContains($intent, self::INTENTS, $schema . ' has no stated intent');
		}
	}//end testEveryRowStatesAKnownIntent()

	/**
	 * A schema the table calls public carries an explicit `public` read rule.
	 *
	 * Unmarked schemas have none by definition, so a public row is only valid for a
	 * schema that has been marked; the table lists unmarked ones, so none may be public.
	 *
	 * @return void
	 */
	public function testNoUnmarkedSchemaIsRecordedAsPublic(): void {
		$this->assertNotContains('public', array_values(self::auditTable()));
	}//end testNoUnmarkedSchemaIsRecordedAsPublic()

	/**
	 * The reader of this test finds both the table rows and the schemas.
	 *
	 * Without it an empty reader would make the comparison above pass for the wrong reason.
	 *
	 * @return void
	 */
	public function testTheReadersFindSomething(): void {
		$this->assertNotEmpty(self::auditTable());
		$this->assertNotEmpty(self::unmarkedSchemas());
	}//end testTheReadersFindSomething()

	/**
	 * Lowercased-name keyed rows of the openregister table: schema => intent.
	 *
	 * @return array<string, string>
	 */
	private static function auditTable(): array {
		$doc = (string)file_get_contents(__DIR__ . '/../../../docs/rbac-unmarked-schema-audit.md');
		$pos = strpos($doc, '### openregister');
		self::assertNotFalse($pos, 'the openregister section is missing from the audit');

		$section = substr($doc, ($pos + 1));
		$end     = strpos($section, "\n### ");
		if ($end !== false) {
			$section = substr($section, 0, $end);
		}

		$rows = [];
		preg_match_all('/^\| `([^`]+)` \| (\w+) \|$/m', $section, $matches, PREG_SET_ORDER);
		foreach ($matches as $match) {
			$rows[strtolower($match[1])] = $match[2];
		}

		return $rows;
	}//end auditTable()

	/**
	 * Lowercased names of the schemas with no authorization of their own or of their register.
	 *
	 * Mirrors docs/scripts/rbac-public-endpoint-survey.py: the app's own registers are read
	 * before mock and example ones, and a schema already seen is never overwritten.
	 *
	 * @return list<string>
	 */
	private static function unmarkedSchemas(): array {
		$files = glob(__DIR__ . '/../../../lib/Settings/*register*.json');
		self::assertNotEmpty($files);
		usort(
			$files,
			static function (string $left, string $right): int {
				$leftMock  = (str_contains(basename($left), 'mock') || str_contains(basename($left), 'example'));
				$rightMock = (str_contains(basename($right), 'mock') || str_contains(basename($right), 'example'));
				return [$leftMock, basename($left)] <=> [$rightMock, basename($right)];
			}
		);

		$seen = [];
		foreach ($files as $file) {
			$decoded = json_decode((string)file_get_contents($file), true);
			self::assertIsArray($decoded, basename($file) . ' must be valid JSON');

			$registerMarked = [];
			foreach (($decoded['components']['registers'] ?? []) as $register) {
				if (is_array($register) === true && empty($register['authorization']) === false && is_array($register['authorization']) === true) {
					foreach (($register['schemas'] ?? []) as $slug) {
						if (is_string($slug) === true) {
							$registerMarked[strtolower($slug)] = true;
						}
					}
				}
			}

			foreach (($decoded['components']['schemas'] ?? []) as $name => $schema) {
				$key = strtolower((string)$name);
				if (is_array($schema) === false || isset($seen[$key]) === true) {
					continue;
				}

				$slug = strtolower((string)($schema['slug'] ?? $name));
				$seen[$key] = (is_array($schema['authorization'] ?? null) === true
					|| isset($registerMarked[$key]) === true
					|| isset($registerMarked[$slug]) === true);
			}
		}

		return array_keys(array_filter($seen, static fn (bool $marked): bool => $marked === false));
	}//end unmarkedSchemas()
}//end class
