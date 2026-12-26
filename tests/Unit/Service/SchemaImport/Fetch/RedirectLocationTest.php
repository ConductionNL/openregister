<?php

/**
 * Unit tests for RedirectLocation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Fetch
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Fetch;

use OCA\OpenRegister\Service\SchemaImport\Fetch\RedirectLocation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A Location header resolves against the URL that answered with the redirect.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
#[CoversClass(RedirectLocation::class)]
final class RedirectLocationTest extends TestCase {

	/**
	 * Base URL, Location header and the URL it resolves to.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function locations(): array {
		return [
			'absolute https is kept'             => ['https://a.example/x/y.json', 'https://b.example/z.json', 'https://b.example/z.json'],
			'absolute http in caps is kept'      => ['https://a.example/x/y.json', 'HTTP://b.example/z.json', 'HTTP://b.example/z.json'],
			'root-relative keeps the origin'     => ['https://a.example/x/y.json', '/other/z.json', 'https://a.example/other/z.json'],
			'root-relative keeps the port'       => ['http://a.example:8080/x/y.json', '/z.json', 'http://a.example:8080/z.json'],
			'relative goes next to the document' => ['https://a.example/x/y.json', 'z.json', 'https://a.example/x/z.json'],
			'relative keeps the port'            => ['https://a.example:8443/x/y/doc.json', 'z.json', 'https://a.example:8443/x/y/z.json'],
			'relative on a root document'        => ['https://a.example/doc.json', 'z.json', 'https://a.example/z.json'],
			'relative on a base without a path'  => ['https://a.example', 'z.json', 'https://a.example/z.json'],
			'no scheme on the base means https'  => ['//a.example/x/y.json', '/z.json', 'https://a.example/z.json'],
		];
	}//end locations()

	/**
	 * Each form of Location header resolves to the expected absolute URL.
	 *
	 * @param string $base     The URL that answered.
	 * @param string $location The Location header.
	 * @param string $expected The absolute target.
	 *
	 * @return void
	 */
	#[DataProvider('locations')]
	public function testResolvesTheLocationAgainstTheBase(string $base, string $location, string $expected): void {
		$this->assertSame(expected: $expected, actual: (new RedirectLocation(base: $base))->resolve(location: $location));
	}//end testResolvesTheLocationAgainstTheBase()
}//end class
