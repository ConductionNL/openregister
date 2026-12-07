<?php

/**
 * ExplicitRevealRules called directly: which properties are explicit-reveal, how a value is masked,
 * and that a write sending a mask back keeps the stored value.
 *
 * The class was split out of the explicit-reveal service as a stateless helper; until now it was
 * only reached through its callers.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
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

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealRules;
use OCA\OpenRegister\Service\Rbac\MaskedWrite;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ExplicitRevealRulesDirectTest extends TestCase {

	private function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(
			[
				'bsn'     => ['type' => 'string', 'authorization' => ['reveal' => 'explicit']],
				'iban'    => ['type' => 'string', 'authorization' => ['reveal' => 'explicit', 'read' => ['admin']]],
				'name'    => ['type' => 'string'],
				'top'     => ['type' => 'string', 'reveal' => 'explicit'],
				'other'   => ['type' => 'string', 'authorization' => ['reveal' => 'always']],
				'0'       => ['authorization' => ['reveal' => 'explicit']],
				'garbage' => 'explicit',
			]
		);

		return $schema;
	}

	public static function definitions(): array {
		return [
			'authorization reveal explicit'  => [['authorization' => ['reveal' => 'explicit']], true],
			'with other rules beside it'     => [['authorization' => ['reveal' => 'explicit', 'read' => ['x']]], true],
			'top-level reveal is ignored'    => [['reveal' => 'explicit'], false],
			'another reveal value'           => [['authorization' => ['reveal' => 'Explicit']], false],
			'authorization not a block'      => [['authorization' => 'explicit'], false],
			'no authorization'               => [['type' => 'string'], false],
			'definition not an array'        => ['explicit', false],
			'null definition'                => [null, false],
		];
	}

	#[DataProvider('definitions')]
	public function testIsExplicitReadsOnlyTheAuthorizationReveal(mixed $definition, bool $expected): void {
		$this->assertSame($expected, ExplicitRevealRules::isExplicit($definition));
	}

	public function testIsExplicitRulesNeedsAnArrayWithTheExactValue(): void {
		$this->assertTrue(ExplicitRevealRules::isExplicitRules(['reveal' => 'explicit']));
		$this->assertFalse(ExplicitRevealRules::isExplicitRules(['reveal' => true]));
		$this->assertFalse(ExplicitRevealRules::isExplicitRules([]));
		$this->assertFalse(ExplicitRevealRules::isExplicitRules(null));
		$this->assertFalse(ExplicitRevealRules::isExplicitRules('explicit'));
	}

	public function testExplicitPropertiesListsOnlyTheExplicitOnesAsStrings(): void {
		$this->assertSame(['bsn', 'iban', '0'], ExplicitRevealRules::explicitProperties($this->schema()));
	}

	public function testExplicitPropertiesOfNoSchemaOrNoPropertiesIsEmpty(): void {
		$this->assertSame([], ExplicitRevealRules::explicitProperties(null));
		$this->assertSame([], ExplicitRevealRules::explicitProperties(new Schema()));
	}

	public static function masks(): array {
		return [
			'long value keeps its last four'   => ['NL91ABNA0417164300', '*****4300'],
			'nine characters show a tail'      => ['123456789', '*****6789'],
			'eight characters show nothing'    => ['12345678', '*****'],
			'short value shows nothing'        => ['ab', '*****'],
			'one character shows nothing'      => ['x', '*****'],
			'empty string masks to nothing'    => ['', ''],
			'integer is masked as its text'    => [1234567890, '*****7890'],
			'float is masked as its text'      => [12.5, '*****'],
			'true is masked as one character'  => [true, '*****'],
			'false is an empty text'           => [false, ''],
			'null is not a scalar'             => [null, ''],
			'array is not a scalar'            => [['a'], ''],
			'multibyte tail counts characters' => ['ééééééééé€€€€', '*****€€€€'],
			'nine multibyte characters'        => ['ééééééééé', '*****éééé'],
		];
	}

	#[DataProvider('masks')]
	public function testMask(mixed $value, string $expected): void {
		$this->assertSame($expected, ExplicitRevealRules::mask($value));
	}

	public function testMaskAllMasksOnlySetExplicitValues(): void {
		$object = [
			'bsn'   => '123456789',
			'iban'  => '',
			'name'  => 'Jan Jansen de Vries',
			'top'   => 'abcdefghijkl',
			'0'     => null,
			'extra' => 'kept',
		];

		$masked = ExplicitRevealRules::maskAll($this->schema(), $object);

		$this->assertSame(
			[
				'bsn'   => '*****6789',
				'iban'  => '',
				'name'  => 'Jan Jansen de Vries',
				'top'   => 'abcdefghijkl',
				'0'     => null,
				'extra' => 'kept',
			],
			$masked
		);
	}

	public function testMaskAllWithoutSchemaChangesNothing(): void {
		$object = ['bsn' => '123456789'];
		$this->assertSame($object, ExplicitRevealRules::maskAll(null, $object));
	}

	public function testMaskAllLeavesAbsentPropertiesAbsent(): void {
		$this->assertSame(['name' => 'x'], ExplicitRevealRules::maskAll($this->schema(), ['name' => 'x']));
	}

	public function testMaskChangesMasksDiffsAndPlainValuesOfExplicitPropertiesOnly(): void {
		$changed = [
			'bsn'  => ['old' => '123456789', 'new' => '987654321'],
			'iban' => 'NL91ABNA0417164300',
			'name' => ['old' => 'Jan', 'new' => 'Piet'],
		];

		$masked = ExplicitRevealRules::maskChanges($this->schema(), $changed);

		$this->assertSame(['old' => '*****6789', 'new' => '*****4321'], $masked['bsn']);
		$this->assertSame('*****4300', $masked['iban']);
		$this->assertSame(['old' => 'Jan', 'new' => 'Piet'], $masked['name']);
		$this->assertArrayNotHasKey('0', $masked);
	}

	public function testMaskChangesWithoutSchemaChangesNothing(): void {
		$changed = ['bsn' => '123456789'];
		$this->assertSame($changed, ExplicitRevealRules::maskChanges(null, $changed));
	}

	public function testRestoreMaskedPutsTheStoredValueBackWhereTheMaskWasSent(): void {
		$write = new MaskedWrite(
			schema: $this->schema(),
			incoming: [
				'bsn'  => '*****6789',
				'iban' => 'NL02RABO0123456789',
				'name' => '*****6789',
				'0'    => '*****',
			],
			stored: [
				'bsn'  => '123456789',
				'iban' => 'NL91ABNA0417164300',
				'name' => '123456789',
			]
		);

		$this->assertSame(
			[
				'bsn'  => '123456789',
				'iban' => 'NL02RABO0123456789',
				'name' => '*****6789',
				'0'    => '*****',
			],
			ExplicitRevealRules::restoreMasked($write)
		);
	}

	public function testRestoreMaskedNeverRestoresAnEmptyStoredValue(): void {
		$write = new MaskedWrite(
			schema: $this->schema(),
			incoming: ['bsn' => ''],
			stored: ['bsn' => '']
		);

		$this->assertSame(['bsn' => ''], ExplicitRevealRules::restoreMasked($write));

		$cleared = new MaskedWrite(schema: $this->schema(), incoming: ['bsn' => ''], stored: ['bsn' => null]);

		$this->assertSame(['bsn' => ''], ExplicitRevealRules::restoreMasked($cleared));
	}

	public function testRestoreMaskedKeepsANewValueThatDiffersFromTheMask(): void {
		$write = new MaskedWrite(
			schema: $this->schema(),
			incoming: ['bsn' => '*****1111'],
			stored: ['bsn' => '123456789']
		);

		$this->assertSame(['bsn' => '*****1111'], ExplicitRevealRules::restoreMasked($write));
	}

	public function testRestoreMaskedWithoutSchemaReturnsThePayload(): void {
		$write = new MaskedWrite(schema: null, incoming: ['bsn' => '*****6789'], stored: ['bsn' => '123456789']);

		$this->assertSame(['bsn' => '*****6789'], ExplicitRevealRules::restoreMasked($write));
	}
}
