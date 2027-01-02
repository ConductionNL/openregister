<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ExplicitRevealMaskerInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The static reads callers outside lib/Service use, and the contract's instance form: each answers
 * what ExplicitRevealRules answers, and the instance form refuses a schema that is not a stored one.
 *
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ExplicitRevealMasksTest extends TestCase {

	private function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(
			[
				'bsn'   => ['type' => 'string', 'authorization' => ['reveal' => 'explicit']],
				'iban'  => ['type' => 'string', 'authorization' => ['reveal' => 'explicit', 'read' => ['admin']]],
				'name'  => ['type' => 'string'],
				'other' => ['type' => 'string', 'authorization' => ['reveal' => 'always']],
			]
		);

		return $schema;
	}

	public function testItIsTheKernelMaskerContract(): void {
		$this->assertInstanceOf(ExplicitRevealMaskerInterface::class, new ExplicitRevealMasks());
	}

	public function testIsExplicitAnswersTheRule(): void {
		$this->assertTrue(ExplicitRevealMasks::isExplicit(['authorization' => ['reveal' => 'explicit']]));
		$this->assertFalse(ExplicitRevealMasks::isExplicit(['authorization' => ['reveal' => 'always']]));
		$this->assertFalse(ExplicitRevealMasks::isExplicit(['reveal' => 'explicit']));
		$this->assertFalse(ExplicitRevealMasks::isExplicit('explicit'));
		$this->assertFalse(ExplicitRevealMasks::isExplicit(null));
	}

	public function testExplicitPropertiesNamesOnlyTheExplicitOnes(): void {
		$this->assertSame(['bsn', 'iban'], ExplicitRevealMasks::explicitProperties($this->schema()));
		$this->assertSame(
			ExplicitRevealRules::explicitProperties($this->schema()),
			ExplicitRevealMasks::explicitProperties($this->schema())
		);
	}

	public function testExplicitPropertiesOfNoSchemaIsEmpty(): void {
		$this->assertSame([], ExplicitRevealMasks::explicitProperties(null));
		$this->assertSame([], ExplicitRevealMasks::explicitProperties(new Schema()));
	}

	public function testMaskAllMasksTheExplicitValuesAndKeepsTheRest(): void {
		$object = [
			'bsn'   => '123456782',
			'iban'  => 'NL91ABNA0417164300',
			'name'  => 'Jan',
			'other' => 'shown',
		];

		$masked = ExplicitRevealMasks::maskAll($this->schema(), $object);

		$this->assertSame(
			[
				'bsn'   => '*****6782',
				'iban'  => '*****4300',
				'name'  => 'Jan',
				'other' => 'shown',
			],
			$masked
		);
	}

	public function testMaskAllShowsNoTailOfAShortValueAndLeavesEmptyOnesAlone(): void {
		$masked = ExplicitRevealMasks::maskAll($this->schema(), ['bsn' => '1234', 'iban' => null, 'name' => '']);

		$this->assertSame(['bsn' => '*****', 'iban' => null, 'name' => ''], $masked);
	}

	public function testMaskAllWithoutASchemaChangesNothing(): void {
		$object = ['bsn' => '123456782'];

		$this->assertSame($object, ExplicitRevealMasks::maskAll(null, $object));
	}

	public function testMaskedWithAStoredSchemaMasksLikeMaskAll(): void {
		$object = ['bsn' => '123456782', 'name' => 'Jan'];

		$masked = (new ExplicitRevealMasks())->masked($this->schema(), $object);

		$this->assertSame(['bsn' => '*****6782', 'name' => 'Jan'], $masked);
		$this->assertSame(ExplicitRevealMasks::maskAll($this->schema(), $object), $masked);
	}

	public function testMaskedWithoutASchemaChangesNothing(): void {
		$this->assertSame(['bsn' => '123456782'], (new ExplicitRevealMasks())->masked(null, ['bsn' => '123456782']));
	}

	public function testMaskedRefusesASchemaThatIsNotAStoredOne(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Only a stored schema can be masked.');

		(new ExplicitRevealMasks())->masked($this->createMock(SchemaInterface::class), ['bsn' => '123456782']);
	}
}
