<?php

/**
 * Unit test for ScalarText.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

use OCA\OpenRegister\Kernel\Contracts\Core\ScalarText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ScalarText::class)]
class ScalarTextTest extends TestCase {

	/**
	 * Values and their text form.
	 *
	 * @return array<string, array{0: mixed, 1: string|null}>
	 */
	public static function cases(): array {
		return [
			'null is empty' => [null, ''],
			'true' => [true, 'true'],
			'false' => [false, 'false'],
			'an integer' => [42, '42'],
			'a float' => [1.5, '1.5'],
			'a string stays as it is' => ['abc', 'abc'],
			'zero is not empty' => [0, '0'],
			'a list is not a primitive' => [[1, 2], null],
			'an object is not a primitive' => [new \stdClass(), null],
		];
	}//end cases()

	#[DataProvider('cases')]
	public function testOf(mixed $value, ?string $expected): void {
		self::assertSame(expected: $expected, actual: ScalarText::of(value: $value));
	}//end testOf()
}//end class
