<?php

/**
 * Direct tests for PdokGeocoder::shapeSuggestions(): PDOK docs, under response.docs or a bare docs key, become
 * display/type/lon/lat/bagId suggestions, capped at maxItems (at least one, like the rows sent to PDOK).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Geo;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Geo\PdokConnection;
use OCA\OpenRegister\Service\Geo\PdokGeocoder;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Geo\PdokGeocoder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Geo\PdokConnection::class)]
final class PdokShapeSuggestionsTest extends TestCase {

	private const DOC = [
		'weergavenaam'        => 'Markt 1, 9999 AA Zuiddrecht',
		'type'                => 'adres',
		'centroide_ll'        => 'POINT(5.123 52.456)',
		'nummeraanduiding_id' => '0999200000000001',
	];

	/**
	 * A geocoder that never calls out.
	 *
	 * @return PdokGeocoder
	 */
	private function geocoder(): PdokGeocoder {
		return new PdokGeocoder(
			(new PdokConnection(appManager: $this->createStub(IAppManager::class), container: $this->createStub(ContainerInterface::class)))->withTransport(static fn (): array => []),
			$this->createStub(LoggerInterface::class)
		);
	}

	/**
	 * A doc becomes a suggestion with its centroid split into lon and lat.
	 *
	 * @return void
	 */
	public function testADocBecomesASuggestion(): void {
		$this->assertSame(
			[['display' => 'Markt 1, 9999 AA Zuiddrecht', 'type' => 'adres', 'lon' => 5.123, 'lat' => 52.456, 'bagId' => '0999200000000001']],
			$this->geocoder()->shapeSuggestions(['response' => ['docs' => [self::DOC]]], 5)
		);
	}

	/**
	 * A bare docs key is read too; response.docs wins when both are there.
	 *
	 * @return void
	 */
	public function testABareDocsKeyIsReadAndResponseDocsWins(): void {
		$geocoder = $this->geocoder();

		$this->assertCount(1, $geocoder->shapeSuggestions(['docs' => [self::DOC]], 5));
		$this->assertSame(
			'from response',
			$geocoder->shapeSuggestions(['response' => ['docs' => [['weergavenaam' => 'from response']]], 'docs' => [self::DOC]], 5)[0]['display']
		);
	}

	/**
	 * Suggestions are capped at maxItems, and a cap below one still gives one.
	 *
	 * @return void
	 */
	public function testSuggestionsAreCapped(): void {
		$payload = ['response' => ['docs' => [self::DOC, self::DOC, self::DOC]]];

		$this->assertCount(2, $this->geocoder()->shapeSuggestions($payload, 2));
		$this->assertCount(3, $this->geocoder()->shapeSuggestions($payload, 10));
		$this->assertCount(1, $this->geocoder()->shapeSuggestions($payload, 0));
	}

	/**
	 * Non-array docs are skipped and do not count towards the cap; a missing or broken docs list gives nothing.
	 *
	 * @return void
	 */
	public function testBrokenDocsAreSkipped(): void {
		$geocoder = $this->geocoder();

		$this->assertCount(2, $geocoder->shapeSuggestions(['response' => ['docs' => ['x', self::DOC, null, self::DOC]]], 2));
		$this->assertSame([], $geocoder->shapeSuggestions([], 5));
		$this->assertSame([], $geocoder->shapeSuggestions(['response' => ['docs' => 'none']], 5));
	}

	/**
	 * A doc without fields or with an unreadable centroid gives empty text and null coordinates.
	 *
	 * @return void
	 */
	public function testMissingFieldsGiveEmptyTextAndNullCoordinates(): void {
		$this->assertSame(
			[
				['display' => '', 'type' => '', 'lon' => null, 'lat' => null, 'bagId' => null],
				['display' => 'x', 'type' => '', 'lon' => null, 'lat' => null, 'bagId' => null],
			],
			$this->geocoder()->shapeSuggestions(['docs' => [[], ['weergavenaam' => 'x', 'centroide_ll' => 'POLYGON((1 2))']]], 5)
		);
	}
}//end class
