<?php

/**
 * Characterisation of SchemasController's pure helpers split out of longer units.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\SchemasController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The Accept-Language reduction and the filters write-back keep their behaviour.
 */
class SchemasControllerSmallHelpersTest extends TestCase {

	/**
	 * Header values and the language each one negotiates to.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function headers(): array {
		return [
			'empty'            => ['', 'nl'],
			'blank'            => ['   ', 'nl'],
			'single'           => ['en', 'en'],
			'list with q'      => ['de-DE;q=0.9, en;q=0.8', 'de-DE'],
			'padded'           => ['  fr ; q=1 ,nl', 'fr'],
			'leading comma'    => [',en', 'nl'],
		];
	}//end headers()

	/**
	 * The first tag wins, without its quality; Dutch when there is none.
	 *
	 * @param string $header   The Accept-Language header value.
	 * @param string $expected The negotiated language.
	 *
	 * @return void
	 */
	#[DataProvider('headers')]
	public function testFirstAcceptedLanguage(string $header, string $expected): void {
		$method = new ReflectionMethod(SchemasController::class, 'firstAcceptedLanguage');

		self::assertSame($expected, $method->invoke(null, $header));
	}//end testFirstAcceptedLanguage()

	/**
	 * Filters are put back when there are any, or when the request sent a filters key; else left off.
	 *
	 * @return void
	 */
	public function testWithFilters(): void {
		$method = new ReflectionMethod(SchemasController::class, 'withFilters');

		self::assertSame(['a' => 1], $method->invoke(null, ['a' => 1], []));
		self::assertSame(['a' => 1, 'filters' => ['x' => 'y']], $method->invoke(null, ['a' => 1], ['x' => 'y']));
		self::assertSame(['filters' => []], $method->invoke(null, ['filters' => 'raw'], []));
	}//end testWithFilters()
}//end class
