<?php

/**
 * OpenRegister OpenConnector Transport
 *
 * Transmits SIP packages to e-Depot systems via OpenConnector synchronization.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Edepot\Transport
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Edepot\Transport;

use GuzzleHttp\Client;
use OCA\OpenRegister\Service\Edepot\EdepotSipHandoverEvent;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * OpenConnector transport for e-Depot SIP packages.
 *
 * Creates a synchronization job in OpenConnector with the SIP file as payload.
 * Transfer status is tracked via OpenConnector's call log.
 *
 * IN-PROCESS FIRST (#1262). Without a `baseUrl` the connector is the one on this
 * instance, so the package is handed over through {@see EdepotSipHandoverEvent}
 * and never leaves the PHP process. A `baseUrl` names another instance, which
 * only HTTP can reach.
 *
 * @spec openspec/specs/edepot-transfer/spec.md#requirement-a-connector-on-the-same-instance-gets-the-sip-package-in-process
 *
 * @psalm-suppress UnusedClass
 */
class OpenConnectorTransport extends HttpSipTransport implements OpenConnectorTransportInterface {

	use SipTransportSteps;

	/**
	 * Constructor.
	 *
	 * @param Client                $httpClient      HTTP client, for a connector on another instance.
	 * @param LoggerInterface       $logger          Logger.
	 * @param IEventDispatcher|null $eventDispatcher Dispatcher, for a connector on this instance.
	 */
	public function __construct(
		Client $httpClient,
		LoggerInterface $logger,
		private readonly ?IEventDispatcher $eventDispatcher = null,
	) {
		parent::__construct(httpClient: $httpClient, logger: $logger);
	}//end __construct()
	/**
	 * Send a SIP package via OpenConnector.
	 *
	 * @param string $sipFilePath The local path to the SIP ZIP archive.
	 * @param array<string,mixed> $config OpenConnector configuration: sourceId, baseUrl.
	 *
	 * @return TransportResult The result of the transport.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-assemble-sip-packages-for-e-depot-transfer
	 */
	#[\Override]
	public function send(string $sipFilePath, array $config): TransportResult {
		$this->logger->info(
			message: '[OpenConnectorTransport] Starting OpenConnector transfer',
			context: ['sourceId' => ($config['sourceId'] ?? 'unknown')]
		);

		try {
			return $this->transfer(sipFilePath: $sipFilePath, config: $config);
		} catch (\Exception $e) {
			return $this->failedTransfer(cause: $e, message: '[OpenConnectorTransport] Transfer failed');
		}
	}//end send()

	/**
	 * Hand the package over in process, or post it to the remote connector.
	 *
	 * @param string              $sipFilePath The local path to the SIP ZIP archive.
	 * @param array<string,mixed> $config      OpenConnector configuration: sourceId, baseUrl.
	 *
	 * @return TransportResult The result of the transport.
	 *
	 * @throws \Exception When the config is not sendable or the transfer fails.
	 */
	private function transfer(string $sipFilePath, array $config): TransportResult {
		$this->assertSendable(sipFilePath: $sipFilePath, config: $config);

		if ($this->isLocal(config: $config) === true) {
			return $this->handOverInProcess(sipFilePath: $sipFilePath, sourceId: (string)$config['sourceId']);
		}

		return $this->jobResult(
			sourceId: $config['sourceId'],
			response: $this->postSynchronization(sipFilePath: $sipFilePath, config: $config)
		);
	}//end transfer()

	/**
	 * Test OpenConnector connection.
	 *
	 * @param array<string,mixed> $config OpenConnector configuration.
	 *
	 * @return bool True if connection test succeeds.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-assemble-sip-packages-for-e-depot-transfer
	 */
	#[\Override]
	public function testConnection(array $config): bool {
		try {
			$this->validateConfig(config: $config);

			if ($this->isLocal(config: $config) === true) {
				return $this->handover(event: new EdepotSipHandoverEvent(sourceId: (string)$config['sourceId'], payload: null))->getReference() !== null;
			}

			return $this->probeSource(config: $config);
		} catch (\Exception $e) {
			return $this->failedConnectionTest(cause: $e, message: '[OpenConnectorTransport] Connection test failed');
		}
	}//end testConnection()

	/**
	 * Whether the connector is the one on this instance: no `baseUrl` names another one.
	 *
	 * @param array<string, mixed> $config The transport config.
	 *
	 * @return bool True when the handover stays in process.
	 */
	private function isLocal(array $config): bool {
		return trim((string)($config['baseUrl'] ?? '')) === '';
	}//end isLocal()

	/**
	 * Hand the SIP package to the connector on this instance, in process.
	 *
	 * @param string $sipFilePath The SIP package path.
	 * @param string $sourceId    The connector source.
	 *
	 * @return TransportResult The accepted transfer, or why it failed.
	 *
	 * @throws RuntimeException When no connector on this instance answered, or it refused.
	 */
	private function handOverInProcess(string $sipFilePath, string $sourceId): TransportResult {
		$event = $this->handover(event: new EdepotSipHandoverEvent(sourceId: $sourceId, payload: $this->sipPayload(sipFilePath: $sipFilePath)));
		if ($event->getRefusal() !== null) {
			throw new RuntimeException('The connector refused the SIP package: ' . $event->getRefusal());
		}

		$this->logger->info(
			message: '[OpenConnectorTransport] SIP package handed over in process',
			context: ['sourceId' => $sourceId, 'reference' => $event->getReference()]
		);

		return new TransportResult(transferReference: $event->getReference());
	}//end handOverInProcess()

