<?php

/**
 * PositionedDeclarationCheckTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.


use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\DiscardedAnnotations;
use OCA\OpenRegister\Db\SchemaMapper\PositionedDeclarationCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A positioned declaration check reports its position and hands the schema and the discarded annotations to its check.
 */
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\DiscardedAnnotations::class)]
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\PositionedDeclarationCheck::class)]
class PositionedDeclarationCheckTest extends TestCase {

	public function testItReportsTheGivenPosition(): void {
		$check = new PositionedDeclarationCheck(position: 250, check: static function (): void {
		});

		$this->assertSame(250, $check->position());
	}//end testItReportsTheGivenPosition()

	public function testTheCheckGetsTheSameSchemaAndDiscardedAnnotations(): void {
		$schema    = new Schema();
		$discarded = new DiscardedAnnotations();
		$seen      = [];
		$check     = new PositionedDeclarationCheck(
			position: 10,
			check: static function (Schema $s, DiscardedAnnotations $d) use (&$seen): void {
				$seen[] = [$s, $d];
			}
		);

		$check->check(schema: $schema, discarded: $discarded);

		$this->assertCount(1, $seen);
		$this->assertSame($schema, $seen[0][0]);
		$this->assertSame($discarded, $seen[0][1]);
	}//end testTheCheckGetsTheSameSchemaAndDiscardedAnnotations()

	public function testARefusalFromTheCheckReachesTheCaller(): void {
		$check = new PositionedDeclarationCheck(
			position: 10,
			check: static function (): void {
				throw new Exception('x-openregister-example: refused');
			}
		);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('x-openregister-example: refused');

		$check->check(schema: new Schema(), discarded: new DiscardedAnnotations());
	}//end testARefusalFromTheCheckReachesTheCaller()
}//end class
