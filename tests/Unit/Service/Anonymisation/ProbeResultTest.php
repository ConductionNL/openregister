<?php

/**
 * Unit test for ProbeResult.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/anonymiser-backend-selection/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Service\Anonymisation\ProbeResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Anonymisation\ProbeResult::class)]
class ProbeResultTest extends TestCase {

	public function testItSerialisesItsFourFields(): void {
		$result = new ProbeResult(reachable: false, latencyMs: null, error: ProbeResult::ERROR_TIMEOUT, probedAt: '2026-12-27T19:00:00+00:00');

		$this->assertSame(
			expected: [
				'reachable' => false,
				'latencyMs' => null,
				'error'     => 'timeout',
				'probedAt'  => '2026-12-27T19:00:00+00:00',
			],
			actual: $result->jsonSerialize()
		);
		$this->assertSame(
			expected: '{"reachable":true,"latencyMs":42,"error":null,"probedAt":"now"}',
			actual: json_encode(new ProbeResult(reachable: true, latencyMs: 42, error: null, probedAt: 'now'))
		);
	}

	#[DataProvider('httpMessageProvider')]
	public function testAnHttpMessageMapsToItsErrorCode(string $message, string $expected): void {
		$this->assertSame(expected: $expected, actual: ProbeResult::errorFromHttpMessage(message: $message));
	}

	public static function httpMessageProvider(): array {
		return [
			'curl timeout'        => ['cURL error 28: Operation timed out after 5001 milliseconds', ProbeResult::ERROR_TIMEOUT],
			'timeout, upper case' => ['Connection TIMEOUT', ProbeResult::ERROR_TIMEOUT],
			'unresolved host'     => ['cURL error 6: Could not resolve host: presidio', ProbeResult::ERROR_DNS_ERROR],
			'unknown name'        => ['getaddrinfo: Name or service not known', ProbeResult::ERROR_DNS_ERROR],
			'refused'             => ['cURL error 7: Failed to connect: Connection refused', ProbeResult::ERROR_CONNECT_REFUSED],
			'anything else'       => ['SSL certificate problem', ProbeResult::ERROR_CONNECT_REFUSED],
		];
	}

	public function testEveryErrorCodeIsListedOnce(): void {
		$this->assertCount(expectedCount: 9, haystack: ProbeResult::ERRORS);
		$this->assertSame(expected: ProbeResult::ERRORS, actual: array_values(array_unique(ProbeResult::ERRORS)));
		$this->assertContains(needle: ProbeResult::ERROR_NOT_CONFIGURED, haystack: ProbeResult::ERRORS);
	}
}//end class
