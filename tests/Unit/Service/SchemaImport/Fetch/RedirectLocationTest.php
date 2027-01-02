<?php

/**
 * Unit tests for RedirectLocation: a Location header resolved against the URL that sent it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Fetch
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Fetch;

use OCA\OpenRegister\Service\SchemaImport\Fetch\RedirectLocation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * One case per branch of resolve() and its port suffix.
 */
class RedirectLocationTest extends TestCase {

	/**
	 * Base URL, Location header, expected absolute target.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function cases(): array {
		return [
			'absolute https kept'            => ['https://a.example/x/y.json', 'https://b.example/z.json', 'https://b.example/z.json'],
			'absolute http kept, any case'   => ['https://a.example/x', 'HTTP://b.example/z', 'HTTP://b.example/z'],
			'root-relative uses the origin'  => ['https://a.example/x/y.json', '/other/z.json', 'https://a.example/other/z.json'],
			'root-relative keeps the port'   => ['http://a.example:8080/x/y.json', '/z.json', 'http://a.example:8080/z.json'],
			'relative uses the base folder'  => ['https://a.example/x/y.json', 'z.json', 'https://a.example/x/z.json'],
			'relative from a deeper folder'  => ['https://a.example/x/y/w.json', 'z.json', 'https://a.example/x/y/z.json'],
			'relative from the root file'    => ['https://a.example/y.json', 'z.json', 'https://a.example/z.json'],
			'relative with no base path'     => ['https://a.example', 'z.json', 'https://a.example/z.json'],
			'relative keeps the port'        => ['https://a.example:8443/x/y.json', 'z.json', 'https://a.example:8443/x/z.json'],
			'base without scheme uses https' => ['//a.example/x/y.json', '/z.json', 'https://a.example/z.json'],
		];
	}//end cases()

	/**
	 * The Location header becomes an absolute URL.
	 *
	 * @param string $base     The URL that answered with the redirect.
	 * @param string $location The Location header.
	 * @param string $expected The absolute target.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testTheLocationBecomesAnAbsoluteUrl(string $base, string $location, string $expected): void {
		$this->assertSame(expected: $expected, actual: (new RedirectLocation(base: $base))->resolve(location: $location));
	}//end testTheLocationBecomesAnAbsoluteUrl()

}//end class
