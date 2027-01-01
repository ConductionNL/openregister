<?php

/**
 * RedactionIrreversibilityVerifier: findings come in route order, and residuals lead the findings.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Anonymisation\RedactionIrreversibilityVerifier;
use OCA\OpenRegister\Service\Anonymisation\RedactionLeakRoute;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\Anonymisation\RedactionIrreversibilityVerifier::class)]
class RedactionIrreversibilityVerifierOrderTest extends TestCase {

	public function testFindingsFollowTheRouteOrderNotTheReadersOrder(): void {
		$regions = array_reverse(array_fill_keys(RedactionLeakRoute::ALL, 'jan jansen'), true);

		$result = $this->scan($regions);

		$this->assertSame(RedactionIrreversibilityVerifier::LEAKING, $result['verdict']);
		$this->assertSame(RedactionLeakRoute::ALL, $result['routesChecked']);
		$this->assertSame(RedactionLeakRoute::ALL, array_column($result['findings'], 'route'));
	}

	public function testAMissingRouteWithNothingFoundIsUnverifiableAndNamesIt(): void {
		$regions = array_fill_keys(RedactionLeakRoute::ALL, '');
		unset($regions[RedactionLeakRoute::XMP], $regions[RedactionLeakRoute::EXIF]);

		$result = $this->scan(array_reverse($regions, true));

		$this->assertSame(RedactionIrreversibilityVerifier::UNVERIFIABLE, $result['verdict']);
		$this->assertSame(array_values(array_diff(RedactionLeakRoute::ALL, [RedactionLeakRoute::XMP, RedactionLeakRoute::EXIF])), $result['routesChecked']);
		$this->assertSame('not every route could be examined: ' . RedactionLeakRoute::XMP . ', ' . RedactionLeakRoute::EXIF, $result['reason']);
	}

	public function testAMissingRouteWithAFindingIsLeaking(): void {
		$result = $this->scan([RedactionLeakRoute::XMP => 'jan jansen']);

		$this->assertSame(RedactionIrreversibilityVerifier::LEAKING, $result['verdict']);
		$this->assertSame([RedactionLeakRoute::XMP], $result['routesChecked']);
	}

	public function testResidualsLeadTheFindingsAndKeepTheOthersInOrder(): void {
		$result = (new RedactionIrreversibilityVerifier())->withResiduals(
			[
				'outputMode' => 'pdf',
				'routesChecked' => [RedactionLeakRoute::EXIF],
				'findings' => [
					['route' => RedactionLeakRoute::EXIF, 'count' => 1],
					'not a finding',
					['route' => RedactionLeakRoute::TEXT_UNDER_MARK, 'count' => 1],
					['route' => RedactionLeakRoute::XMP, 'count' => 2],
					['route' => RedactionLeakRoute::TEXT_UNDER_MARK, 'count' => 5],
				],
			],
			3
		);

		$routes = [RedactionLeakRoute::TEXT_UNDER_MARK, RedactionLeakRoute::EXIF, RedactionLeakRoute::XMP];
		$this->assertSame($routes, array_column($result['findings'], 'route'));
		$this->assertSame([5, 1, 2], array_column($result['findings'], 'count'));
		$this->assertSame([RedactionLeakRoute::EXIF, RedactionLeakRoute::TEXT_UNDER_MARK], $result['routesChecked']);
		$this->assertFalse($result['mayBePublished']);
	}

	public function testResidualsAboveEveryFoundCountSetTheCount(): void {
		$result = (new RedactionIrreversibilityVerifier())->withResiduals(
			['findings' => [['route' => RedactionLeakRoute::TEXT_UNDER_MARK, 'count' => 1]]],
			4
		);

		$this->assertSame([4], array_column($result['findings'], 'count'));
		$this->assertSame('', $result['outputMode']);
	}

	/**
	 * @param array<string, string> $regions The region of each route.
	 *
	 * @return array<string, mixed> The scan result.
	 */
	private function scan(array $regions): array {
		$verifier = new RedactionIrreversibilityVerifier();
		$examined = (new ReflectionMethod($verifier, 'examine'))->invoke($verifier, $regions, ['jan jansen' => ['jan jansen']]);
		return (new ReflectionMethod($verifier, 'resultFor'))->invoke($verifier, $examined, 'pdf');
	}
}
