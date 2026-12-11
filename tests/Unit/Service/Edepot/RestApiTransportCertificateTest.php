<?php

/**
 * A certificate-authenticated REST API transport sends no credential header.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Edepot
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Response;
use OCA\OpenRegister\Service\Edepot\Transport\RestApiTransport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The connection probe of a certificate-authenticated transport.
 */
#[CoversClass(RestApiTransport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Edepot\Transport\HttpSipTransport::class)]
class RestApiTransportCertificateTest extends TestCase {

	/**
	 * Certificate auth lives at the HTTP client, so the probe carries no auth header and succeeds below 400.
	 *
	 * @return void
	 */
	public function testACertificateProbeCarriesNoAuthHeader(): void {
		$client = $this->createMock(Client::class);
		$client->expects($this->once())->method('get')
			->with('https://edepot.example/api', ['headers' => [], 'timeout' => 10])
			->willReturn(new Response(204));

		$connected = (new RestApiTransport($client, new NullLogger()))->testConnection(
			['endpointUrl' => 'https://edepot.example/api', 'authenticationType' => 'certificate']
		);

		$this->assertTrue($connected);
	}//end testACertificateProbeCarriesNoAuthHeader()
}//end class
