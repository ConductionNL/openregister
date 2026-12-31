<?php

/**
 * InheritedAppraisal::valuesOf: a list property stays a list, anything else is wrapped as one value.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\InheritedAppraisal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\Archival\InheritedAppraisal::class)]
final class InheritedAppraisalValuesOfTest extends TestCase {

	/**
	 * Call the private static valuesOf.
	 *
	 * @param array<string, mixed> $data     The object data.
	 * @param string               $property The property.
	 *
	 * @return list<mixed>
	 */
	private static function valuesOf(array $data, string $property): array {
		$method = new ReflectionMethod(InheritedAppraisal::class, 'valuesOf');
		return $method->invoke(null, $data, $property);
	}//end valuesOf()

	/**
	 * The cases: data, property, expected list.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: list<mixed>}>
	 */
	public static function cases(): array {
		return [
			'missing property'   => [[], 'parent', [null]],
			'single uuid'        => [['parent' => 'a-uuid'], 'parent', ['a-uuid']],
			'list of uuids'      => [['parent' => ['a', 'b']], 'parent', ['a', 'b']],
			'empty list'         => [['parent' => []], 'parent', []],
			'embedded object'    => [['parent' => ['id' => 'a']], 'parent', [['id' => 'a']]],
		];
	}//end cases()

	/**
	 * Each shape comes back as the list of values the walk reads.
	 *
	 * @param array<string, mixed> $data     The object data.
	 * @param string               $property The property.
	 * @param list<mixed>          $expected The expected values.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testValuesOf(array $data, string $property, array $expected): void {
		self::assertSame(expected: $expected, actual: self::valuesOf(data: $data, property: $property));
	}//end testValuesOf()
}//end class
