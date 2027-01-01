<?php

/**
 * Unit tests for BaselineDiff.
 *
 * Pins when a freshly read schema source differs from the baseline it was
 * imported with: key order never counts, list order does, and an include list
 * narrows the comparison to the named keys.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check;

use OCA\OpenRegister\Service\SchemaImport\Check\BaselineDiff;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins which differences between a fresh source and its baseline count.
 */
final class BaselineDiffTest extends TestCase {

	/**
	 * The fresh source is compared with the baseline as the import source records it.
	 *
	 * @param array<string,mixed> $fresh        The source as read now.
	 * @param array<string,mixed> $importSource The schema's import source (baseline, include).
	 * @param bool                $expected     Whether it differs.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testTheFreshSourceIsComparedWithTheBaseline(array $fresh, array $importSource, bool $expected): void {
		$this->assertSame(expected: $expected, actual: (new BaselineDiff())->differs(fresh: $fresh, importSource: $importSource));
	}//end testTheFreshSourceIsComparedWithTheBaseline()

	/**
	 * Fresh sources, import sources, and whether they differ.
	 *
	 * @return array<string,array{array<string,mixed>,array<string,mixed>,bool}>
	 */
	public static function cases(): array {
		$baseline = ['title' => 'Case', 'properties' => ['b' => ['type' => 'string'], 'a' => ['type' => 'integer']], 'required' => ['a', 'b']];

		return [
			'identical'                         => [$baseline, ['baseline' => $baseline], false],
			'keys in another order'             => [
				['required' => ['a', 'b'], 'properties' => ['a' => ['type' => 'integer'], 'b' => ['type' => 'string']], 'title' => 'Case'],
				['baseline' => $baseline],
				false,
			],
			'nested keys in another order'      => [
				['title' => 'X', 'meta' => ['z' => 1, 'y' => ['q' => 1, 'p' => 2]]],
				['baseline' => ['meta' => ['y' => ['p' => 2, 'q' => 1], 'z' => 1], 'title' => 'X']],
				false,
			],
			'a list in another order'           => [
				['required' => ['b', 'a']],
				['baseline' => ['required' => ['a', 'b']]],
				true,
			],
			'a changed value'                   => [
				['title' => 'Zaak'],
				['baseline' => ['title' => 'Case']],
				true,
			],
			'an added key'                      => [
				['title' => 'Case', 'description' => 'new'],
				['baseline' => ['title' => 'Case']],
				true,
			],
			'no baseline recorded'              => [['title' => 'Case'], [], true],
			'empty source and no baseline'      => [[], [], false],
			'include ignores the other keys'    => [
				['title' => 'Zaak', 'properties' => ['a' => 1]],
				['baseline' => ['title' => 'Case', 'properties' => ['a' => 1]], 'include' => ['properties']],
				false,
			],
			'include still sees its own keys'   => [
				['title' => 'Case', 'properties' => ['a' => 2]],
				['baseline' => ['title' => 'Case', 'properties' => ['a' => 1]], 'include' => ['properties']],
				true,
			],
			'include key missing on one side'   => [
				['title' => 'Case'],
				['baseline' => ['title' => 'Case', 'properties' => ['a' => 1]], 'include' => ['properties']],
				true,
			],
			'include as a single string'        => [
				['title' => 'Zaak', 'required' => ['a']],
				['baseline' => ['title' => 'Case', 'required' => ['a']], 'include' => 'required'],
				false,
			],
			'an empty include compares all'     => [
				['title' => 'Zaak'],
				['baseline' => ['title' => 'Case'], 'include' => []],
				true,
			],
			'a scalar compared strictly'        => [
				['version' => '1'],
				['baseline' => ['version' => 1]],
				true,
			],
		];
	}//end cases()
}//end class
