<?php

/**
 * ContentSearchHandler's probe-filter test: underscore options, empty or numeric keys and an
 * empty `@self` are no filter; any other key is.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/search-index/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\ContentSearchHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\Object\ContentSearchHandler::class)]
final class ContentSearchPropertyFilterTest extends TestCase {

	/**
	 * The cases: probe, whether it filters.
	 *
	 * @return array<string, array{0: array<int|string, mixed>, 1: bool}>
	 */
	public static function cases(): array {
		return [
			'empty probe'            => [[], false],
			'only options'           => [['_limit' => 10, '_order' => ['a' => 'asc']], false],
			'numeric key'            => [[0 => 'x'], false],
			'empty key'              => [['' => 'x'], false],
			'@self empty array'      => [['@self' => []], false],
			'@self scalar'           => [['@self' => 'x'], false],
			'@self with a filter'    => [['@self' => ['owner' => 'a']], true],
			'property filter'        => [['name' => 'x'], true],
			'option then property'   => [['_limit' => 1, 'name' => 'x'], true],
		];
	}//end cases()

	/**
	 * Each probe is judged as before the helpers were split out.
	 *
	 * @param array<int|string, mixed> $probe    The probe.
	 * @param bool                     $expected Whether it filters.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testHasPropertyFilters(array $probe, bool $expected): void {
		$method = new ReflectionMethod(ContentSearchHandler::class, 'hasPropertyFilters');
		self::assertSame(expected: $expected, actual: $method->invoke(null, $probe));
	}//end testHasPropertyFilters()
}//end class
