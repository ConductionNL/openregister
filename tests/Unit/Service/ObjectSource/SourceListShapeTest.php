<?php

/**
 * Unit tests for SourceListShape: only declared query parameters are passed
 * on, and the rows are read at the configured dot path.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\ObjectSource\SourceListShape;
use PHPUnit\Framework\TestCase;

final class SourceListShapeTest extends TestCase {
	public function testOnlyDeclaredFilledScalarParametersArePassedOn(): void {
		$config = ['query' => ['postcode', 'huisnummer', 'straat', 'land']];
		$query  = [
			'filters' => ['postcode' => '1234AB', 'huisnummer' => 12, 'straat' => '', 'geheim' => 'x'],
			'land'    => 'NL',
			'limit'   => 20,
		];

		$this->assertSame(
			['postcode' => '1234AB', 'huisnummer' => '12', 'land' => 'NL'],
			(new SourceListShape())->declaredQuery($config, $query)
		);
	}//end testOnlyDeclaredFilledScalarParametersArePassedOn()

	public function testFilterWinsOverATopLevelValueAndNonScalarsAreDropped(): void {
		$config = ['query' => ['postcode', 'ids', 7]];
		$query  = ['filters' => ['postcode' => '1234AB', 'ids' => ['a', 'b']], 'postcode' => '9999ZZ', 7 => 'seven'];

		$this->assertSame(['postcode' => '1234AB'], (new SourceListShape())->declaredQuery($config, $query));
	}//end testFilterWinsOverATopLevelValueAndNonScalarsAreDropped()

	public function testNoDeclaredQueryPassesNothing(): void {
		$this->assertSame([], (new SourceListShape())->declaredQuery([], ['filters' => ['postcode' => '1234AB']]));
	}//end testNoDeclaredQueryPassesNothing()

	public function testRowsAtADotPathKeepOnlyArrays(): void {
		$body = ['_embedded' => ['adressen' => [['id' => 1], 'noise', ['id' => 2]]]];

		$this->assertSame(
			[0 => ['id' => 1], 2 => ['id' => 2]],
			(new SourceListShape())->rows($body, '_embedded.adressen')
		);
	}//end testRowsAtADotPathKeepOnlyArrays()

	public function testABodyThatIsAListIsTheRows(): void {
		$this->assertSame([['id' => 1]], (new SourceListShape())->rows([['id' => 1]], '_embedded.adressen'));
	}//end testABodyThatIsAListIsTheRows()

	public function testAMissingOrScalarPathHasNoRows(): void {
		$shape = new SourceListShape();

		$this->assertSame([], $shape->rows(['other' => []], '_embedded.adressen'));
		$this->assertSame([], $shape->rows(['_embedded' => 'flat'], '_embedded.adressen'));
		$this->assertSame([], $shape->rows(['results' => 'x'], 'results'));
	}//end testAMissingOrScalarPathHasNoRows()
}//end class