	/**
	 * Dispatch a handover and insist that a connector answered it.
	 *
	 * @param EdepotSipHandoverEvent $event The handover or probe.
	 *
	 * @return EdepotSipHandoverEvent The answered event.
	 *
	 * @throws RuntimeException When no connector on this instance answered.
	 */
	private function handover(EdepotSipHandoverEvent $event): EdepotSipHandoverEvent {
		$this->eventDispatcher?->dispatchTyped($event);
		if ($event->isAnswered() === false) {
			throw new RuntimeException(
				'No connector on this instance took source ' . $event->getSourceId()
				. '. Install integriq, or set baseUrl to reach a connector on another instance.'
			);
		}

		return $event;
	}//end handover()

	/**
	 * Ask the connector to push the SIP package through its source.
	 *
	 * @param string               $sipFilePath The SIP package path.
	 * @param array<string, mixed> $config      The transport config (sourceId, baseUrl, appId).
	 *
	 * @return ResponseInterface The connector's answer.
	 */
	private function postSynchronization(string $sipFilePath, array $config): ResponseInterface {
		$baseUrl = rtrim((string)$config['baseUrl'], '/');
		$appId = $this->remoteAppId(config: $config);

		return $this->httpClient->post(
			"{$baseUrl}/index.php/apps/{$appId}/api/synchronizations",
			[
				'json' => [
					'sourceId' => $config['sourceId'],
					'action' => 'push',
					'payload' => $this->sipPayload(sipFilePath: $sipFilePath),
				],
				'timeout' => 60,
			]
		);
	}//end postSynchronization()

	/**
	 * The push payload that names the SIP package.
	 *
	 * @param string $sipFilePath The SIP package path.
	 *
	 * @return array{type: string, filePath: string, fileName: string, fileSize: int|false}
	 */
	private function sipPayload(string $sipFilePath): array {
		return [
			'type' => 'sip_package',
			'filePath' => $sipFilePath,
			'fileName' => basename($sipFilePath),
			'fileSize' => filesize($sipFilePath),
		];
	}//end sipPayload()

	/**
	 * The result of a created synchronization job, referenced by its call log id.
	 *
	 * @param mixed             $sourceId The connector source id.
	 * @param ResponseInterface $response The connector's answer.
	 *
	 * @return TransportResult The successful result.
	 */
	private function jobResult(mixed $sourceId, ResponseInterface $response): TransportResult {
		$body = json_decode((string)$response->getBody(), true);
		$callLogId = ($body['callLogId'] ?? $body['id'] ?? null);

		$this->logger->info(
			message: '[OpenConnectorTransport] Synchronization job created',
			context: [
				'sourceId' => $sourceId,
				'callLogId' => $callLogId,
			]
		);

		return new TransportResult(transferReference: (string)$callLogId);
	}//end jobResult()

	/**
	 * Whether the source answers on the remote connector, trying each app id the
	 * remote may have registered, newest first; the first non-404 decides.
	 *
	 * @param array<string, mixed> $config The transport config.
	 *
	 * @return bool True when the source answered below 400.
	 */
	private function probeSource(array $config): bool {
		$baseUrl = rtrim((string)$config['baseUrl'], '/');
		foreach ($this->remoteAppIdCandidates(config: $config) as $appId) {
			$response = $this->httpClient->get(
				"{$baseUrl}/index.php/apps/{$appId}/api/sources/{$config['sourceId']}",
				['timeout' => 10, 'http_errors' => false]
			);
			if ($response->getStatusCode() !== 404) {
				return ($response->getStatusCode() < 400);
			}
		}

		return false;
	}//end probeSource()

	/**
	 * Candidate app ids for the REMOTE instance, newest first.
	 *
	 * OpenConnector was renamed to integriq. The new id ships on development;
	 * beta and main still register the old one. This transport talks to another
	 * instance over HTTP, so the local IAppManager cannot answer which id that
	 * instance uses — and a URL segment is a routing key, so guessing wrong is
	 * a 404 rather than an error we could interpret.
	 *
	 * An explicit `appId` in the transport config wins when set; otherwise both
	 * names are offered, newest first.
	 *
	 * @param array<string,mixed> $config OpenConnector configuration.
	 *
	 * @return list<string> Candidate ids in priority order.
	 */
	private function remoteAppIdCandidates(array $config): array {
		$configured = trim((string)($config['appId'] ?? ''));
		if ($configured !== '') {
			return [$configured];
		}

		return ['integriq', 'openconnector'];
	}//end remoteAppIdCandidates()

	/**
	 * The app id to address the remote instance with.
	 *
	 * `send()` performs a state-changing POST, so it does not probe — a probe
	 * would risk creating the synchronisation twice. It takes the first
	 * candidate, which an operator can pin via the `appId` config key when the
	 * remote has not been renamed yet.
	 *
	 * @param array<string,mixed> $config OpenConnector configuration.
	 *
	 * @return string The app id to use in the URL.
	 */
	private function remoteAppId(array $config): string {
		return $this->remoteAppIdCandidates(config: $config)[0];
	}//end remoteAppId()

	/**
	 * Get transport name.
	 *
	 * @return string The transport name.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-assemble-sip-packages-for-e-depot-transfer
	 */
	#[\Override]
	public function getName(): string {
		return 'openconnector';
	}//end getName()

	/**
	 * Validate OpenConnector configuration.
	 *
	 * @param array<string,mixed> $config The configuration to validate.
	 *
	 * @return void
	 *
	 * @throws RuntimeException If required configuration is missing.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-assemble-sip-packages-for-e-depot-transfer
	 */
	private function validateConfig(array $config): void {
		if (empty($config['sourceId']) === true) {
			throw new RuntimeException('Missing required OpenConnector config: sourceId');
		}
	}//end validateConfig()
}//end class
