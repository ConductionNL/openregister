<?php

/**
 * OpenRegister passes OpenAnonymiser's list of supported entity types through
 * (filinq propose-grondslag-per-entity-type 7.2), in its own names.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\TextExtraction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/app-connections/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\TextExtraction;

use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Db\GdprEntityMapper;
use OCA\OpenRegister\Exception\AnalyzeRequestRejectedException;
use OCA\OpenRegister\Files\Db\ChunkMapper;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionStores;
use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendService;
use OCA\OpenRegister\Service\Anonymisation\AnonymiserCall;
use OCA\OpenRegister\Service\SettingsService;
use OCA\OpenRegister\Service\TextExtraction\EntityRecognitionBackends;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Exception\AnalyzeRequestRejectedException::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeCall::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionStores::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\OpenAnonymiserTransport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\AnonymiserCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\TextExtraction\EntityRecognitionBackends::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionPeople::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeEntityMapping::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeServiceClient::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\DetectedEntityStore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\DetectionMarker::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\OpenAnonymiserClient::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\PersonDetectionLookups::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\PresidioDetector::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\RelationSource::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\RelationWriter::class)]
class OpenAnonymiserEntityTypeListTest extends TestCase {

	/**
	 * The ExApp backend double.
	 *
	 * @var AnonymisationBackendService&MockObject
	 */
	private AnonymisationBackendService $backend;

	/**
	 * Build the backend double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->backend = $this->createMock(AnonymisationBackendService::class);
	}//end setUp()

	/**
	 * A handler over the given file settings and HTTP client service.
	 *
	 * @param array               $fileSettings  The stored file settings.
	 * @param IClientService|null $clientService The HTTP client service.
	 *
	 * @return EntityRecognitionHandler
	 */
	private function handler(array $fileSettings, ?IClientService $clientService=null, ?LoggerInterface $logger=null): EntityRecognitionHandler {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getFileSettingsOnly')->willReturn($fileSettings);

		return new EntityRecognitionHandler(
			stores: new EntityRecognitionStores(
				chunkMapper: $this->createMock(ChunkMapper::class),
				entityMapper: $this->createMock(GdprEntityMapper::class),
				entityRelationMapper: $this->createMock(EntityRelationMapper::class),
				db: $this->createMock(IDBConnection::class)
			),
			backends: new EntityRecognitionBackends(
				settingsService: $settings,
				anonymiser: $this->backend,
				clientService: $clientService
			),
			logger: ($logger ?? $this->createMock(LoggerInterface::class))
		);
	}//end handler()

	/**
	 * An HTTP client service whose GET answers the given status and body.
	 *
	 * @param int    $status The status.
	 * @param string $body   The body.
	 * @param array  $seen   Filled with the URL and options of the GET.
	 *
	 * @return IClientService
	 */
	private function clientAnswering(int $status, string $body, array &$seen): IClientService {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$response->method('getBody')->willReturn($body);

		$client = $this->createMock(IClient::class);
		$client->method('get')->willReturnCallback(
			function (string $url, array $options) use ($response, &$seen): IResponse {
				$seen = ['url' => $url, 'options' => $options];
				return $response;
			}
		);

		$service = $this->createMock(IClientService::class);
		$service->method('newClient')->willReturn($client);
		return $service;
	}//end clientAnswering()

	/**
	 * The ExApp's list comes back in OpenRegister's names, without duplicates.
	 *
	 * @return void
	 */
	public function testTheExAppsListIsMappedToOurNames(): void {
		$asked = null;
		$this->backend->method('requestOpenAnonymiser')->willReturnCallback(
			function (AnonymiserCall $call) use (&$asked): array {
				$asked = $call;
				return ['entity_types' => ['PERSON', 'PHONE_NUMBER', 'DATE_TIME', 'BSN', 'EMAIL', 'PERSON', '', 7]];
			}
		);

		$types = $this->handler(fileSettings: ['openAnonymiserSource' => 'internal'])->listOpenAnonymiserEntityTypes();

		$this->assertSame(['PERSON', 'PHONE', 'DATE', 'BSN', 'EMAIL'], $types);
		$this->assertSame('/api/v1/entity-types', $asked->route);
		$this->assertSame('GET', $asked->method);
		$this->assertSame([], $asked->params);
	}//end testTheExAppsListIsMappedToOurNames()

	/**
	 * An older ExApp without the route refuses it; with no external endpoint there is no list.
	 *
	 * @return void
	 */
	public function testAnExAppWithoutTheRouteGivesNoList(): void {
		$this->backend->method('requestOpenAnonymiser')->willThrowException(
			new AnalyzeRequestRejectedException(service: 'OpenAnonymiser', status: 404)
		);

		$this->assertNull($this->handler(fileSettings: ['openAnonymiserSource' => 'internal'])->listOpenAnonymiserEntityTypes());
	}//end testAnExAppWithoutTheRouteGivesNoList()

	/**
	 * The external endpoint is asked with its credentials and the ExApp is not.
	 *
	 * @return void
	 */
	public function testTheExternalEndpointIsAskedWithItsCredentials(): void {
		$this->backend->expects($this->never())->method('requestOpenAnonymiser');
		$seen    = [];
		$service = $this->clientAnswering(status: 200, body: '{"entity_types":["IBAN","CASE_NO"]}', seen: $seen);

		$types = $this->handler(
			fileSettings: [
				'openAnonymiserSource'      => 'external',
				'openAnonymiserApiEndpoint' => 'https://anonymiq.example/',
			],
			clientService: $service
		)->listOpenAnonymiserEntityTypes();

		$this->assertSame(['IBAN', 'CASE_NO'], $types);
		$this->assertSame('https://anonymiq.example/api/v1/entity-types', $seen['url']);
		$this->assertSame('application/json', $seen['options']['headers']['Accept']);
		$this->assertFalse($seen['options']['http_errors']);
	}//end testTheExternalEndpointIsAskedWithItsCredentials()

	/**
	 * A refusal, a body without a list or no HTTP client gives no list.
	 *
	 * @return void
	 */
	public function testNoUsableAnswerGivesNoList(): void {
		$settings = ['openAnonymiserSource' => 'external', 'openAnonymiserApiEndpoint' => 'https://anonymiq.example'];
		$seen     = [];

		$this->assertNull(
			$this->handler(fileSettings: $settings, clientService: $this->clientAnswering(status: 401, body: '{}', seen: $seen))
				->listOpenAnonymiserEntityTypes()
		);
		$this->assertNull(
			$this->handler(fileSettings: $settings, clientService: $this->clientAnswering(status: 200, body: '{"detail":"x"}', seen: $seen))
				->listOpenAnonymiserEntityTypes()
		);
		$this->assertNull(
			$this->handler(fileSettings: $settings, clientService: $this->clientAnswering(status: 200, body: 'not json', seen: $seen))
				->listOpenAnonymiserEntityTypes()
		);
		$this->assertNull($this->handler(fileSettings: $settings)->listOpenAnonymiserEntityTypes());
	}//end testNoUsableAnswerGivesNoList()
	/**
	 * An endpoint that cannot be reached is logged as a connection error and gives no list.
	 *
	 * @return void
	 */
	public function testAnUnreachableEndpointIsLoggedAndGivesNoList(): void {
		$client = $this->createMock(IClient::class);
		$client->method('get')->willThrowException(new \RuntimeException('connection refused'));
		$service = $this->createMock(IClientService::class);
		$service->method('newClient')->willReturn($client);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with($this->stringContains('OpenAnonymiser connection error: connection refused'), $this->anything());

		$types = $this->handler(
			fileSettings: ['openAnonymiserSource' => 'external', 'openAnonymiserApiEndpoint' => 'https://anonymiq.example'],
			clientService: $service,
			logger: $logger
		)->listOpenAnonymiserEntityTypes();

		$this->assertNull($types);
	}//end testAnUnreachableEndpointIsLoggedAndGivesNoList()
}//end class
