<?php

/**
 * Unit tests for BrokerHttpCall: the injected header, the request options, the answer and the redacted failure.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\BrokerCallRun;
use OCA\OpenRegister\Service\Credential\BrokerHttpCall;
use OCA\OpenRegister\Service\Credential\CredentialUpstreamException;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The outbound call of the broker, over a mocked HTTP client.
 */
final class BrokerHttpCallTest extends TestCase {

	/**
	 * A POST run with a caller header that tries to set the auth header and the host.
	 *
	 * @return BrokerCallRun
	 */
	private function callRun(): BrokerCallRun {
		$run = new BrokerCallRun();
		$run->credentialId = 'cred-1';
		$run->method = 'POST';
		$run->url = 'https://api.example.org/repos/x';
		$run->headers = ['X-Trace' => 'abc', 'authorization' => 'forged', 'Host' => 'evil.example'];
		$run->body = '{"a":1}';
		$run->provider = ['authScheme' => ['header' => 'Authorization', 'template' => 'Bearer {secret}']];
		return $run;
	}//end callRun()

	public function testTheSecretIsInjectedAndTheCallersAuthAndHostHeadersAreDropped(): void {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(201);
		$response->method('getHeaders')->willReturn(['Content-Type' => ['application/json']]);
		$response->method('getBody')->willReturn('{"ok":true}');

		$client = $this->createMock(IClient::class);
		$client->expects(self::once())->method('request')
			->with('POST', 'https://api.example.org/repos/x', [
				'headers' => ['X-Trace' => 'abc', 'Authorization' => 'Bearer s3cret'],
				'http_errors' => false,
				'body' => '{"a":1}',
			])
			->willReturn($response);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);

		$answer = (new BrokerHttpCall(clientService: $clients, logger: $this->createMock(LoggerInterface::class)))
			->performCall(run: $this->callRun(), secret: 's3cret');

		self::assertSame(['status' => 201, 'headers' => ['Content-Type' => ['application/json']], 'body' => '{"ok":true}'], $answer);
	}//end testTheSecretIsInjectedAndTheCallersAuthAndHostHeadersAreDropped()

	public function testAStreamBodyIsRead(): void {
		$stream = fopen('php://memory', 'r+');
		fwrite($stream, 'streamed');
		rewind($stream);
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(200);
		$response->method('getHeaders')->willReturn([]);
		$response->method('getBody')->willReturn($stream);
		$client = $this->createMock(IClient::class);
		$client->method('request')->willReturn($response);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);

		$run = $this->callRun();
		$run->body = null;
		$answer = (new BrokerHttpCall(clientService: $clients, logger: $this->createMock(LoggerInterface::class)))
			->performCall(run: $run, secret: 's3cret');

		self::assertSame('streamed', $answer['body']);
	}//end testAStreamBodyIsRead()

	public function testATransportFailureIsLoggedWithTheSecretRedacted(): void {
		$client = $this->createMock(IClient::class);
		$client->method('request')->willThrowException(new RuntimeException('refused for token s3cret'));
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error')->with(
			'[CredentialBrokerService] upstream call failed',
			['credential' => 'cred-1', 'error' => 'RuntimeException: refused for token [redacted]']
		);

		$this->expectException(CredentialUpstreamException::class);
		$this->expectExceptionMessage('Upstream request failed: RuntimeException: refused for token [redacted]');
		(new BrokerHttpCall(clientService: $clients, logger: $logger))->performCall(run: $this->callRun(), secret: 's3cret');
	}//end testATransportFailureIsLoggedWithTheSecretRedacted()
}//end class
