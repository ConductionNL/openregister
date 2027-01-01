<?php

/**
 * Direct test for ExportService::extractLanguageSlot.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/register-i18n/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\ExportService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Which `field_lang` export headers read a language slot, and which do not.
 */
#[CoversClass(\OCA\OpenRegister\Service\ExportService::class)]
class ExportServiceLanguageSlotTest extends TestCase {

	/**
	 * @return array<string, array{0: string, 1: string|null}>
	 */
	public static function headers(): array {
		return [
			'plain language'               => ['title_nl', 'Hallo'],
			'region tag'                   => ['title_en-GB', 'Hi'],
			'last underscore splits'       => ['long_title_nl', 'Lang'],
			'integer slot is a string'     => ['count_nl', '4'],
			'array slot'                   => ['tags_nl', null],
			'missing language'             => ['title_de', null],
			'plain value, not a map'       => ['plain_nl', null],
			'no underscore'                => ['title', null],
			'leading underscore'           => ['_nl', null],
			'trailing underscore'          => ['title_', null],
			'language starts with a digit' => ['title_1nl', null],
			'language too long'            => ['title_abcdefghijklmnopq', null],
			'language with a newline'      => ["title_nl\n", null],
		];
	}//end headers()

	#[DataProvider('headers')]
	public function testExtractLanguageSlot(string $header, ?string $expected): void {
		$data = [
			'title'      => ['nl' => 'Hallo', 'en-GB' => 'Hi', "nl\n" => 'Newline', 'abcdefghijklmnopq' => 'Long'],
			'long_title' => ['nl' => 'Lang'],
			'count'      => ['nl' => 4],
			'tags'       => ['nl' => ['a']],
			'plain'      => 'text',
			''           => ['nl' => 'empty field'],
		];

		$service = (new ReflectionClass(ExportService::class))->newInstanceWithoutConstructor();
		$method  = new \ReflectionMethod(ExportService::class, 'extractLanguageSlot');

		$this->assertSame($expected, $method->invoke($service, $data, $header));
	}//end testExtractLanguageSlot()
}//end class
