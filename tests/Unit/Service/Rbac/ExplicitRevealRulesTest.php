<?php

/**
 * ExplicitRevealRules: which properties are explicit-reveal, how a value is
 * masked, and how a write that sends a mask back keeps the stored value.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealChangeMask;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealRules;
use OCA\OpenRegister\Service\Rbac\MaskedWrite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(ExplicitRevealRules::class)]
#[UsesClass(ExplicitRevealChangeMask::class)]
#[UsesClass(MaskedWrite::class)]
#[UsesClass(Schema::class)]
final class ExplicitRevealRulesTest extends TestCase {

	/**
	 * A schema with an explicit-reveal `iban`, an authorised but not explicit `email`, a `name`
	 * without rules, and a `bsn` with a top-level reveal that does not count.
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(
			[
				'iban'  => ['type' => 'string', 'authorization' => ['reveal' => 'explicit', 'read' => ['finance']]],
				'email' => ['type' => 'string', 'authorization' => ['read' => ['staff']]],
				'name'  => ['type' => 'string'],
				'bsn'   => ['type' => 'string', 'reveal' => 'explicit'],
				'note'  => ['type' => 'string', 'authorization' => ['reveal' => 'explicit']],
			]
		);
		return $schema;
	}

	/**
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function definitions(): array {
		return [
			'authorization reveal explicit' => [['authorization' => ['reveal' => 'explicit']], true],
			'authorization without reveal'  => [['authorization' => ['read' => ['a']]], false],
			'other reveal value'            => [['authorization' => ['reveal' => 'always']], false],
			'top-level reveal ignored'      => [['reveal' => 'explicit'], false],
			'authorization not an array'    => [['authorization' => 'explicit'], false],
			'definition not an array'       => ['explicit', false],
			'null definition'               => [null, false],
		];
	}

	#[DataProvider('definitions')]
	public function testIsExplicit(mixed $definition, bool $expected): void {
		$this->assertSame($expected, ExplicitRevealRules::isExplicit(definition: $definition));
	}

	public function testIsExplicitRulesReadsTheAuthorizationBlockItself(): void {
		$this->assertTrue(ExplicitRevealRules::isExplicitRules(rules: ['reveal' => 'explicit']));
		$this->assertFalse(ExplicitRevealRules::isExplicitRules(rules: ['reveal' => 'EXPLICIT']));
		$this->assertFalse(ExplicitRevealRules::isExplicitRules(rules: null));
	}

	public function testExplicitPropertiesListsOnlyTheAuthorizationRevealOnes(): void {
		$this->assertSame(['iban', 'note'], ExplicitRevealRules::explicitProperties(schema: $this->schema()));
		$this->assertSame([], ExplicitRevealRules::explicitProperties(schema: null));
		$this->assertSame([], ExplicitRevealRules::explicitProperties(schema: new Schema()));
	}

	/**
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function masks(): array {
		return [
			'long value keeps its last four'   => ['NL91ABNA0417164300', '*****4300'],
			'nine characters keeps four'       => ['123456789', '*****6789'],
			'eight characters shows nothing'   => ['12345678', '*****'],
			'one character shows nothing'      => ['x', '*****'],
			'multibyte counts characters'      => ['ééééééééé€', '*****ééé€'],
			'integer is masked as text'        => [1234567890, '*****7890'],
			'empty string stays empty'         => ['', ''],
			'array is not masked'              => [['a'], ''],
			'object is not masked'             => [new stdClass(), ''],
			'null is not masked'               => [null, ''],
		];
	}

	#[DataProvider('masks')]
	public function testAValueIsMaskedForItsType(mixed $value, string $expected): void {
		$this->assertSame($expected, ExplicitRevealRules::mask(value: $value));
	}

	public function testMaskAllMasksOnlySetExplicitValues(): void {
		$object = [
			'iban'  => 'NL91ABNA0417164300',
			'email' => 'someone@example.org',
			'name'  => 'Someone',
			'bsn'   => '999999990',
			'note'  => '',
		];

		$masked = ExplicitRevealRules::maskAll(schema: $this->schema(), object: $object);

		$this->assertSame(
			[
				'iban'  => '*****4300',
				'email' => 'someone@example.org',
				'name'  => 'Someone',
				'bsn'   => '999999990',
				'note'  => '',
			],
			$masked
		);
	}

	public function testMaskAllLeavesNullAndMissingValuesAlone(): void {
		$this->assertSame(['iban' => null], ExplicitRevealRules::maskAll(schema: $this->schema(), object: ['iban' => null]));
		$this->assertSame(['name' => 'x'], ExplicitRevealRules::maskAll(schema: $this->schema(), object: ['name' => 'x']));
		$this->assertSame(['iban' => 'NL91ABNA0417164300'], ExplicitRevealRules::maskAll(schema: null, object: ['iban' => 'NL91ABNA0417164300']));
	}

	public function testMaskChangesMasksBothSidesOfADiffAndAPlainValue(): void {
		$changed = [
			'iban'  => ['old' => 'NL91ABNA0417164300', 'new' => 'NL02RABO0123456789'],
			'note'  => 'a long private remark',
			'email' => ['old' => 'a@example.org', 'new' => 'b@example.org'],
		];

		$this->assertSame(
			[
				'iban'  => ['old' => '*****4300', 'new' => '*****6789'],
				'note'  => '*****mark',
				'email' => ['old' => 'a@example.org', 'new' => 'b@example.org'],
			],
			ExplicitRevealRules::maskChanges(schema: $this->schema(), changed: $changed)
		);
	}

	public function testMaskChangesSkipsExplicitPropertiesThatDidNotChange(): void {
		$this->assertSame(['name' => ['old' => 'a', 'new' => 'b']], ExplicitRevealRules::maskChanges(schema: $this->schema(), changed: ['name' => ['old' => 'a', 'new' => 'b']]));
	}

	public function testRestoreMaskedPutsTheStoredValueBackForASentMask(): void {
		$write = new MaskedWrite(
			schema: $this->schema(),
			incoming: ['iban' => '*****4300', 'name' => 'New name'],
			stored: ['iban' => 'NL91ABNA0417164300', 'name' => 'Old name'],
		);

		$this->assertSame(['iban' => 'NL91ABNA0417164300', 'name' => 'New name'], ExplicitRevealRules::restoreMasked(write: $write));
	}

	public function testRestoreMaskedKeepsANewValue(): void {
		$write = new MaskedWrite(
			schema: $this->schema(),
			incoming: ['iban' => 'NL02RABO0123456789'],
			stored: ['iban' => 'NL91ABNA0417164300'],
		);

		$this->assertSame(['iban' => 'NL02RABO0123456789'], ExplicitRevealRules::restoreMasked(write: $write));
	}

	public function testRestoreMaskedKeepsAWrongMaskAndAnEmptyStoredValue(): void {
		$wrongMask = new MaskedWrite(schema: $this->schema(), incoming: ['iban' => '*****1111'], stored: ['iban' => 'NL91ABNA0417164300']);
		$this->assertSame(['iban' => '*****1111'], ExplicitRevealRules::restoreMasked(write: $wrongMask));

		// An empty stored value has no mask, so an empty string sent is kept as sent.
		$emptyStored = new MaskedWrite(schema: $this->schema(), incoming: ['iban' => ''], stored: ['iban' => '']);
		$this->assertSame(['iban' => ''], ExplicitRevealRules::restoreMasked(write: $emptyStored));

		// A stored value without a mask (null, a list) is never put back for an empty string.
		$nullStored = new MaskedWrite(schema: $this->schema(), incoming: ['iban' => ''], stored: ['iban' => null]);
		$this->assertSame(['iban' => ''], ExplicitRevealRules::restoreMasked(write: $nullStored));
		$listStored = new MaskedWrite(schema: $this->schema(), incoming: ['iban' => ''], stored: ['iban' => ['a']]);
		$this->assertSame(['iban' => ''], ExplicitRevealRules::restoreMasked(write: $listStored));
	}

	public function testRestoreMaskedIgnoresPropertiesThatAreNotExplicitOrNotStored(): void {
		// `bsn` only has a top-level reveal, so its five stars are taken as sent.
		$write = new MaskedWrite(
			schema: $this->schema(),
			incoming: ['bsn' => '*****', 'note' => '*****mark'],
			stored: ['bsn' => '12345678'],
		);

		$this->assertSame(['bsn' => '*****', 'note' => '*****mark'], ExplicitRevealRules::restoreMasked(write: $write));
	}
}
