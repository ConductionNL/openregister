<?php

/**
 * Unit tests for AcceptHeaderNegotiation: whether an `Accept` header prefers one media type.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\JsonLd
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\JsonLd;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\JsonLd\AcceptHeaderNegotiation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\JsonLd\AcceptHeaderNegotiation
 */
final class AcceptHeaderNegotiationTest extends TestCase {

	private const LD = 'application/ld+json';

	/**
	 * Headers and whether they prefer JSON-LD.
	 *
	 * @return array<string, array{0: string, 1: bool}> The cases.
	 */
	public static function headers(): array {
		return [
			'empty header'                          => ['', false],
			'only json-ld'                          => ['application/ld+json', true],
			'case and spaces are ignored'           => ['  Application/LD+JSON ; q=1', true],
			'plain json'                            => ['application/json', false],
			'full wildcard'                         => ['*/*', false],
			'subtype wildcard'                      => ['application/*', false],
			'json-ld weighted higher'               => ['application/json;q=0.5, application/ld+json;q=0.9', true],
			'json weighted higher'                  => ['application/ld+json;q=0.5, application/json', false],
			'equal weight, json-ld beats wildcard'  => ['*/*, application/ld+json', true],
			'equal weight and rank, first wins'     => ['application/json, application/ld+json', false],
			'json-ld first on a full tie'           => ['application/ld+json, application/json', true],
			'json-ld refused with q=0'              => ['application/ld+json;q=0', false],
			'the last q parameter counts'           => ['application/json;q=0.9, application/ld+json;q=0.1;q=1', true],
			'empty parts are skipped'               => [', ,application/ld+json', true],
		];
	}

	#[DataProvider('headers')]
	public function testPrefers(string $accept, bool $expected): void {
		$this->assertSame($expected, (new AcceptHeaderNegotiation())->prefers($accept, self::LD));
	}

	public function testItAnswersForTheMediaTypeAskedAbout(): void {
		$negotiation = new AcceptHeaderNegotiation();

		$this->assertTrue($negotiation->prefers('application/json', 'application/json'));
		$this->assertFalse($negotiation->prefers('application/json', self::LD));
	}
}//end class
