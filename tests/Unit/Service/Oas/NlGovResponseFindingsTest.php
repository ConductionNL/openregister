<?php

/**
 * Unit tests for NlGovResponseFindings: the version header, the mandatory
 * security headers and date-time offsets, judged on one response.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Oas
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/oas-validation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Oas\NlGovResponseFindings;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\TestCase;

final class NlGovResponseFindingsTest extends TestCase {
	private const ALL_SECURITY = [
		'Cache-Control' => 'no-store',
		'Content-Security-Policy' => "default-src 'none'",
		'Strict-Transport-Security' => 'max-age=31536000',
		'X-Content-Type-Options' => 'nosniff',
		'X-Frame-Options' => 'DENY',
	];

	/**
	 * A response carrying exactly these headers.
	 *
	 * @param array<string, string> $headers The headers.
	 *
	 * @return IResponse The response.
	 */
	private function response(array $headers): IResponse {
		$response = $this->createMock(IResponse::class);
		$response->method('getHeader')->willReturnCallback(
			static fn (string $name): string => ($headers[$name] ?? '')
		);

		return $response;
	}//end response()

	public function testFullVersionHeaderHasNoFinding(): void {
		$this->assertSame([], (new NlGovResponseFindings())->version($this->response(['API-Version' => '1.2.3']), '/zaken'));
	}//end testFullVersionHeaderHasNoFinding()

	public function testMissingVersionHeaderIsAFinding(): void {
		$findings = (new NlGovResponseFindings())->version($this->response([]), '/zaken');

		$this->assertSame([['path' => '/zaken', 'message' => 'The response carries no API-Version header.']], $findings);
	}//end testMissingVersionHeaderIsAFinding()

	public function testPartialVersionHeaderIsAFinding(): void {
		$findings = (new NlGovResponseFindings())->version($this->response(['API-Version' => '1.2']), '/zaken');

		$this->assertCount(1, $findings);
		$this->assertStringContainsString('"1.2", not a full major.minor.patch', $findings[0]['message']);
	}//end testPartialVersionHeaderIsAFinding()

	public function testFullVersionAcceptsPreReleaseAndBuild(): void {
		$findings = new NlGovResponseFindings();

		$this->assertTrue($findings->isFullVersion('2.0.0-rc.1+build.5'));
		$this->assertTrue($findings->isFullVersion(' 1.2.3 '));
		$this->assertFalse($findings->isFullVersion('v1.2.3'));
	}//end testFullVersionAcceptsPreReleaseAndBuild()

	public function testAllSecurityHeadersPresentHasNoFinding(): void {
		$this->assertSame([], (new NlGovResponseFindings())->security($this->response(self::ALL_SECURITY), '/zaken'));
	}//end testAllSecurityHeadersPresentHasNoFinding()

	public function testMissingAndWrongSecurityHeadersAreEachAFinding(): void {
		$headers = self::ALL_SECURITY;
		unset($headers['X-Frame-Options']);
		$headers['X-Content-Type-Options'] = 'sniff-away';

		$messages = array_column((new NlGovResponseFindings())->security($this->response($headers), '/zaken'), 'message');

		$this->assertSame(
			[
				'X-Content-Type-Options is "sniff-away", expected "nosniff".',
				'The response carries no X-Frame-Options header.',
			],
			$messages
		);
	}//end testMissingAndWrongSecurityHeadersAreEachAFinding()

	public function testNakedDateTimesAreCountedWithTheFirstAsExample(): void {
		$body = json_encode(
			[
				'results' => [
					['created' => '2026-12-27T06:30:00', 'updated' => '2026-12-27T06:30:00+01:00'],
					['created' => '2026-12-26 10:00'],
				],
			]
		);

		$findings = (new NlGovResponseFindings())->timezone((string) $body, '/zaken');

		$this->assertSame(
			[['path' => '/zaken', 'message' => '2 date-time values carry no time zone offset, for example "2026-12-27T06:30:00".']],
			$findings
		);
	}//end testNakedDateTimesAreCountedWithTheFirstAsExample()

	public function testOffsetsOrABodyThatIsNotJsonHaveNoFinding(): void {
		$findings = new NlGovResponseFindings();

		$this->assertSame([], $findings->timezone('{"created":"2026-12-27T06:30:00Z"}', '/zaken'));
		$this->assertSame([], $findings->timezone('not json', '/zaken'));
	}//end testOffsetsOrABodyThatIsNotJsonHaveNoFinding()
}//end class
