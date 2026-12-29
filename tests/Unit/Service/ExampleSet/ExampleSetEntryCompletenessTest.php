<?php

/**
 * Tests for whether an example-set entry has the parts its kind needs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-is-gathered-from-every-enabled-app-in-a-declared-order-req-exs-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetEntryCompleteness;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ExampleSetEntryCompleteness.
 */
class ExampleSetEntryCompletenessTest extends TestCase {

	/**
	 * Entries and whether they are complete for their kind.
	 *
	 * @return array<string, array{0: array, 1: string, 2: bool}>
	 */
	public static function entries(): array {
		$base = ['register' => 'r', 'schema' => 's'];

		return [
			'object with data'                 => [$base + ['data' => []], 'object', true],
			'object with a safe file'          => [$base + ['data' => [], 'files' => [['path' => 'docs/a.pdf']]], 'object', true],
			'object without data'              => [$base, 'object', false],
			'object without a register'        => [['schema' => 's', 'data' => []], 'object', false],
			'object with an empty schema'      => [['register' => 'r', 'schema' => '', 'data' => []], 'object', false],
			'absolute file path'               => [$base + ['data' => [], 'files' => [['path' => '/etc/passwd']]], 'object', false],
			'parent directory in path'         => [$base + ['data' => [], 'files' => [['path' => 'a/../../b']]], 'object', false],
			'leading parent directory'         => [$base + ['data' => [], 'files' => [['path' => '../b']]], 'object', false],
			'backslash in path'                => [$base + ['data' => [], 'files' => [['path' => 'a\\b']]], 'object', false],
			'NUL in path'                      => [$base + ['data' => [], 'files' => [['path' => "a\0b"]]], 'object', false],
			'empty path'                       => [$base + ['data' => [], 'files' => [['path' => '']]], 'object', false],
			'file that is not an array'        => [$base + ['data' => [], 'files' => ['a.pdf']], 'object', false],
			'dots inside a name are fine'      => [$base + ['data' => [], 'files' => [['path' => 'a..b/c.pdf']]], 'object', true],
			'change with where and set'        => [$base + ['where' => [], 'set' => []], 'change', true],
			'change with object and append'    => [$base + ['object' => 'key', 'append' => []], 'change', true],
			'change without a target'          => [$base + ['set' => []], 'change', false],
			'change without an edit'           => [$base + ['where' => []], 'change', false],
			'change whose object is not a key' => [$base + ['object' => [], 'set' => []], 'change', false],
			'change without a schema'          => [['register' => 'r', 'where' => [], 'set' => []], 'change', false],
		];
	}//end entries()

	/**
	 * Each entry is judged complete or not for its kind.
	 *
	 * @param array  $entry    The entry.
	 * @param string $kind     `object` or `change`.
	 * @param bool   $expected Whether it is complete.
	 *
	 * @return void
	 */
	#[DataProvider('entries')]
	public function testEntryCompletenessPerKind(array $entry, string $kind, bool $expected): void {
		$this->assertSame($expected, (new ExampleSetEntryCompleteness())->complete(entry: $entry, kind: $kind));
	}//end testEntryCompletenessPerKind()
}//end class
