<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Search\SearchIndex;

use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * How SearchIndexText turns one value into text.
 */
#[CoversClass(\OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexText::class)]
final class SearchIndexTextPartTest extends TestCase {

	public static function values(): array {
		return [
			'null'         => [null, ''],
			'false'        => [false, ''],
			'true'         => [true, '1'],
			'a padded str' => ['  zaak  ', 'zaak'],
			'a number'     => [42, '42'],
			'an empty list' => [[], ''],
			'an empty map' => [new \stdClass(), ''],
			'a list'       => [['a', 'b/c'], '["a","b/c"]'],
			'a map'        => [['naam' => 'Één'], '{"naam":"Één"}'],
		];
	}

	#[DataProvider('values')]
	public function testAValueBecomesItsText(mixed $value, string $expected): void {
		$this->assertSame($expected, (new ReflectionMethod(SearchIndexText::class, 'part'))->invoke(null, $value));
	}
}
