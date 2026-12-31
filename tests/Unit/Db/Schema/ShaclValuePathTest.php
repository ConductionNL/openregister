<?php

/**
 * The checks a SHACL configuration value goes through: the path it reports, object, text, allowed
 * values and exact keys, each refusing with `shacl_config_invalid` and the path of the fault.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

use OCA\OpenRegister\Db\Schema\ShaclConfigurationException;
use OCA\OpenRegister\Db\Schema\ShaclValuePath;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
#[CoversClass(ShaclValuePath::class)]
class ShaclValuePathTest extends TestCase {
	public function testAKeyExtendsThePathWithADot(): void {
		$path = (new ShaclValuePath(path: 'shapes'))->at('0')->at('class');

		$this->assertSame(expected: 'shapes.0.class', actual: $path->path);
	}//end testAKeyExtendsThePathWithADot()

	public function testAnObjectAndAnEmptyArrayAreMaps(): void {
		$path = new ShaclValuePath(path: 'shapes.0');

		$this->assertSame(expected: ['a' => 1], actual: $path->map(['a' => 1]));
		$this->assertSame(expected: [], actual: $path->map([]));
	}//end testAnObjectAndAnEmptyArrayAreMaps()

	public function testAListOrAScalarIsNotAMapAndTheRefusalNamesThePath(): void {
		$path = new ShaclValuePath(path: 'shapes.0');

		foreach ([['x', 'y'], 'text', 3, null] as $value) {
			$refusal = $this->refusalOf(check: static fn () => $path->map($value));
			$this->assertSame(expected: 'shacl_config_invalid', actual: $refusal->getErrorCode());
			$this->assertSame(expected: 'shapes.0 must be an object.', actual: $refusal->getMessage());
			$this->assertSame(expected: ['key' => 'shapes.0'], actual: $refusal->getDetail());
		}
	}//end testAListOrAScalarIsNotAMapAndTheRefusalNamesThePath()

	public function testOnlyANonEmptyStringIsText(): void {
		$path = new ShaclValuePath(path: 'shapes.0.class');
		$path->text('Person');

		foreach (['', 5, null, ['a']] as $value) {
			$refusal = $this->refusalOf(check: static fn () => $path->text($value));
			$this->assertSame(expected: 'shapes.0.class must be a non-empty string.', actual: $refusal->getMessage());
		}
	}//end testOnlyANonEmptyStringIsText()

	public function testAValueOutsideTheAllowedOnesIsRefusedWithTheList(): void {
		$path = new ShaclValuePath(path: 'mode');
		$path->oneOf('strict', ['strict', 'lenient']);

		$refusal = $this->refusalOf(check: static fn () => $path->oneOf('loose', ['strict', 'lenient']));
		$this->assertSame(expected: 'mode must be one of: strict, lenient.', actual: $refusal->getMessage());

		$strictOnly = $this->refusalOf(check: static fn () => $path->oneOf(1, [true]));
		$this->assertSame(expected: 'shacl_config_invalid', actual: $strictOnly->getErrorCode());
	}//end testAValueOutsideTheAllowedOnesIsRefusedWithTheList()

	public function testAMapWithExactlyTheKeysPasses(): void {
		(new ShaclValuePath(path: 's'))->exactKeys(['a' => 1, 'b' => 2], ['b', 'a']);

		$this->addToAssertionCount(count: 1);
	}//end testAMapWithExactlyTheKeysPasses()

	public function testAnUnknownKeyIsRefusedByNameUnderItsOwnPath(): void {
		$refusal = $this->refusalOf(check: static fn () => (new ShaclValuePath(path: 's'))->exactKeys(['a' => 1, 'z' => 2], ['a']));

		$this->assertSame(expected: 'A shapes slice has no key "z".', actual: $refusal->getMessage());
		$this->assertSame(expected: ['key' => 's.z'], actual: $refusal->getDetail());
	}//end testAnUnknownKeyIsRefusedByNameUnderItsOwnPath()

	public function testAMissingKeyIsRefusedByNameUnderItsOwnPath(): void {
		$refusal = $this->refusalOf(check: static fn () => (new ShaclValuePath(path: 's'))->exactKeys(['a' => 1], ['a', 'b']));

		$this->assertSame(expected: 'A shapes slice needs "b".', actual: $refusal->getMessage());
		$this->assertSame(expected: ['key' => 's.b'], actual: $refusal->getDetail());
	}//end testAMissingKeyIsRefusedByNameUnderItsOwnPath()

	/**
	 * Run the check and return the refusal it throws.
	 *
	 * @param callable $check The check expected to refuse.
	 *
	 * @return ShaclConfigurationException The refusal.
	 */
	private function refusalOf(callable $check): ShaclConfigurationException {
		try {
			$check();
		} catch (ShaclConfigurationException $refusal) {
			return $refusal;
		}

		$this->fail(message: 'The check did not refuse.');
	}//end refusalOf()
}//end class
