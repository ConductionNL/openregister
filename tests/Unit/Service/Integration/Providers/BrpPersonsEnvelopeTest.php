<?php

/**
 * Characterisation tests for BrpPersonsEnvelope::personen.
 *
 * Pins which HaalCentraal envelope shapes yield person rows, in which order of
 * preference, and that non-array rows are dropped.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

use OCA\OpenRegister\Service\Integration\Providers\BrpPersonsEnvelope;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins the envelope unwrapping of a HaalCentraal response.
 *
 * @covers \OCA\OpenRegister\Service\Integration\Providers\BrpPersonsEnvelope
 */
final class BrpPersonsEnvelopeTest extends TestCase {

	/**
	 * @param array<string, mixed>             $response The decoded response.
	 * @param array<int, array<string, mixed>> $expected The person rows.
	 */
	#[DataProvider('envelopes')]
	public function testPersonsFromEveryEnvelope(array $response, array $expected): void {
		$this->assertSame($expected, (new BrpPersonsEnvelope())->persons(response: $response));
	}//end testPersonsFromEveryEnvelope()

	/**
	 * The audit metadata is typed, an empty call has empty metadata, and a degraded answer names its cause.
	 *
	 * @return void
	 */
	public function testMetaEmptyMetaAndDegraded(): void {
		$envelope = new BrpPersonsEnvelope();

		$this->assertSame(['correlationId' => '42', 'durationMs' => 7, 'status' => 200], $envelope->meta(meta: ['correlationId' => 42, 'durationMs' => '7', 'status' => '200']));
		$this->assertSame(['correlationId' => null, 'durationMs' => 0, 'status' => 0], $envelope->meta(meta: []));
		$this->assertSame($envelope->meta(meta: []), $envelope->emptyMeta());
		$this->assertSame(['unavailable' => true, 'cause' => 'down', 'results' => [], 'total' => 0], $envelope->degraded(cause: 'down'));
	}//end testMetaEmptyMetaAndDegraded()

	/**
	 * A family answer counts its rows and carries the relatives call's metadata only when that call was made.
	 *
	 * @return void
	 */
	public function testFamilyAnswerCarriesBothCallsMetadata(): void {
		$envelope = new BrpPersonsEnvelope();
		$withRelatives = $envelope->familyAnswer(
			results: [['reference' => 'r']],
			calls: ['residentCall' => ['meta' => ['status' => 200]], 'relativesCall' => ['meta' => ['status' => 206]]]
		);
		$withoutRelatives = $envelope->familyAnswer(results: [], calls: ['residentCall' => ['meta' => ['status' => 200]], 'relativesCall' => null]);

		$this->assertSame(1, $withRelatives['total']);
		$this->assertSame(200, $withRelatives['meta']['status']);
		$this->assertSame(206, $withRelatives['relativesMeta']['status']);
		$this->assertSame(0, $withoutRelatives['total']);
		$this->assertNull($withoutRelatives['relativesMeta']);
	}//end testFamilyAnswerCarriesBothCallsMetadata()

	/**
	 * @return array<string, array{0: array<mixed>, 1: array<int, array<string, mixed>>}>
	 */
	public static function envelopes(): array {
		$a = ['burgerservicenummer' => '1'];
		$b = ['burgerservicenummer' => '2'];
		return [
			'personen' => [['personen' => [$a, $b]], [$a, $b]],
			'personen wins over _embedded' => [['personen' => [$a], '_embedded' => ['personen' => [$b]]], [$a]],
			'personen not a list falls back to _embedded' => [['personen' => 'x', '_embedded' => ['personen' => [$b]]], [$b]],
			'personen null falls back to _embedded' => [['personen' => null, '_embedded' => ['personen' => [$b]]], [$b]],
			'_embedded personen' => [['_embedded' => ['personen' => [$a]]], [$a]],
			'_embedded personen not an array' => [['_embedded' => ['personen' => 'x']], []],
			'_embedded not an array' => [['_embedded' => 'x'], []],
			'bare list' => [[$a, $b], [$a, $b]],
			'bare list drops non-array rows' => [[$a, 'x', 3, null, $b], [$a, $b]],
			'personen drops non-array rows' => [['personen' => [$a, 'x', $b]], [$a, $b]],
			'empty response' => [[], []],
			'other keys' => [['total' => 2], []],
			'personen keeps its keys out' => [['personen' => ['k' => $a]], [$a]],
		];
	}//end envelopes()
}//end class
