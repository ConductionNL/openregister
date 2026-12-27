<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Exception\AnalyzeRequestRejectedException;
use OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeCall;
use OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeEntityMapping;
use OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeServiceClient;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityDetectionQuery;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use OCA\OpenRegister\Files\Service\TextExtraction\OpenAnonymiserClient;
use OCA\OpenRegister\Kernel\Contracts\Core\FileSettingsReaderInterface;
use OCA\OpenRegister\Service\Anonymisation\AnonymiserCall;
use OCA\OpenRegister\Service\Anonymisation\AnonymiserRequestInterface;
use OCA\OpenRegister\Service\TextExtraction\EntityRecognitionBackends;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins how OpenRegister talks to OpenAnonymiser: the internal ExApp first
 * unless the source is set to external, the configured endpoint (trailing
 * slash dropped, Basic auth when a username is set) as the fallback, null
 * when neither answers so the caller falls back to regex, an entity filter
 * the backend cannot express answered empty without a call, and the
 * backend's entity types mapped to OpenRegister's own names.
 */
final class OpenAnonymiserClientTest extends TestCase {

	/** @var FileSettingsReaderInterface&MockObject */
	private FileSettingsReaderInterface $settings;

	/** @var AnonymiserRequestInterface&MockObject */
	private AnonymiserRequestInterface $exApp;

	/** @var AnalyzeServiceClient&MockObject */
	private AnalyzeServiceClient $http;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	private OpenAnonymiserClient $client;

	protected function setUp(): void {
		$this->settings = $this->createMock(FileSettingsReaderInterface::class);
		$this->exApp    = $this->createMock(AnonymiserRequestInterface::class);
		$this->http     = $this->createMock(AnalyzeServiceClient::class);
		$this->logger   = $this->createMock(LoggerInterface::class);

		$this->client = new OpenAnonymiserClient(
			backends: new EntityRecognitionBackends(settingsService: $this->settings, anonymiser: $this->exApp),
			logger: $this->logger,
			client: $this->http,
			mapping: new AnalyzeEntityMapping(),
		);
	}

	private static function query(?array $types=null, float $threshold=0.5): EntityDetectionQuery {
		return new EntityDetectionQuery(text: 'Jan woont in Utrecht', entityTypes: $types, confidenceThreshold: $threshold);
	}

	public function testTheExAppAnswersFirstAndItsEntitiesAreMappedAndThresholded(): void {
		$this->settings->method('getFileSettingsOnly')->willReturn(['openAnonymiserApiEndpoint' => 'https://oa.example']);
		$this->exApp->expects($this->once())->method('requestOpenAnonymiser')
			->with($this->callback(static fn (AnonymiserCall $c): bool => $c->route === '/api/v1/analyze' && $c->method === 'POST' && $c->params === ['text' => 'Jan woont in Utrecht', 'language' => 'nl']))
			->willReturn(['pii_entities' => [
				['entity_type' => 'PERSON', 'text' => 'Jan', 'start' => 0, 'end' => 3, 'score' => 0.9],
				['entity_type' => 'LOCATION', 'start' => 13, 'end' => 20, 'score' => 0.2],
			]]);
		$this->http->expects($this->never())->method('post');

		$entities = $this->client->analyze(query: self::query());

		$this->assertCount(1, $entities);
		$this->assertSame(EntityRecognitionHandler::ENTITY_TYPE_PERSON, $entities[0]['type']);
		$this->assertSame('Jan', $entities[0]['value']);
		$this->assertSame(EntityRecognitionHandler::METHOD_OPENANONYMISER, $entities[0]['method']);
	}

	public function testAResponseWithoutPiiEntitiesIsTakenAsTheListItself(): void {
		$this->settings->method('getFileSettingsOnly')->willReturn([]);
		$this->exApp->method('requestOpenAnonymiser')->willReturn([['entity_type' => 'LOCATION', 'start' => 13, 'end' => 20]]);

		$entities = $this->client->analyze(query: self::query());

		$this->assertSame('Utrecht', $entities[0]['value']);
		$this->assertSame(0.85, $entities[0]['confidence']);
	}

	public function testWhenTheExAppIsSilentTheEndpointIsCalledWithBasicAuth(): void {
		$this->settings->method('getFileSettingsOnly')->willReturn([
			'openAnonymiserApiEndpoint' => ' https://oa.example/ ',
			'openAnonymiserUsername' => 'svc',
		]);
		$this->settings->method('getOpenAnonymiserPassword')->willReturn('s3cret');
		$this->exApp->method('requestOpenAnonymiser')->willReturn(null);

		$seen = null;
		$this->http->expects($this->once())->method('post')->willReturnCallback(static function (AnalyzeCall $call) use (&$seen): array {
			$seen = $call;
			return ['pii_entities' => []];
		});

		$this->assertSame([], $this->client->analyze(query: self::query()));
		$this->assertSame('https://oa.example/api/v1/analyze', $seen->url);
		$this->assertSame('OpenAnonymiser', $seen->serviceName);
		$this->assertSame(['Authorization: Basic ' . base64_encode('svc:s3cret')], $seen->extraHeaders);
	}

