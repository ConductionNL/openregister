<?php

/**
 * The term lists apply on every detection path (REQ-RPD-001, REQ-RPD-002, REQ-RPD-005).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/redaction-policy-as-data/tasks.md#task-2.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\TextExtraction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use DateTimeImmutable;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Db\GdprEntityMapper;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkMapper;
use OCA\OpenRegister\Files\Service\TextExtraction\ChunkEntityScan;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionStores;
use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendService;
use OCA\OpenRegister\Service\RedactionPolicy\DetectionPolicy;
use OCA\OpenRegister\Service\RedactionPolicy\PolicyIndexCache;
use OCA\OpenRegister\Service\RedactionPolicy\TermRuleMatcher;
use OCA\OpenRegister\Service\RedactionPolicy\TermRuleSourceInterface;
use OCA\OpenRegister\Service\RedactionPolicy\TextFolder;
use OCA\OpenRegister\Service\SettingsService;
use OCA\OpenRegister\Service\TextExtraction\EntityRecognitionBackends;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

class PolicyAtDetectionTest extends TestCase {

	private const LETTER = 'Verklaring van Beschermde Getuige A over de Gemeente Voorbeeldstad. Contact: info@voorbeeld.nl.';

	/**
	 * The relations the handler inserted.
	 *
	 * @var list<EntityRelation>
	 */
	private array $inserted = [];

	/**
	 * The entities the handler created, by value.
	 *
	 * @var array<string, string>
	 */
	private array $entityTypes = [];

	/**
	 * @param array<string, mixed> $fields
	 *
	 * @return array<string, mixed>
	 */
	private static function rule(string $uuid, string $list, string $type, string $value, array $fields=[]): array {
		return ['@self' => ['uuid' => $uuid], 'list' => $list, 'matchRules' => [['type' => $type, 'value' => $value]]] + $fields;
	}

	/**
	 * @param array<int, array<string, mixed>> $rules
	 */
	private static function policy(array $rules): DetectionPolicy {
		$source = new class ($rules) implements TermRuleSourceInterface {
			/**
			 * @param array<int, array<string, mixed>> $rules
			 */
			public function __construct(private readonly array $rules) {
			}

			public function termRuleObjects(): array {
				return $this->rules;
			}
		};
		$clock = new class () implements ClockInterface {
			public function now(): \DateTimeImmutable {
				return new DateTimeImmutable('2026-11-30T10:00:00+00:00');
			}
		};

		return new DetectionPolicy(new PolicyIndexCache($source, $clock), new TermRuleMatcher(new TextFolder()));
	}

	private function handler(?DetectionPolicy $policy): EntityRecognitionHandler {
		$qb = $this->createMock(IQueryBuilder::class);
		$expr = $this->createMock(IExpressionBuilder::class);
		foreach (['select', 'from', 'where', 'andWhere', 'setMaxResults'] as $method) {
			$qb->method($method)->willReturnSelf();
		}

		$qb->method('expr')->willReturn($expr);
		$expr->method('eq')->willReturn('1=1');
		$qb->method('createNamedParameter')->willReturn('?');
		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturn(false);
		$qb->method('executeQuery')->willReturn($result);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$entityMapper = $this->createMock(GdprEntityMapper::class);
		$entityMapper->method('findEntitiesPublic')->willReturn([]);
		$entityMapper->method('insert')->willReturnCallback(
			function (GdprEntity $entity): GdprEntity {
				$this->entityTypes[(string) $entity->getValue()] = (string) $entity->getType();
				$entity->setId(count($this->entityTypes));
				return $entity;
			}
		);

		$relationMapper = $this->createMock(EntityRelationMapper::class);
		$relationMapper->method('insert')->willReturnCallback(
			function (EntityRelation $relation): EntityRelation {
				$this->inserted[] = $relation;
				return $relation;
			}
		);

		return new EntityRecognitionHandler(
			stores: new EntityRecognitionStores(
				chunkMapper: $this->createMock(ChunkMapper::class),
				entityMapper: $entityMapper,
				entityRelationMapper: $relationMapper,
				db: $db
			),
			backends: new EntityRecognitionBackends(
				settingsService: $this->createMock(SettingsService::class),
				anonymisationBackendService: $this->createMock(AnonymisationBackendService::class)
			),
			logger: $this->createMock(LoggerInterface::class),
			policy: $policy
		);
	}

	private static function chunk(string $text=self::LETTER): Chunk {
		$chunk = new Chunk();
		$chunk->setId(3);
		$chunk->setSourceType('file');
		$chunk->setSourceId(42);
		$chunk->setChunkIndex(0);
		$chunk->setTextContent($text);

		return $chunk;
	}

	/**
	 * The inserted relation whose stored span reads the given text.
	 */
	private function relationFor(string $text, string $letter=self::LETTER): ?EntityRelation {
		foreach ($this->inserted as $relation) {
			if (substr($letter, $relation->getPositionStart(), ($relation->getPositionEnd() - $relation->getPositionStart())) === $text) {
				return $relation;
			}
		}

		return null;
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function methods(): array {
		return [
			'regex' => ['regex'],
			'presidio' => ['presidio'],
			'openanonymiser' => ['openanonymiser'],
			'llm' => ['llm'],
			'hybrid' => ['hybrid'],
		];
	}

	public function testAMissedTermIsStillDetected(): void {
		$policy = self::policy([self::rule('rule-witness', 'always', 'normalized', 'beschermde getuige a', ['entityType' => 'PERSON'])]);

		$this->handler(policy: $policy)->extractFromChunk(self::chunk(), ['method' => 'regex']);

		$relation = $this->relationFor(text: 'Beschermde Getuige A');
		$this->assertNotNull($relation, 'the always term is detected where the method found nothing');
		$this->assertSame('PERSON', $this->entityTypes['Beschermde Getuige A']);
		$this->assertSame(EntityRelation::DECISION_REDACT, $relation->getRedactionDecision());
		$this->assertFalse($relation->getSkipAnonymization());
		$this->assertSame('rule-witness', $relation->getPolicyMatch());
	}

	public function testWithoutThePolicyTheMissedTermStaysMissed(): void {
		$this->handler(policy: null)->extractFromChunk(self::chunk(), ['method' => 'regex']);

		$this->assertNull($this->relationFor(text: 'Beschermde Getuige A'));
	}

	#[DataProvider('methods')]
	public function testTheRuleRunsForEveryMethod(string $method): void {
		$policy = self::policy([
			self::rule('rule-witness', 'always', 'normalized', 'beschermde getuige a', ['entityType' => 'PERSON']),
			self::rule('rule-mailbox', 'never', 'exact', 'info@voorbeeld.nl'),
		]);

		$this->handler(policy: $policy)->extractFromChunk(self::chunk(), ['method' => $method]);

		$witness = $this->relationFor(text: 'Beschermde Getuige A');
		$this->assertNotNull($witness, $method . ' adds the always term');
		$this->assertSame('rule-witness', $witness->getPolicyMatch());
		$this->assertSame(EntityRelation::DECISION_REDACT, $witness->getRedactionDecision());

		$mailbox = $this->relationFor(text: 'info@voorbeeld.nl');
		$this->assertNotNull($mailbox, $method . ' detects the e-mail address');
		$this->assertSame('rule-mailbox', $mailbox->getPolicyMatch(), $method . ' matches the detection against the never list');
		$this->assertSame(EntityRelation::DECISION_RELEASE, $mailbox->getRedactionDecision());
		$this->assertTrue($mailbox->getSkipAnonymization());
	}

	public function testAnUnmatchedDetectionIsLeftAsBefore(): void {
		$policy = self::policy([self::rule('rule-other', 'always', 'exact', 'Iemand Anders')]);

		$this->handler(policy: $policy)->extractFromChunk(self::chunk(), ['method' => 'regex']);

		$mailbox = $this->relationFor(text: 'info@voorbeeld.nl');
		$this->assertNotNull($mailbox);
		$this->assertNull($mailbox->getPolicyMatch());
		$this->assertSame(EntityRelation::DECISION_UNDECIDED, $mailbox->getRedactionDecision());
		$this->assertNull($mailbox->getBases());
	}

	public function testGroundsFillOnlyWhenEmpty(): void {
		$policy = self::policy([
			self::rule('rule-witness', 'always', 'normalized', 'beschermde getuige a', ['entityType' => 'PERSON', 'bases' => ['5.1.2e']]),
		]);
		$handler = $this->handler(policy: $policy);

		$handler->extractFromChunk(self::chunk(), ['method' => 'regex']);
		$this->assertSame(['5.1.2e'], $this->relationFor(text: 'Beschermde Getuige A')->getBases(), 'the ground arrives with the detection');

		// A reviewer's grounds are never overwritten by the rule's.
		$detected = $policy->apply(detected: [], text: self::LETTER)[0];
		$reviewed = new EntityRelation();
		$reviewed->setBases(['5.1.1d']);
		(new ReflectionMethod(EntityRecognitionHandler::class, 'presetFromPolicy'))->invoke($handler, $reviewed, $detected);
		$this->assertSame(['5.1.1d'], $reviewed->getBases());
		$this->assertSame('rule-witness', $reviewed->getPolicyMatch());
	}

	public function testARequestScopedRuleAppliesToItsRequestOnly(): void {
		$letter = 'Bezwaar van P. de Boer tegen het besluit.';
		$policy = self::policy([
			self::rule('rule-requester', 'always', 'normalized', 'p. de boer', ['entityType' => 'PERSON', 'scope' => 'request', 'requestRef' => 'woo-2026-118']),
		]);

		$this->handler(policy: $policy)->extractFromChunk(self::chunk(text: $letter), ['method' => 'regex', 'policyContext' => ['requestRef' => 'woo-2026-118']]);
		$this->assertSame('rule-requester', $this->relationFor(text: 'P. de Boer', letter: $letter)?->getPolicyMatch());

		$this->inserted = [];
		$this->handler(policy: $policy)->extractFromChunk(self::chunk(text: $letter), ['method' => 'regex', 'policyContext' => ['requestRef' => 'woo-2026-119']]);
		$this->assertNull($this->relationFor(text: 'P. de Boer', letter: $letter), 'another request is not matched by the rule');

		$this->handler(policy: $policy)->extractFromChunk(self::chunk(text: $letter), ['method' => 'regex']);
		$this->assertNull($this->relationFor(text: 'P. de Boer', letter: $letter), 'a call for no request is not matched either');
	}

	public function testAResolvedBsnMatchesARuleNamingBsn(): void {
		$policy = self::policy([self::rule('rule-bsn', 'never', 'bsn', '*', ['entityType' => 'BSN'])]);
		$detected = [[
			'type' => EntityRecognitionHandler::ENTITY_TYPE_SSN,
			'value' => '1234.56.782',
			'position_start' => 0,
			'position_end' => 11,
			'confidence' => 0.95,
		]];

		$applied = $policy->apply(detected: $detected, text: '1234.56.782');

		$this->assertSame('rule-bsn', $applied[0]['policyMatch']->rule->uuid);
	}

	public function testAnOccurrenceAMethodFoundIsNotAddedTwice(): void {
		$policy = self::policy([self::rule('rule-mailbox', 'always', 'exact', 'info@voorbeeld.nl')]);

		$this->handler(policy: $policy)->extractFromChunk(self::chunk(), ['method' => 'regex']);

		$spans = array_filter($this->inserted, fn (EntityRelation $relation): bool => $this->relationFor(text: 'info@voorbeeld.nl') === $relation);
		$this->assertCount(1, $spans);
		$this->assertSame('rule-mailbox', $this->relationFor(text: 'info@voorbeeld.nl')->getPolicyMatch());
	}

	public function testAFailedReadOfTheListsIsNotAnEmptyPolicy(): void {
		$source = $this->createMock(TermRuleSourceInterface::class);
		$source->method('termRuleObjects')->willThrowException(new RuntimeException('register unreadable'));
		$clock = $this->createMock(ClockInterface::class);
		$clock->method('now')->willReturn(new DateTimeImmutable('2026-11-30T10:00:00+00:00'));
		$handler = $this->handler(policy: new DetectionPolicy(new PolicyIndexCache($source, $clock), new TermRuleMatcher(new TextFolder())));

		$this->expectException(RuntimeException::class);
		(new ReflectionMethod(EntityRecognitionHandler::class, 'detectAndStore'))->invoke(
			$handler,
			new ChunkEntityScan(chunk: self::chunk(), text: self::LETTER, method: 'regex', contextWindow: 20),
			[]
		);
	}
}
