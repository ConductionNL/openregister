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
 * @spec openspec/specs/redaction-policy/spec.md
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
use OCA\OpenRegister\Files\Service\TextExtraction\DetectionMarker;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionRules;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionStores;
use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendService;
use OCA\OpenRegister\Service\RedactionPolicy\DetectionPatternRunner;
use OCA\OpenRegister\Service\RedactionPolicy\DetectionPatternSourceInterface;
use OCA\OpenRegister\Service\RedactionPolicy\DetectionPolicy;
use OCA\OpenRegister\Service\RedactionPolicy\PolicyIndexCache;
use OCA\OpenRegister\Service\RedactionPolicy\ProfileGrounds;
use OCA\OpenRegister\Service\RedactionPolicy\ProfileResolver;
use OCA\OpenRegister\Service\RedactionPolicy\RedactionProfileSourceInterface;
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
use Psr\Log\NullLogger;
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

	private static function rule(string $uuid, string $list, string $type, string $value, array $fields=[]): array {
		return ['@self' => ['uuid' => $uuid], 'list' => $list, 'matchRules' => [['type' => $type, 'value' => $value]]] + $fields;
	}

	private static function policy(array $rules, array $patterns=[], ?LoggerInterface $logger=null): DetectionPolicy {
		$source = new class ($rules, $patterns) implements TermRuleSourceInterface, DetectionPatternSourceInterface {
			public function __construct(private readonly array $rules, private readonly array $patterns) {
			}

			public function termRuleObjects(): array {
				return $this->rules;
			}

			public function detectionPatternObjects(): array {
				return $this->patterns;
			}
		};
		$clock = new class () implements ClockInterface {
			public function now(): \DateTimeImmutable {
				return new DateTimeImmutable('2026-11-30T10:00:00+00:00');
			}
		};

		return new DetectionPolicy(new PolicyIndexCache($source, $clock, $source), new TermRuleMatcher(new TextFolder()), new DetectionPatternRunner(), $logger);
	}

	private static function grounds(array $profiles): ProfileGrounds {
		$profileSource = new class ($profiles) implements RedactionProfileSourceInterface {
			public function __construct(private readonly array $profiles) {
			}

			public function redactionProfileObjects(): array {
				return $this->profiles;
			}
		};

		return new ProfileGrounds($profileSource, new ProfileResolver());
	}

	private static function pattern(string $slug, string $regex, string $type, array $fields=[]): array {
		return ['@self' => ['uuid' => 'uuid-' . $slug, 'slug' => $slug], 'kind' => 'regex', 'pattern' => $regex, 'entityType' => $type, 'layer' => 'local'] + $fields;
	}

	private function handler(?DetectionPolicy $policy, ?ProfileGrounds $grounds=null): EntityRecognitionHandler {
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
				anonymiser: $this->createMock(AnonymisationBackendService::class)
			),
			logger: $this->createMock(LoggerInterface::class),
			rules: new EntityRecognitionRules(policy: $policy, grounds: $grounds)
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
		(new ReflectionMethod(DetectionMarker::class, 'presetFromPolicy'))->invoke(new DetectionMarker(logger: new NullLogger()), $reviewed, $detected);
		$this->assertSame(['5.1.1d'], $reviewed->getBases());
		$this->assertSame('rule-witness', $reviewed->getPolicyMatch());
	}

	public function testTheProfilesGroundArrivesForATypeNoRuleGrounded(): void {
		$profile = ['name' => 'woo-besluiten', 'isDefault' => true, 'active' => true, 'basesByEntityType' => ['BSN' => ['5.1.1d'], 'PERSON' => ['5.1.2e']]];
		$policy  = self::policy([self::rule('rule-name', 'always', 'normalized', 'beschermde getuige a', ['entityType' => 'PERSON', 'bases' => ['5.1.2f']])]);
		$bsn     = ['type' => 'SSN', 'value' => '1234.56.782', 'position_start' => 0, 'position_end' => 11, 'confidence' => 0.95];

		$applied = self::grounds([$profile])->fill($policy->apply(detected: [$bsn], text: '1234.56.782 Beschermde Getuige A'), []);

		$this->assertSame(['5.1.1d'], $applied[0]['bases'], 'a BSN detected as SSN takes the ground the profile maps to BSN');
		$this->assertSame(['5.1.2f'], $applied[1]['policyMatch']['bases'], 'the rule keeps its own ground');
		$this->assertArrayNotHasKey('bases', $applied[1], 'the profile does not add a second ground beside the rule');
	}

	public function testAPatternsGroundBeatsTheProfilesAndAnUnmappedTypeStaysUngrounded(): void {
		$profile = ['name' => 'woo-besluiten', 'isDefault' => true, 'active' => true, 'basesByEntityType' => ['CASE_NUMBER' => ['5.1.1d']]];
		$policy  = self::policy([], [self::pattern('case-number', 'ZAAK-[0-9]+', 'CASE_NUMBER', ['bases' => ['5.1.2e']])]);

		$grounds = self::grounds([$profile]);
		$applied = $grounds->fill($policy->apply(detected: [], text: 'Zie ZAAK-12345.'), []);
		$this->assertSame(['5.1.2e'], $applied[0]['bases'], 'the pattern grounds it, the profile does not overwrite');

		$other = $grounds->fill($policy->apply(detected: [['type' => 'EMAIL', 'value' => 'a@b.nl', 'position_start' => 0, 'position_end' => 6, 'confidence' => 0.9]], text: 'a@b.nl'), []);
		$this->assertArrayNotHasKey('bases', $other[0], 'a type the profile does not map gets no ground');
	}

	public function testAnUnknownNamedProfileLeavesDetectionsUngrounded(): void {
		$profile = ['name' => 'woo-besluiten', 'isDefault' => true, 'active' => true, 'basesByEntityType' => ['EMAIL' => ['5.1.2e']]];
		$grounds = self::grounds([$profile]);
		$email   = ['type' => 'EMAIL', 'value' => 'a@b.nl', 'position_start' => 0, 'position_end' => 6, 'confidence' => 0.9];

		$named = $grounds->fill([$email], ['profile' => 'bestaat-niet']);
		$this->assertArrayNotHasKey('bases', $named[0]);

		$chosen = $grounds->fill([$email], ['profile' => 'woo-besluiten']);
		$this->assertSame(['5.1.2e'], $chosen[0]['bases'], 'the named profile grounds it');
	}

	public function testTheCallsPolicyContextChoosesTheProfileWhoseGroundReachesTheRelation(): void {
		$profiles = [
			['name' => 'woo-besluiten', 'isDefault' => true, 'active' => true, 'basesByEntityType' => ['EMAIL' => ['5.1.2e']]],
			['name' => 'intern', 'active' => true, 'basesByEntityType' => ['EMAIL' => ['5.1.1d']]],
		];
		$policy   = self::policy([]);
		$grounds  = self::grounds($profiles);

		$this->handler(policy: $policy, grounds: $grounds)->extractFromChunk(self::chunk(), ['method' => 'regex', 'policyContext' => ['profile' => 'intern']]);
		$this->assertSame(['5.1.1d'], $this->relationFor(text: 'info@voorbeeld.nl')?->getBases(), 'the profile the call names grounds the relation');

		$this->inserted = [];
		$this->handler(policy: $policy, grounds: $grounds)->extractFromChunk(self::chunk(), ['method' => 'regex']);
		$this->assertSame(['5.1.2e'], $this->relationFor(text: 'info@voorbeeld.nl')?->getBases(), 'without a named profile the default grounds it');
	}

	public function testARequestScopedRuleAppliesToItsRequestOnly(): void {
		$letter = 'Bezwaar van P. de Boer tegen het besluit.';
		$policy = self::policy([
			self::rule(
				'rule-requester',
				'always',
				'normalized',
				'p. de boer',
				['entityType' => 'PERSON', 'scope' => 'request', 'requestRef' => 'woo-2026-118']
			),
		]);

		$forRequest = ['method' => 'regex', 'policyContext' => ['requestRef' => 'woo-2026-118']];
		$this->handler(policy: $policy)->extractFromChunk(self::chunk(text: $letter), $forRequest);
		$this->assertSame('rule-requester', $this->relationFor(text: 'P. de Boer', letter: $letter)?->getPolicyMatch());

		$this->inserted = [];
		$forOther = ['method' => 'regex', 'policyContext' => ['requestRef' => 'woo-2026-119']];
		$this->handler(policy: $policy)->extractFromChunk(self::chunk(text: $letter), $forOther);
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

		$this->assertSame('rule-bsn', $applied[0]['policyMatch']['rule']);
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

	#[DataProvider('methods')]
	public function testALocalPatternRunsBesideTheLlm(string $method): void {
		$letter = 'Zaak ZK-2026-00412 van de Gemeente Voorbeeldstad.';
		$policy = self::policy([], [self::pattern('zaaknummer', '\\bZK-\\d{4}-\\d{5}\\b', 'CASE_NUMBER', ['confidence' => 0.9])]);

		$this->handler(policy: $policy)->extractFromChunk(self::chunk(text: $letter), ['method' => $method]);

		$relation = $this->relationFor(text: 'ZK-2026-00412', letter: $letter);
		$this->assertNotNull($relation, $method . ' runs the organisation\'s pattern beside the model');
		$this->assertSame('CASE_NUMBER', $this->entityTypes['ZK-2026-00412']);
		$this->assertSame('pattern:zaaknummer', $relation->getDetectionMethod());
		$this->assertSame(0.9, $relation->getConfidence());
	}

	public function testWithoutTheRunnerNoPatternRuns(): void {
		$letter = 'Zaak ZK-2026-00412 van de Gemeente Voorbeeldstad.';
		$source = new class () implements TermRuleSourceInterface, DetectionPatternSourceInterface {
			public function termRuleObjects(): array {
				return [];
			}

			public function detectionPatternObjects(): array {
				return [['@self' => ['slug' => 'zaaknummer'], 'pattern' => '\\bZK-\\d{4}-\\d{5}\\b', 'entityType' => 'CASE_NUMBER']];
			}
		};
		$clock = $this->createMock(ClockInterface::class);
		$clock->method('now')->willReturn(new DateTimeImmutable('2026-11-30T10:00:00+00:00'));
		$policy = new DetectionPolicy(new PolicyIndexCache($source, $clock, $source), new TermRuleMatcher(new TextFolder()));

		$this->handler(policy: $policy)->extractFromChunk(self::chunk(text: $letter), ['method' => 'regex']);

		$this->assertNull($this->relationFor(text: 'ZK-2026-00412', letter: $letter));
	}

	public function testAPatternGroundFillsWhenNoRuleDid(): void {
		$letter = 'Zaak ZK-2026-00412 van Beschermde Getuige A.';
		$policy = self::policy(
			[self::rule('rule-witness', 'always', 'normalized', 'beschermde getuige a', ['entityType' => 'PERSON', 'bases' => ['5.1.2e']])],
			[
				self::pattern('zaaknummer', '\\bZK-\\d{4}-\\d{5}\\b', 'CASE_NUMBER', ['bases' => ['5.1.2i']]),
				self::pattern('getuige', 'Beschermde Getuige [A-Z]', 'PERSON', ['bases' => ['5.1.1d']]),
			]
		);

		$this->handler(policy: $policy)->extractFromChunk(self::chunk(text: $letter), ['method' => 'regex']);

		$this->assertSame(['5.1.2i'], $this->relationFor(text: 'ZK-2026-00412', letter: $letter)?->getBases(), 'the pattern\'s ground fills an empty relation');
		$witness = $this->relationFor(text: 'Beschermde Getuige A', letter: $letter);
		$this->assertSame(['5.1.2e'], $witness?->getBases(), 'a matched rule\'s ground comes before the pattern\'s');
		$this->assertSame('rule-witness', $witness?->getPolicyMatch(), 'a pattern detection is matched against the lists too');
	}

	public function testAPatternTheMethodFoundAsThatTypeIsNotAddedTwice(): void {
		$policy = self::policy([], [self::pattern('mailbox', 'info@voorbeeld\\.nl', 'EMAIL')]);

		$this->handler(policy: $policy)->extractFromChunk(self::chunk(), ['method' => 'regex']);

		$spans = array_filter($this->inserted, fn (EntityRelation $relation): bool => $this->relationFor(text: 'info@voorbeeld.nl') === $relation);
		$this->assertCount(1, $spans);
		$this->assertSame('regex', $this->relationFor(text: 'info@voorbeeld.nl')->getDetectionMethod());
	}

	public function testAPatternThatCannotRunIsReportedAsFailed(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('could not run'),
			$this->callback(static fn (array $context): bool => array_keys($context['failed']) === ['runaway'])
		);
		$policy = self::policy([], [self::pattern('runaway', '(a+)+$', 'CASE_NUMBER')], $logger);

		$applied = $policy->apply(detected: [], text: str_repeat('a', 5000) . 'b');

		$this->assertSame([], $applied);
	}
}
