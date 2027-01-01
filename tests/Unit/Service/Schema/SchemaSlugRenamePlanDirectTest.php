<?php

/**
 * SchemaSlugRenamePlan called directly: whether a migration plan asks for a slug rename, and the
 * sentence a wrong one is refused with.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Schema\SchemaSlugRename;
use OCA\OpenRegister\Service\Schema\SchemaSlugRenamePlan;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SchemaSlugRenamePlanDirectTest extends TestCase {

	private const ALONE = 'A renameSchema transform must be the only transform in its plan.';

	private const NEEDS = 'renameSchema transform #0 requires "from" and "to".';

	private const SELF = 'renameSchema transform #0 renames a slug to itself.';

	public static function plans(): array {
		$op = SchemaSlugRename::OP;

		return [
			'one rename'                    => [[['op' => $op, 'from' => 'a', 'to' => 'b']], true],
			'a rename after another step'   => [[['op' => 'rename', 'from' => 'x'], ['op' => $op]], true],
			'keyed steps'                   => [['first' => ['op' => $op]], true],
			'no rename'                     => [[['op' => 'rename'], ['op' => 'cast']], false],
			'op of another case'            => [[['op' => 'RenameSchema']], false],
			'step that is no array'         => [[$op], false],
			'step without op'               => [[['from' => 'a', 'to' => 'b']], false],
			'empty plan'                    => [[], false],
		];
	}

	#[DataProvider('plans')]
	public function testIsSlugRename(array $plan, bool $expected): void {
		$this->assertSame($expected, SchemaSlugRenamePlan::isSlugRename($plan));
	}

	public static function problemCases(): array {
		$op = SchemaSlugRename::OP;

		return [
			'valid'                      => [[['op' => $op, 'from' => 'cases', 'to' => 'zaken']], []],
			'valid, keyed and padded'    => [['k' => ['op' => $op, 'from' => ' cases ', 'to' => 'zaken']], []],
			'empty plan'                 => [[], [self::ALONE]],
			'combined with another step' => [[['op' => $op, 'from' => 'a', 'to' => 'b'], ['op' => 'cast']], [self::ALONE]],
			'no from'                    => [[['op' => $op, 'to' => 'b']], [self::NEEDS]],
			'no to'                      => [[['op' => $op, 'from' => 'a']], [self::NEEDS]],
			'blank from'                 => [[['op' => $op, 'from' => '   ', 'to' => 'b']], [self::NEEDS]],
			'from not a string'          => [[['op' => $op, 'from' => 12, 'to' => 'b']], [self::NEEDS]],
			'to not a string'            => [[['op' => $op, 'from' => 'a', 'to' => ['b']]], [self::NEEDS]],
			'to itself'                  => [[['op' => $op, 'from' => 'a', 'to' => 'a']], [self::SELF]],
			'to itself after trimming'   => [[['op' => $op, 'from' => 'a ', 'to' => ' a']], [self::SELF]],
			'case differs, not itself'   => [[['op' => $op, 'from' => 'a', 'to' => 'A']], []],
		];
	}

	#[DataProvider('problemCases')]
	public function testProblems(array $plan, array $expected): void {
		$this->assertSame($expected, SchemaSlugRenamePlan::problems($plan));
	}

	public function testSlugOfTrimsStringsAndRefusesEverythingElse(): void {
		$this->assertSame('cases', SchemaSlugRenamePlan::slugOf("\t cases \n"));
		$this->assertSame('', SchemaSlugRenamePlan::slugOf('  '));
		$this->assertSame('', SchemaSlugRenamePlan::slugOf(null));
		$this->assertSame('', SchemaSlugRenamePlan::slugOf(5));
		$this->assertSame('', SchemaSlugRenamePlan::slugOf(['a']));
	}
}
