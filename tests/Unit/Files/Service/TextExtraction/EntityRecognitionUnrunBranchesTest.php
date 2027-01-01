<?php

/**
 * EntityRecognitionHandler branches no other unit test executes: a call that
 * cannot be recorded is refused for both backends, a body that is not a string,
 * a policy context that is not a map, an archive member on the chunk, the
 * organisation read through the app's resolver and the empty-string scrub.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Db\GdprEntityMapper;
use OCA\OpenRegister\Exception\TextDisclosureNotRecordedException;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkMapper;
use OCA\OpenRegister\Files\Service\TextExtraction\ChunkDetection;
use OCA\OpenRegister\Files\Service\TextExtraction\ChunkEntityScan;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityDetectionQuery;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionRules;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionStores;
use OCA\OpenRegister\Kernel\Contracts\DetectionPolicyInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityOrganisationResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\AnonymisationInterface;
use OCA\OpenRegister\Service\Anonymisation\TextDisclosureRecorder;
use OCA\OpenRegister\Kernel\Contracts\Core\SettingsServiceInterface;
use OCA\OpenRegister\Service\TextExtraction\EntityRecognitionBackends;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

class EntityRecognitionUnrunBranchesTest extends TestCase {

	private SettingsServiceInterface&MockObject $settings;

	private LoggerInterface&MockObject $logger;

	private IClient&MockObject $client;

	protected function setUp(): void {
		parent::setUp();
		$this->settings = $this->createMock(SettingsServiceInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->client = $this->createMock(IClient::class);
	}//end setUp()

	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * A handler on mocked stores whose HTTP client is $this->client.
	 */
	private function handler(
		?TextDisclosureRecorder $recorder=null,
		?ContainerInterface $container=null,
		?DetectionPolicyInterface $policy=null,
	): EntityRecognitionHandler {
		$clientService = $this->createMock(IClientService::class);
		$clientService->method('newClient')->willReturn($this->client);

		return new EntityRecognitionHandler(
			stores: new EntityRecognitionStores(
				chunkMapper: $this->createMock(ChunkMapper::class),
				entityMapper: $this->createMock(GdprEntityMapper::class),
				entityRelationMapper: $this->createMock(EntityRelationMapper::class),
				db: $this->createMock(IDBConnection::class)
			),
			backends: new EntityRecognitionBackends(
				settingsService: $this->settings,
				anonymiser: $this->createMock(AnonymisationInterface::class),
				container: $container,
				clientService: $clientService,
				disclosureRecorder: $recorder
			),
			logger: $this->logger,
			rules: new EntityRecognitionRules(policy: $policy)
		);
	}//end handler()

	/**
	 * Run the handler's dispatcher for one method.
	 */
	private function detect(EntityRecognitionHandler $handler, string $method, string $text): array {
		$dispatch = new ReflectionMethod(EntityRecognitionHandler::class, 'detectEntities');

		return array_values(
			$dispatch->invoke($handler, new EntityDetectionQuery(text: $text, entityTypes: ['EMAIL'], confidenceThreshold: 0.5), $method)
		);
	}//end detect()

	/**
	 * Call one private method of the handler.
	 */
	private function scrub(string $value): string {
		$property = new \ReflectionProperty(EntityRecognitionHandler::class, 'entityStore');
		$property->setAccessible(true);

		return $property->getValue($this->handler())->scrubUtf8(value: $value);
	}//end scrub()

	private function call(EntityRecognitionHandler $handler, string $name, array $args): mixed {
		return (new ReflectionMethod(EntityRecognitionHandler::class, $name))->invokeArgs($handler, $args);
	}//end call()

	public function testPresidioWithoutARecorderSendsNothingAndDoesNotFallBackToRegex(): void {
		$this->settings->method('getFileSettingsOnly')->willReturn(['presidioApiEndpoint' => 'http://presidio.test/']);
		$this->client->expects($this->never())->method('post');
		$this->logger->expects($this->never())->method('error');

		$this->expectException(TextDisclosureNotRecordedException::class);
		$this->detect($this->handler(), EntityRecognitionHandler::METHOD_PRESIDIO, 'mail a@example.com');
	}//end testPresidioWithoutARecorderSendsNothingAndDoesNotFallBackToRegex()

	public function testOpenAnonymiserWithoutARecorderSendsNothingAndDoesNotFallBackToRegex(): void {
		$this->settings->method('getFileSettingsOnly')->willReturn(
			['openAnonymiserSource' => 'external', 'openAnonymiserApiEndpoint' => 'http://oa.test/']
		);
		$this->client->expects($this->never())->method('post');
		$this->logger->expects($this->never())->method('error');

		$this->expectException(TextDisclosureNotRecordedException::class);
		$this->detect($this->handler(), EntityRecognitionHandler::METHOD_OPENANONYMISER, 'mail a@example.com');
	}//end testOpenAnonymiserWithoutARecorderSendsNothingAndDoesNotFallBackToRegex()

	public function testABodyThatIsNotAStringIsLoggedAndRegexIsUsed(): void {
		$this->settings->method('getFileSettingsOnly')->willReturn(['presidioApiEndpoint' => 'http://presidio.test/']);
		$stream = fopen('php://memory', 'r+');
		fwrite($stream, '[]');
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(200);
		$response->method('getBody')->willReturn($stream);
		$this->client->expects($this->once())->method('post')->willReturn($response);
		$errors = [];
		$this->logger->method('error')->willReturnCallback(
			static function (string $message) use (&$errors): void {
				$errors[] = $message;
			}
		);

		$entities = $this->detect(
			$this->handler(recorder: $this->createMock(TextDisclosureRecorder::class)),
			EntityRecognitionHandler::METHOD_PRESIDIO,
			'mail a@example.com'
		);

		$this->assertContains('[EntityRecognitionHandler] Presidio returned non-string response', $errors);
		$this->assertSame(['EMAIL'], array_column($entities, 'type'));
		$this->assertSame('a@example.com', $entities[0]['value']);
	}//end testABodyThatIsNotAStringIsLoggedAndRegexIsUsed()

	public function testAPolicyContextThatIsNotAMapScopesNoRequest(): void {
		$policy = $this->createMock(DetectionPolicyInterface::class);
		$policy->expects($this->once())
			->method('apply')
			->with(['found'], 'text', null)
			->willReturn(['kept']);

		$result = $this->call(
			$this->handler(policy: $policy),
			'applyPolicy',
			[new ChunkDetection(detected: ['found'], scan: new ChunkEntityScan(chunk: new Chunk(), text: 'text', method: 'regex', contextWindow: 5)), ['policyContext' => 'request-7']]
		);

		$this->assertSame(['kept'], $result);
	}//end testAPolicyContextThatIsNotAMapScopesNoRequest()

	public function testADetectionThatCannotBeStoredIsLoggedWithItsChunkAndAShortValue(): void {
		$logged = [];
		$this->logger->expects($this->once())
			->method('error')
			->willReturnCallback(
				static function (string $message, array $context) use (&$logged): void {
					$logged = $context;
				}
			);
		$chunk = new Chunk();
		$chunk->setId(42);
		$found = new ChunkDetection(
			detected: ['type' => 'PERSON', 'value' => str_repeat('a', 60)],
			scan: new ChunkEntityScan(chunk: $chunk, text: 'text', method: 'regex', contextWindow: 5)
		);

		$this->call($this->handler(), 'logStoreFailure', [$found, new \RuntimeException('disk full')]);

		$this->assertSame(42, $logged['chunk_id']);
		$this->assertSame('PERSON', $logged['type']);
		$this->assertSame(str_repeat('a', 50), $logged['value']);
		$this->assertSame('disk full', $logged['error']);
	}//end testADetectionThatCannotBeStoredIsLoggedWithItsChunkAndAShortValue()

	public function testAChunkFromAnArchiveMemberNamesItsMemberCutToTheColumnLength(): void {
		$source   = new \OCA\OpenRegister\Files\Service\TextExtraction\RelationSource(container: null);
		$chunk    = new Chunk();
		$relation = new \OCA\OpenRegister\Db\EntityRelation();

		$chunk->setPositionReference(['member' => 'docs/a.txt']);
		$source->mark(relation: $relation, chunk: $chunk);
		$this->assertSame('docs/a.txt', $relation->getArchiveMember());

		$chunk->setPositionReference(['member' => str_repeat('é', 1030)]);
		$source->mark(relation: $relation, chunk: $chunk);
		$this->assertSame(str_repeat('é', 1024), $relation->getArchiveMember());
	}//end testAChunkFromAnArchiveMemberNamesItsMemberCutToTheColumnLength()

	public function testAChunkWithoutAnOrganisationTakesTheResolversAnswer(): void {
		$resolver = $this->createMock(EntityOrganisationResolverInterface::class);
		$resolver->expects($this->once())->method('forSource')->with(null)->willReturn('org-default');
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(EntityOrganisationResolverInterface::class)->willReturn($resolver);

		$this->assertSame('org-default', $this->call($this->handler(container: $container), 'entityOrganisation', [new Chunk()]));
	}//end testAChunkWithoutAnOrganisationTakesTheResolversAnswer()

	public function testTheEmptyStringIsScrubbedToItself(): void {
		$this->assertSame('', $this->scrub(value: ''));
		$this->assertSame('a?b', $this->scrub(value: "a\xC3b"));
	}//end testTheEmptyStringIsScrubbedToItself()

	public function testWithoutMbScrubIconvDropsTheIllFormedBytes(): void {
		FunctionShadow::override(
			'function_exists',
			static fn (array $args, callable $real): bool => $args[0] === 'mb_scrub' ? false : $real(...$args)
		);

		$this->assertSame('ab', $this->scrub(value: "a\xC3b"));
	}//end testWithoutMbScrubIconvDropsTheIllFormedBytes()

	public function testWithoutMbScrubAFailedIconvKeepsTheValue(): void {
		FunctionShadow::override(
			'function_exists',
			static fn (array $args, callable $real): bool => $args[0] === 'mb_scrub' ? false : $real(...$args)
		);
		FunctionShadow::override('iconv', static fn (array $args, callable $real): bool => false);

		$this->assertSame("a\xC3b", $this->scrub(value: "a\xC3b"));
	}//end testWithoutMbScrubAFailedIconvKeepsTheValue()
}//end class
