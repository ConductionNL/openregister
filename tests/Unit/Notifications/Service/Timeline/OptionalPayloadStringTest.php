<?php

/**
 * Unit test for OptionalPayloadString.
 *
 * The trait reads an optional, trimmed string and an optional list off a
 * request payload: a blank, missing or wrongly typed value reads as absent.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Notifications\Service\Timeline
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Timeline;

use OCA\OpenRegister\Notifications\Service\Timeline\OptionalPayloadString;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversTrait(\OCA\OpenRegister\Notifications\Service\Timeline\OptionalPayloadString::class)]
final class OptionalPayloadStringTest extends TestCase {
	/**
	 * A host that exposes the trait's private readers.
	 *
	 * @return object
	 */
	private function reader(): object {
		return new class {
			use OptionalPayloadString;

			public function string(array $data, string $key): ?string {
				return $this->stringOrNull($data, $key);
			}

			public function list(array $data, string $key): array {
				return $this->arrayOrEmpty($data, $key);
			}
		};
	}//end reader()

	public function testAStringIsReturnedTrimmed(): void {
		$this->assertSame('Meeting notes', $this->reader()->string(['title' => "  Meeting notes\n"], 'title'));
	}//end testAStringIsReturnedTrimmed()

	public function testInnerWhitespaceIsKept(): void {
		$this->assertSame('a  b', $this->reader()->string(['title' => ' a  b '], 'title'));
	}//end testInnerWhitespaceIsKept()

	/**
	 * @return array<string,array{0:array<string,mixed>}>
	 */
	public static function absentStrings(): array {
		return [
			'missing key'     => [['other' => 'x']],
			'null'            => [['title' => null]],
			'empty string'    => [['title' => '']],
			'only whitespace' => [['title' => " \t\n "]],
			'integer'         => [['title' => 42]],
			'boolean'         => [['title' => true]],
			'array'           => [['title' => ['x']]],
		];
	}//end absentStrings()

	#[DataProvider('absentStrings')]
	public function testABlankMissingOrNonStringValueReadsAsNull(array $data): void {
		$this->assertNull($this->reader()->string($data, 'title'));
	}//end testABlankMissingOrNonStringValueReadsAsNull()

	public function testTheZeroStringIsAValue(): void {
		$this->assertSame('0', $this->reader()->string(['title' => '0'], 'title'));
	}//end testTheZeroStringIsAValue()

	public function testAListIsReturnedAsGiven(): void {
		$list = ['a', 'b', 'key' => ['nested' => 1]];

		$this->assertSame($list, $this->reader()->list(['refs' => $list], 'refs'));
	}//end testAListIsReturnedAsGiven()

	public function testAnEmptyListStaysEmpty(): void {
		$this->assertSame([], $this->reader()->list(['refs' => []], 'refs'));
	}//end testAnEmptyListStaysEmpty()

	/**
	 * @return array<string,array{0:array<string,mixed>}>
	 */
	public static function absentLists(): array {
		return [
			'missing key' => [['other' => ['x']]],
			'null'        => [['refs' => null]],
			'string'      => [['refs' => 'a,b']],
			'integer'     => [['refs' => 3]],
		];
	}//end absentLists()

	#[DataProvider('absentLists')]
	public function testAMissingOrNonArrayValueReadsAsAnEmptyList(array $data): void {
		$this->assertSame([], $this->reader()->list($data, 'refs'));
	}//end testAMissingOrNonArrayValueReadsAsAnEmptyList()
}//end class
