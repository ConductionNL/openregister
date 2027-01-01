<?php

/**
 * What a probe of the configured Presidio endpoint reports.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/app-connections/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Kernel\Contracts\Core\FileSettingsReaderInterface;
use OCA\OpenRegister\Service\Anonymisation\PresidioHealthProbe;
use OCA\OpenRegister\Service\Anonymisation\ProbeResult;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(PresidioHealthProbe::class)]
#[UsesClass(ProbeResult::class)]
final class PresidioHealthProbeTest extends TestCase {

	/**
	 * The probe over this endpoint setting and HTTP client.
	 *
	 * @param string       $endpoint The stored presidioApiEndpoint.
	 * @param IClient|null $client   The client the factory hands out, or null when none may be asked for.
	 *
	 * @return PresidioHealthProbe
	 */
	private function probe(string $endpoint, ?IClient $client): PresidioHealthProbe {
		$settings = $this->createMock(FileSettingsReaderInterface::class);
		$settings->method('getFileSettingsOnly')->willReturn(['presidioApiEndpoint' => $endpoint]);

		$clients = $this->createMock(IClientService::class);
		if ($client === null) {
			$clients->expects($this->never())->method('newClient');
		} else {
			$clients->method('newClient')->willReturn($client);
		}

		return new PresidioHealthProbe(clientService: $clients, fileSettingsHandler: $settings);
	}//end probe()

	/**
	 * A client whose health call answers this status.
	 *
	 * @param int $status The HTTP status.
	 *
	 * @return IClient
	 */
	private function answering(int $status): IClient {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$client = $this->createMock(IClient::class);
		$client->expects($this->once())->method('get')->with(
			'http://presidio:3000/health',
			['timeout' => 10, 'connect_timeout' => 5]
		)->willReturn($response);

		return $client;
	}//end answering()

	/**
	 * Without an endpoint nothing is asked and the probe says not configured.
	 *
	 * @return void
	 */
	public function testNoEndpointIsNotConfigured(): void {
		$result = $this->probe(endpoint: '  ', client: null)->probe();

		$this->assertFalse($result->reachable);
		$this->assertSame(ProbeResult::ERROR_NOT_CONFIGURED, $result->error);
		$this->assertNull($result->latencyMs);
	}//end testNoEndpointIsNotConfigured()

	/**
	 * Each health status and what the probe makes of it.
	 *
	 * @return array<string, array{int, bool, string|null}>
	 */
	public static function statusCases(): array {
		return [
			'200 is reachable' => [200, true, null],
			'299 is reachable' => [299, true, null],
			'300 is a 4xx-class refusal' => [300, false, ProbeResult::ERROR_HTTP_4XX],
			'404 is a 4xx'     => [404, false, ProbeResult::ERROR_HTTP_4XX],
			'500 is a 5xx'     => [500, false, ProbeResult::ERROR_HTTP_5XX],
			'199 is a 4xx-class refusal' => [199, false, ProbeResult::ERROR_HTTP_4XX],
		];
	}//end statusCases()

	/**
	 * The health answer decides reachability; the latency is measured either way,
	 * and a trailing slash on the endpoint is dropped.
	 *
	 * @param int         $status    The HTTP status.
	 * @param bool        $reachable Whether the probe reports reachable.
	 * @param string|null $error     The error it reports.
	 *
	 * @return void
	 */
	#[DataProvider('statusCases')]
	public function testTheHealthStatusDecides(int $status, bool $reachable, ?string $error): void {
		$result = $this->probe(endpoint: ' http://presidio:3000/ ', client: $this->answering(status: $status))->probe();

		$this->assertSame($reachable, $result->reachable);
		$this->assertSame($error, $result->error);
		$this->assertIsInt($result->latencyMs);
		$this->assertGreaterThanOrEqual(0, $result->latencyMs);
	}//end testTheHealthStatusDecides()

	/**
	 * A failed request is mapped from its message, with no latency.
	 *
	 * @return void
	 */
	public function testAFailedRequestIsMappedFromItsMessage(): void {
		$client = $this->createMock(IClient::class);
		$client->method('get')->willThrowException(new RuntimeException('cURL error 28: Operation timed out'));

		$result = $this->probe(endpoint: 'http://presidio:3000', client: $client)->probe();

		$this->assertFalse($result->reachable);
		$this->assertSame(ProbeResult::ERROR_TIMEOUT, $result->error);
		$this->assertNull($result->latencyMs);
	}//end testAFailedRequestIsMappedFromItsMessage()
}//end class