	public function testAnExternalSourceSkipsTheExApp(): void {
		$this->settings->method('getFileSettingsOnly')->willReturn(['openAnonymiserSource' => 'external', 'openAnonymiserApiEndpoint' => 'https://oa.example']);
		$this->exApp->expects($this->never())->method('requestOpenAnonymiser');
		$this->http->expects($this->once())->method('post')
			->with($this->callback(static fn (AnalyzeCall $c): bool => $c->extraHeaders === []))
			->willReturn(['pii_entities' => []]);

		$this->assertSame([], $this->client->analyze(query: self::query()));
	}

	public function testAnExternalSourceWithoutEndpointWarnsAndReturnsNull(): void {
		$this->settings->method('getFileSettingsOnly')->willReturn(['openAnonymiserSource' => 'external']);
		$this->http->expects($this->never())->method('post');
		$messages = [];
		$this->logger->method('warning')->willReturnCallback(static function (string $message) use (&$messages): void {
			$messages[] = $message;
		});

		$this->assertNull($this->client->analyze(query: self::query()));
		$this->assertCount(2, $messages);
		$this->assertStringContainsString('external endpoint not configured', $messages[0]);
		$this->assertStringContainsString('unreachable', $messages[1]);
	}

	public function testAnInternalSourceThatIsSilentWithoutEndpointReturnsNullWithOneWarning(): void {
		$this->settings->method('getFileSettingsOnly')->willReturn([]);
		$this->exApp->method('requestOpenAnonymiser')->willReturn(null);
		$this->http->expects($this->never())->method('post');
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('unreachable'));

		$this->assertNull($this->client->analyze(query: self::query()));
	}

	public function testAFilterTheBackendCannotExpressAnswersEmptyWithoutACall(): void {
		$this->settings->method('getFileSettingsOnly')->willReturn(['openAnonymiserApiEndpoint' => 'https://oa.example']);
		$this->exApp->expects($this->never())->method('requestOpenAnonymiser');
		$this->http->expects($this->never())->method('post');

		$this->assertSame([], $this->client->analyze(query: self::query(types: [EntityRecognitionHandler::ENTITY_TYPE_SSN])));
	}

	public function testAFilterTheBackendKnowsIsSentAsItsEntityNames(): void {
		$this->settings->method('getFileSettingsOnly')->willReturn([]);
		$this->exApp->expects($this->once())->method('requestOpenAnonymiser')
			->with($this->callback(static fn (AnonymiserCall $c): bool => ($c->params['entities'] ?? null) === ['PHONE_NUMBER']))
			->willReturn([]);

		$this->assertSame([], $this->client->analyze(query: self::query(types: [EntityRecognitionHandler::ENTITY_TYPE_PHONE, EntityRecognitionHandler::ENTITY_TYPE_SSN])));
	}

	public function testEntityTypesAreMappedToOurNamesOnceEach(): void {
		$this->settings->method('getFileSettingsOnly')->willReturn([]);
		$this->exApp->expects($this->once())->method('requestOpenAnonymiser')
			->with($this->callback(static fn (AnonymiserCall $c): bool => $c->route === '/api/v1/entity-types' && $c->method === 'GET'))
			->willReturn(['entity_types' => ['PERSON', 'EMAIL_ADDRESS', 'PERSON', '', 7, 'CUSTOM_THING']]);

		$this->assertSame(
			[EntityRecognitionHandler::ENTITY_TYPE_PERSON, EntityRecognitionHandler::ENTITY_TYPE_EMAIL, 'CUSTOM_THING'],
			$this->client->listEntityTypes()
		);
	}

	public function testARejectedExAppFallsBackToTheEndpointForEntityTypes(): void {
		$this->settings->method('getFileSettingsOnly')->willReturn(['openAnonymiserApiEndpoint' => 'https://oa.example/']);
		$this->exApp->method('requestOpenAnonymiser')->willThrowException(new AnalyzeRequestRejectedException(service: 'OpenAnonymiser', status: 403));
		$this->http->expects($this->once())->method('getJson')
			->with('https://oa.example/api/v1/entity-types', [])
			->willReturn(['entity_types' => ['LOCATION']]);

		$this->assertSame([EntityRecognitionHandler::ENTITY_TYPE_LOCATION], $this->client->listEntityTypes());
	}

	public function testEntityTypesAreNullWhenNobodyAnswersAList(): void {
		$this->settings->method('getFileSettingsOnly')->willReturn(['openAnonymiserSource' => 'external']);
		$this->exApp->expects($this->never())->method('requestOpenAnonymiser');
		$this->http->expects($this->never())->method('getJson');

		$this->assertNull($this->client->listEntityTypes());
	}
}
