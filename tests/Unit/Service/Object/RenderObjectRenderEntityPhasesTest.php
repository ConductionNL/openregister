<?php

/**
 * The render phases of RenderObject::renderEntity() that other tests leave unpinned.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\TranslationScope;
use OCA\OpenRegister\Files\Db\FileMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\TranslationMapper;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\Hinge\LensResolver;
use OCA\OpenRegister\Service\LanguageService;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\LinkedEntityEnricher;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\Registry\RegistrySubscriptionService;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationCompletenessInterface;
use OCA\OpenRegister\Service\TranslationStatusService;
use OCA\OpenRegister\Service\UrnService;
use OCP\IRequest;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectUnreadMarkerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWatchMarkersInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Characterises the linked-entity, calculation, lens, URN, translation and
 * registry phases of renderEntity(), and how often it looks a schema up.
 */
class RenderObjectRenderEntityPhasesTest extends TestCase {

	/** @var RegisterMapper&MockObject */
	private RegisterMapper&MockObject $registers;

	private const UUID = '5b0c1f0e-0000-4000-8000-000000000001';

	private SchemaMapper&MockObject $schemaMapper;

	private LoggerInterface&MockObject $logger;

	private LinkedEntityEnricher&MockObject $enricher;

	private CalculationEvaluator&MockObject $evaluator;

	private UrnService&MockObject $urnService;

	private TranslationStatusService&MockObject $translationStatus;

	private TranslationHandler&MockObject $translationHandler;

	/**
	 * Build the collaborators shared by every test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->schemaMapper      = $this->createMock(SchemaMapper::class);
		$this->registers         = $this->createMock(RegisterMapper::class);
		$this->logger            = $this->createMock(LoggerInterface::class);
		$this->enricher          = $this->createMock(LinkedEntityEnricher::class);
		$this->evaluator         = $this->createMock(CalculationEvaluator::class);
		$this->urnService        = $this->createMock(UrnService::class);
		$this->translationStatus = $this->createMock(TranslationStatusService::class);

		$this->translationHandler = $this->createMock(TranslationHandler::class);
		$this->translationHandler->method('resolveTranslationsForRender')->willReturnArgument(0);
	}//end setUp()

	/**
	 * Build a RenderObject over the shared collaborators.
	 *
	 * @param IRequest|null           $request   The current request.
	 * @param ContainerInterface|null $container The DI container.
	 * @param LensResolver|null       $lens      The lens resolver.
	 * @param TranslationCompletenessInterface|null $completeness The completeness service (default: the status service mock).
	 * @param TranslationMapper|null                $translationMapper The translation sidecar (default: a mock).
	 * @param LanguageService|null                  $languageService   The request languages (default: a mock).
	 *
	 * @return RenderObject
	 */
	private function render(
		?IRequest $request = null,
		?ContainerInterface $container = null,
		?LensResolver $lens = null,
		?TranslationCompletenessInterface $completeness = null,
		?TranslationMapper $translationMapper = null,
		?LanguageService $languageService = null
	): RenderObject {
		return new RenderObject(
			stores: new \OCA\OpenRegister\Service\Object\RenderStores(
				mappers: new \OCA\OpenRegister\Service\Object\RenderMappers(
					catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->registers, schemas: $this->schemaMapper, tables: $this->createMock(MagicMapper::class)),
					objectCacheService: $this->createMock(CacheHandler::class)
				),
				files: new \OCA\OpenRegister\Service\Object\RenderFileSources(
					fileMapper: $this->createMock(FileMapper::class),
					fileService: $this->createMock(FileService::class),
					systemTagManager: $this->createMock(ISystemTagManager::class),
					systemTagMapper: $this->createMock(ISystemTagObjectMapper::class)
				)
			),
			enrichers: new \OCA\OpenRegister\Service\Object\RenderEnrichers(
				translations: new \OCA\OpenRegister\Service\Object\RenderTranslations(
					translationHandler: $this->translationHandler,
					translationStatus: ($completeness ?? $this->translationStatus),
					translationMapper: ($translationMapper ?? $this->createMock(TranslationMapper::class)),
					languageService: ($languageService ?? $this->createMock(LanguageService::class))
				),
				derivations: new \OCA\OpenRegister\Service\Object\RenderDerivations(
					computedFieldHandler: $this->createMock(ComputedFieldHandler::class),
					calculationEvaluator: $this->evaluator,
					linkedEntityEnricher: $this->enricher,
					urnService: $this->urnService
				)
			),
			runtime: new \OCA\OpenRegister\Service\Object\RenderRuntime(
				logger: $this->logger,
				extensions: new \OCA\OpenRegister\Service\Object\RenderReadExtensions(objectSourceRegistry: null, fieldEncryption: null, lensResolver: $lens, archivalReading: new \OCA\OpenRegister\Service\Archival\RecordArchivalReading(logger: $this->logger)),
				request: $request,
				container: $container
			),
			propertyRbacHandler: $this->createMock(PropertyRbacHandler::class)
		);
	}//end render()

	/**
	 * A schema the mapper returns for every lookup.
	 *
	 * @param array $configuration The schema configuration.
	 *
	 * @return Schema
	 */
	private function givenSchema(array $configuration = []): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('case');
		$schema->setProperties(['title' => ['type' => 'string']]);
		$schema->setConfiguration($configuration);
		$this->schemaMapper->method('find')->willReturn($schema);

		return $schema;
	}//end givenSchema()

	/**
	 * An entity of schema 7 in register 3.
	 *
	 * @param array $data The object body.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $data = ['title' => 'Z-1']): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid(self::UUID);
		$entity->setSchema('7');
		$entity->setRegister('3');
		$entity->setObject($data);

		return $entity;
	}//end entity()

	/**
	 * Record every debug message the logger receives.
	 *
	 * @return \ArrayObject<int, string>
	 */
	private function collectDebugMessages(): \ArrayObject {
		$messages = new \ArrayObject();
		$this->logger->method('debug')->willReturnCallback(
			static function (string $message) use ($messages): void {
				$messages[] = $message;
			}
		);

		return $messages;
	}//end collectDebugMessages()

	/**
	 * A linked-entity extend asks the enricher and writes its answer to the column.
	 *
	 * @return void
	 */
	public function testLinkedEntityExtendWritesTheEnrichedColumn(): void {
		$this->givenSchema();
		$this->enricher->expects($this->once())
			->method('enrich')
			->with($this->isType('array'), ['_mail' => 0])
			->willReturn(['_mail' => [['messageId' => 'm-1']]]);

		$rendered = $this->render()->renderEntity(entity: $this->entity(), _extend: ['_mail']);

		$this->assertSame([['messageId' => 'm-1']], $rendered->getMail());
	}//end testLinkedEntityExtendWritesTheEnrichedColumn()

	/**
	 * Without a linked-entity extend the enricher is never asked.
	 *
	 * @return void
	 */
	public function testNoLinkedEntityExtendSkipsTheEnricher(): void {
		$this->givenSchema();
		$this->enricher->expects($this->never())->method('enrich');

		$this->render()->renderEntity(entity: $this->entity(), _extend: ['title']);
	}//end testNoLinkedEntityExtendSkipsTheEnricher()

	/**
	 * A virtual calculation is evaluated only when `calculations` is extended.
	 *
	 * @return void
	 */
	public function testVirtualCalculationsRunOnlyWhenExtended(): void {
		$this->givenSchema(
			[
				'x-openregister-calculations' => [
					'total'  => ['expression' => 'a + b'],
					'stored' => ['expression' => 'c', 'materialise' => true],
				],
			]
		);
		$this->evaluator->method('evaluate')->willReturn(42);

		$plain    = $this->render()->renderEntity(entity: $this->entity())->getObject();
		$asString = $this->render()->renderEntity(entity: $this->entity(), _extend: 'calculations')->getObject();
		$asArray  = $this->render()->renderEntity(entity: $this->entity(), _extend: ['calculations'])->getObject();

		$this->assertArrayNotHasKey('total', $plain);
		$this->assertSame(42, $asString['total']);
		$this->assertSame(42, $asArray['total']);
		$this->assertArrayNotHasKey('stored', $asArray, 'A materialised calculation is not evaluated on read');
	}//end testVirtualCalculationsRunOnlyWhenExtended()

	/**
	 * An expression sees the object's `@self` values, and a date comes back as ISO 8601.
	 *
	 * @return void
	 */
	public function testACalculationSeesSelfAndAnswersDatesInIso(): void {
		$this->givenSchema(['x-openregister-calculations' => ['due' => ['expression' => 'x']]]);
		$seen = [];
		$this->evaluator->method('evaluate')->willReturnCallback(
			static function (array $payload, ?string $expression) use (&$seen): \DateTimeImmutable {
				$seen = [$payload, $expression];

				return new \DateTimeImmutable('2026-03-01T10:00:00+00:00');
			}
		);
		$entity = $this->entity();
		$entity->setOwner('alice');
		$entity->setCreated(new \DateTime('2026-01-02T03:04:05+00:00'));

		$data = $this->render()->renderEntity(entity: $entity, _extend: ['calculations'])->getObject();

		$this->assertSame('2026-03-01T10:00:00+00:00', $data['due']);
		$this->assertSame('x', $seen[1]);
		$this->assertSame('Z-1', $seen[0]['title']);
		$this->assertSame(
			[
				'id' => self::UUID,
				'uuid' => self::UUID,
				'register' => '3',
				'schema' => '7',
				'owner' => 'alice',
				'created' => '2026-01-02T03:04:05+00:00',
				'updated' => null,
			],
			$seen[0]['@self']
		);
	}//end testACalculationSeesSelfAndAnswersDatesInIso()

	/**
	 * A failed calculation is left out and the others still run; a malformed entry is skipped.
	 *
	 * @return void
	 */
	public function testAFailedCalculationOnlyLeavesItselfOut(): void {
		$this->givenSchema(
			['x-openregister-calculations' => ['bad' => ['expression' => 'boom'], 'broken' => 'nope', 'good' => ['expression' => 'ok']]]
		);
		$this->evaluator->method('evaluate')->willReturnCallback(
			static function (array $payload, ?string $expression): int {
				if ($expression === 'boom') {
					throw new \RuntimeException('no');
				}

				return 1;
			}
		);
		$messages = $this->collectDebugMessages();

		$data = $this->render()->renderEntity(entity: $this->entity(), _extend: ['calculations'])->getObject();

		$this->assertSame(1, $data['good']);
		$this->assertArrayNotHasKey('bad', $data);
		$this->assertArrayNotHasKey('broken', $data);
		$this->assertStringContainsString('Virtual calculation "bad" failed: no', implode("\n", (array)$messages));
	}//end testAFailedCalculationOnlyLeavesItselfOut()

	/**
	 * Calculations that are not a list do nothing.
	 *
	 * @return void
	 */
	public function testCalculationsThatAreNotAListDoNothing(): void {
		$this->givenSchema(['x-openregister-calculations' => 'nope']);
		$this->evaluator->expects($this->never())->method('evaluate');

		$data = $this->render()->renderEntity(entity: $this->entity(), _extend: ['calculations'])->getObject();

		$this->assertSame('Z-1', $data['title']);
	}//end testCalculationsThatAreNotAListDoNothing()

	/**
	 * One recurrence property answers `_occurrences`, with the requested number of dates.
	 *
	 * @return void
	 */
	public function testOneRecurrencePropertyAnswersOccurrences(): void {
		$this->givenSchema()->setProperties(['rule' => ['type' => 'recurrence'], 'empty' => ['type' => 'recurrence']]);
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => $key === 'recurrenceOccurrences' ? '3' : $default
		);

		$data = $this->render($request)->renderEntity(entity: $this->entity(['rule' => 'FREQ=DAILY', 'empty' => '']))->getObject();

		$this->assertCount(3, $data['_occurrences']);
		$this->assertSame('FREQ=DAILY', $data['rule']);
		$this->assertArrayNotHasKey('rule_occurrences', $data);
	}//end testOneRecurrencePropertyAnswersOccurrences()

	/**
	 * Several recurrence properties answer per property, with the default number of dates.
	 *
	 * @return void
	 */
	public function testSeveralRecurrencePropertiesAnswerPerProperty(): void {
		$this->givenSchema()->setProperties(['a' => ['type' => 'recurrence'], 'b' => ['type' => 'recurrence'], 'c' => ['type' => 'string']]);

		$data = $this->render()->renderEntity(entity: $this->entity(['a' => 'FREQ=DAILY', 'b' => 'FREQ=WEEKLY', 'c' => 'FREQ=DAILY']))->getObject();

		$this->assertCount(5, $data['a_occurrences']);
		$this->assertCount(5, $data['b_occurrences']);
		$this->assertArrayNotHasKey('_occurrences', $data);
		$this->assertArrayNotHasKey('c_occurrences', $data);
	}//end testSeveralRecurrencePropertiesAnswerPerProperty()

	/**
	 * A count that is no number falls back to the default.
	 *
	 * @return void
	 */
	public function testACountThatIsNoNumberFallsBackToTheDefault(): void {
		$this->givenSchema()->setProperties(['rule' => ['type' => 'recurrence']]);
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => $key === 'recurrenceOccurrences' ? '3 days' : $default
		);

		$data = $this->render($request)->renderEntity(entity: $this->entity(['rule' => 'FREQ=DAILY']))->getObject();

		$this->assertCount(5, $data['_occurrences']);
	}//end testACountThatIsNoNumberFallsBackToTheDefault()

	/**
	 * Row translations are told the row's schema and register, for both row shapes.
	 *
	 * @return void
	 */
	public function testRowTranslationsAreToldTheRowsRegister(): void {
		$schema = $this->givenSchema();
		$register = new Register();
		$this->registers->method('find')->willReturn($register);
		$seen = [];
		$this->translationHandler = $this->createMock(TranslationHandler::class);
		$this->translationHandler->method('resolveTranslationsForRender')->willReturnCallback(
			static function (array $objectData, TranslationScope $scope) use (&$seen): array {
				$seen[] = [$scope->schema, $scope->register];
				$objectData['translated'] = true;

				return $objectData;
			}
		);
		$rows = [$this->entity(), ['@self' => ['schema' => 7, 'register' => 3]]];

		$this->render()->resolveTranslationsForRows(rows: $rows);

		$this->assertTrue($rows[0]->getObject()['translated']);
		$this->assertTrue($rows[1]['translated']);
		$this->assertSame([[$schema, $register], [$schema, $register]], $seen);
	}//end testRowTranslationsAreToldTheRowsRegister()

	/**
	 * A row without a schema, or with one that cannot be found, stays as it is.
	 *
	 * @return void
	 */
	public function testARowWithoutAKnownSchemaStaysAsItIs(): void {
		$this->schemaMapper->method('find')->willThrowException(new \RuntimeException('gone'));
		$this->translationHandler = $this->createMock(TranslationHandler::class);
		$this->translationHandler->expects($this->never())->method('resolveTranslationsForRender');
		$noSchema = new ObjectEntity();
		$noSchema->setObject(['title' => 'Z-1']);
		$rows = [$noSchema, $this->entity(), ['@self' => ['schema' => 7]], ['@self' => ['schema' => ['x']]]];

		$this->render()->resolveTranslationsForRows(rows: $rows);

		$this->assertSame('Z-1', $rows[0]->getObject()['title']);
		$this->assertSame(['@self' => ['schema' => 7]], $rows[2]);
	}//end testARowWithoutAKnownSchemaStaysAsItIs()

	/**
	 * A declared link that can be filled lands on `@self.externalLinks`, next to what `@self` holds.
	 *
	 * @return void
	 */
	public function testAFilledLinkLandsOnSelf(): void {
		$this->givenSchema(
			['x-openregister-external-links' => [['title' => 'Viewer', 'url' => 'https://example.org/{title}'], ['title' => 'Other', 'url' => 'https://example.org/{gone}'], 'nope']]
		);

		$data = $this->render()->renderEntity(entity: $this->entity(['title' => 'Z-1', '@self' => ['kept' => 1]]))->getObject();

		$this->assertSame([['title' => 'Viewer', 'url' => 'https://example.org/Z-1']], $data['@self']['externalLinks']);
		$this->assertSame(1, $data['@self']['kept']);
	}//end testAFilledLinkLandsOnSelf()

	/**
	 * A rendered object whose name has a translation for this reader is
	 * served under that name; without one it keeps its stored name.
	 *
	 * @return void
	 */
	public function testTheRenderedNameFollowsItsTranslation(): void {
		$this->givenSchema();
		$this->translationHandler->method('translatedName')->willReturnCallback(
			static fn (array $stored, array $resolved, Schema $schema, ?string $name): ?string => ($name === 'Bike shed' ? 'Fietsenhok' : null)
		);
		$translated = $this->entity();
		$translated->setName('Bike shed');
		$untranslated = $this->entity();
		$untranslated->setName('Z-1');

		$this->assertSame('Fietsenhok', $this->render()->renderEntity(entity: $translated)->getName());
		$this->assertSame('Z-1', $this->render()->renderEntity(entity: $untranslated)->getName());
	}//end testTheRenderedNameFollowsItsTranslation()

	/**
	 * No declared link, or none that can be filled, leaves no key behind.
	 *
	 * @return void
	 */
	public function testNoLinkLeavesNoKey(): void {
		$this->givenSchema(['x-openregister-external-links' => [['title' => 'Other', 'url' => 'https://example.org/{gone}']]]);

		$data = $this->render()->renderEntity(entity: $this->entity())->getObject();

		$this->assertArrayNotHasKey('externalLinks', ($data['@self'] ?? []));
	}//end testNoLinkLeavesNoKey()

	/**
	 * The annotation block joins what the row's retention already held.
	 *
	 * @return void
	 */
	public function testTheRetentionBlockJoinsTheRowsRetention(): void {
		$this->givenSchema(['x-openregister-archival' => ['retention' => ['default' => 'P1Y']]]);
		$entity = $this->entity();
		$entity->setCreated(new \DateTime('2026-01-02T00:00:00+00:00'));
		$entity->setRetention(['kept' => 1]);

		$retention = $this->render()->renderEntity(entity: $entity)->getRetention();

		$this->assertSame(1, $retention['kept']);
		$this->assertSame('P1Y', $retention['annotation']['effectiveRetention']);
		$this->assertStringStartsWith('2027-01-02', (string)$retention['annotation']['expiresAt']);
	}//end testTheRetentionBlockJoinsTheRowsRetention()

	/**
	 * A row without a creation date gets no annotation block.
	 *
	 * @return void
	 */
	public function testARowWithoutACreationDateGetsNoRetentionBlock(): void {
		$this->givenSchema(['x-openregister-archival' => ['retention' => ['default' => 'P1Y']]]);
		$entity = $this->entity();
		$entity->setCreated(null);
		$messages = $this->collectDebugMessages();

		$retention = ($this->render()->renderEntity(entity: $entity)->getRetention() ?? []);

		$this->assertArrayNotHasKey('annotation', $retention);
		$this->assertStringNotContainsString('archival retention', implode("\n", (array)$messages));
	}//end testARowWithoutACreationDateGetsNoRetentionBlock()

	/**
	 * A malformed annotation is a debug line, not a failed render.
	 *
	 * @return void
	 */
	public function testAMalformedAnnotationIsOnlyLogged(): void {
		$this->givenSchema(['x-openregister-archival' => ['nope' => true]]);
		$entity = $this->entity();
		$entity->setCreated(new \DateTime('2026-01-02T00:00:00+00:00'));
		$messages = $this->collectDebugMessages();

		$data = $this->render()->renderEntity(entity: $entity)->getObject();

		$this->assertSame('Z-1', $data['title']);
		$this->assertStringContainsString(
			'[RenderObject] archival retention compute failed for ' . self::UUID . ': ',
			implode("\n", (array)$messages)
		);
	}//end testAMalformedAnnotationIsOnlyLogged()

	/**
	 * The archival decision of a row with a retention block lands on the entity.
	 *
	 * @return void
	 */
	public function testTheArchivalDecisionLandsOnTheEntity(): void {
		$this->givenSchema(['x-openregister-archival' => ['retention' => ['default' => 'P1Y']]]);
		$entity = $this->entity();
		$entity->setCreated(new \DateTime('2026-01-02T00:00:00+00:00'));

		$retention = $this->render()->renderEntity(entity: $entity)->getArchivalRetention();
		$this->assertIsArray($retention);
		// The schema's default of one year runs from the creation date.
		$this->assertSame('P1Y', $retention['retentionPeriod']);
		$this->assertSame('2027-01-02T00:00:00+00:00', $retention['disposalDate']);
	}//end testTheArchivalDecisionLandsOnTheEntity()

	/**
	 * The lens is applied on every render and receives the rbac flag.
	 *
	 * @return void
	 */
	public function testTheLensReceivesTheRbacFlag(): void {
		$schema = $this->givenSchema();
		$lens   = $this->createMock(LensResolver::class);
		$seen = [];
		$lens->expects($this->once())
			->method('apply')
			->willReturnCallback(
				static function (?Schema $given, array $data, bool $rbac) use (&$seen): array {
					$seen = [$given, $rbac];
					return $data + ['lensed' => true];
				}
			);

		$rendered = $this->render(lens: $lens)->renderEntity(entity: $this->entity(), _rbac: false);

		$this->assertSame([$schema, false], $seen);
		$this->assertTrue($rendered->getObject()['lensed']);
	}//end testTheLensReceivesTheRbacFlag()

	/**
	 * The URN comes from UrnService, and a failure there is logged, not thrown.
	 *
	 * @return void
	 */
	public function testUrnIsSetAndAFailureIsOnlyLogged(): void {
		$this->givenSchema();
		$this->urnService->method('buildForObject')
			->willReturnOnConsecutiveCalls('urn:nl-or:x:r:s:'.self::UUID, $this->throwException(new RuntimeException('boom')));
		$messages = $this->collectDebugMessages();

		$render = $this->render();
		$this->assertSame('urn:nl-or:x:r:s:'.self::UUID, $render->renderEntity(entity: $this->entity())->getUrn());
		$this->assertNull($render->renderEntity(entity: $this->entity())->getUrn());
		$this->assertContains('[RenderObject] URN derivation failed for object '.self::UUID.': boom', $messages->getArrayCopy());
	}//end testUrnIsSetAndAFailureIsOnlyLogged()

	/**
	 * Translation completeness is attached when non-empty; a failure is only logged.
	 *
	 * @return void
	 */
	public function testTranslationCompletenessIsAttachedAndAFailureIsOnlyLogged(): void {
		$this->givenSchema();
		$this->translationStatus->method('completenessForObject')
			->willReturnOnConsecutiveCalls(['nl' => 1.0], [], $this->throwException(new RuntimeException('boom')));
		$messages = $this->collectDebugMessages();

		$render = $this->render();
		$this->assertSame(['nl' => 1.0], $render->renderEntity(entity: $this->entity())->getTranslationCompleteness());
		$this->assertNull($render->renderEntity(entity: $this->entity())->getTranslationCompleteness());
		$this->assertNull($render->renderEntity(entity: $this->entity())->getTranslationCompleteness());
		$this->assertContains(
			'[RenderObject] translation completeness lookup failed for '.self::UUID.': boom',
			$messages->getArrayCopy()
		);
	}//end testTranslationCompletenessIsAttachedAndAFailureIsOnlyLogged()

	/**
	 * A container answering only the watcher markers.
	 *
	 * @param ObjectWatchMarkersInterface $watchers The watcher service.
	 *
	 * @return ContainerInterface
	 */
	private function containerWithWatchers(ObjectWatchMarkersInterface $watchers): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($watchers): object {
				if ($id === ObjectWatchMarkersInterface::class) {
					return $watchers;
				}

				throw new RuntimeException('not in this test: '.$id);
			}
		);

		return $container;
	}//end containerWithWatchers()

	/**
	 * A watcher service for a signed-in reader, answering counts from a map.
	 *
	 * @param bool               $maySee Whether the reader may see counts.
	 * @param array<string, int> $counts The counts by uuid.
	 *
	 * @return ObjectWatchMarkersInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private function watchers(bool $maySee, array $counts = []): ObjectWatchMarkersInterface {
		$watchers = $this->createMock(ObjectWatchMarkersInterface::class);
		$watchers->method('callerUid')->willReturn('alice');
		$watchers->method('maySeeWatchers')->willReturn($maySee);
		$watchers->method('watcherCount')->willReturnCallback(fn (string $uuid): int => ($counts[$uuid] ?? 0));

		return $watchers;
	}//end watchers()

	/**
	 * A page primes the watcher counts of all its rows once, on the first row that may show one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	public function testAPagePrimesItsWatcherCountsOnce(): void {
		$this->givenSchema();
		$watchers = $this->watchers(maySee: true, counts: ['u-1' => 2, 'u-3' => 5]);
		$watchers->expects($this->once())->method('primeWatcherCounts')->with(['u-1', 'u-2', 'u-3']);

		$rows = $this->render(container: $this->containerWithWatchers($watchers))->renderRows(entities: $this->pageOf(['u-1', 'u-2', 'u-3']), selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: ['@self.watcherCount']));

		$this->assertSame([2, 0, 5], array_map(fn (ObjectEntity $row): ?int => (fn () => $this->watcherCount)->call($row), $rows));
	}//end testAPagePrimesItsWatcherCountsOnce()

	/**
	 * A reader who may see no count, and a single read, prime nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	public function testNoPrimeWithoutAVisibleCountOrOutsideAPage(): void {
		$this->givenSchema();
		$hidden = $this->watchers(maySee: false);
		$hidden->expects($this->never())->method('primeWatcherCounts');
		$this->render(container: $this->containerWithWatchers($hidden))->renderRows(entities: $this->pageOf(['u-1', 'u-2']), selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: ['@self.watcherCount']));

		$single = $this->watchers(maySee: true, counts: [self::UUID => 4]);
		$single->expects($this->never())->method('primeWatcherCounts');
		$render = $this->render(container: $this->containerWithWatchers($single));
		$this->assertSame(4, (fn () => $this->watcherCount)->call($render->renderEntity(entity: $this->entity(), _extend: ['@self.watcherCount'])));
	}//end testNoPrimeWithoutAVisibleCountOrOutsideAPage()

	/**
	 * Entities of schema 7 with the given uuids.
	 *
	 * @param list<string> $uuids The uuids.
	 *
	 * @return list<ObjectEntity>
	 */
	private function pageOf(array $uuids): array {
		return array_map(
			function (string $uuid): ObjectEntity {
				$entity = $this->entity();
				$entity->setUuid($uuid);
				return $entity;
			},
			$uuids
		);
	}//end pageOf()

	/**
	 * A page render asks the completeness of all its rows once, and no row asks on its own.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	public function testAPageAsksTheCompletenessOfItsRowsOnce(): void {
		$schema = $this->givenSchema();
		$nl     = ['nl' => ['translated' => 1, 'total' => 1, 'ratio' => 1.0]];
		$this->translationStatus->expects($this->once())->method('completenessForObjects')
			->with(['u-1', 'u-2', 'u-3'], $schema)
			->willReturn(['u-1' => $nl, 'u-2' => [], 'u-3' => $nl]);
		$this->translationStatus->expects($this->never())->method('completenessForObject');

		$rows = $this->render()->renderRows(entities: $this->pageOf(['u-1', 'u-2', 'u-3']), selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: []));

		$this->assertSame([$nl, null, $nl], array_map(fn (ObjectEntity $row) => $row->getTranslationCompleteness(), $rows));
	}//end testAPageAsksTheCompletenessOfItsRowsOnce()

	/**
	 * A failed page ask leaves every row to ask on its own, and the page prime does not outlive the page.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	public function testAFailedPageAskFallsBackPerRowAndThePrimeEndsWithThePage(): void {
		$this->givenSchema();
		$nl = ['nl' => ['translated' => 1, 'total' => 1, 'ratio' => 1.0]];
		$this->translationStatus->method('completenessForObjects')
			->willReturnOnConsecutiveCalls($this->throwException(new RuntimeException('boom')), ['u-1' => []]);
		$this->translationStatus->expects($this->exactly(3))->method('completenessForObject')->willReturn($nl);
		$messages = $this->collectDebugMessages();

		$render = $this->render();
		$rows   = $render->renderRows(entities: $this->pageOf(['u-1', 'u-2']), selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: []));
		$this->assertSame([$nl, $nl], array_map(fn (ObjectEntity $row) => $row->getTranslationCompleteness(), $rows));
		$this->assertContains('[RenderObject] page translation completeness lookup failed; rows ask one by one: boom', $messages->getArrayCopy());

		// The second page primes u-1 as untranslated; a later single read of u-1 asks again.
		$this->assertNull($render->renderRows(entities: $this->pageOf(['u-1']), selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: []))[0]->getTranslationCompleteness());
		$single = $this->entity();
		$single->setUuid('u-1');
		$this->assertSame($nl, $render->renderEntity(entity: $single)->getTranslationCompleteness());
	}//end testAFailedPageAskFallsBackPerRowAndThePrimeEndsWithThePage()

	/**
	 * A completeness service without the batch contract is asked per row, as before.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	public function testACompletenessServiceWithoutTheBatchContractIsAskedPerRow(): void {
		$this->givenSchema();
		$nl           = ['nl' => ['translated' => 1, 'total' => 1, 'ratio' => 1.0]];
		$completeness = $this->createMock(TranslationCompletenessInterface::class);
		$completeness->expects($this->exactly(2))->method('completenessForObject')->willReturn($nl);

		$rows = $this->render(completeness: $completeness)->renderRows(entities: $this->pageOf(['u-1', 'u-2']), selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: []));

		$this->assertSame([$nl, $nl], array_map(fn (ObjectEntity $row) => $row->getTranslationCompleteness(), $rows));
	}//end testACompletenessServiceWithoutTheBatchContractIsAskedPerRow()

	/**
	 * A container answering only the read-state marker.
	 *
	 * @param ObjectUnreadMarkerInterface $readState The read-state service.
	 *
	 * @return ContainerInterface
	 */
	private function containerWithReadState(ObjectUnreadMarkerInterface $readState): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($readState): object {
				if ($id === ObjectUnreadMarkerInterface::class) {
					return $readState;
				}

				throw new RuntimeException('not in this test: '.$id);
			}
		);

		return $container;
	}//end containerWithReadState()

	/**
	 * A read-state service for a reader, answering unread from a set.
	 *
	 * @param string|null  $uid    The reader, null for anonymous.
	 * @param list<string> $unread The unread uuids.
	 *
	 * @return ObjectUnreadMarkerInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private function readState(?string $uid, array $unread = []): ObjectUnreadMarkerInterface {
		$readState = $this->createMock(ObjectUnreadMarkerInterface::class);
		$readState->method('callerUid')->willReturn($uid);
		$readState->method('isUnreadForCaller')->willReturnCallback(fn (string $uuid): bool => in_array($uuid, $unread, true));

		return $readState;
	}//end readState()

	/**
	 * A page asks the read state of all its rows once, on its first row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-unread-is-a-filter-and-a-badge-resolved-in-the-query-req-ors-002
	 */
	public function testAPagePrimesItsReadStateOnce(): void {
		$this->givenSchema();
		$readState = $this->readState(uid: 'anna', unread: ['u-2']);
		$readState->expects($this->once())->method('primeUnreadMarkers')->with(['u-1', 'u-2', 'u-3']);

		$rows = $this->render(container: $this->containerWithReadState($readState))->renderRows(entities: $this->pageOf(['u-1', 'u-2', 'u-3']), selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: ['@self.unread']));

		$this->assertSame([false, true, false], array_map(fn (ObjectEntity $row): ?bool => $row->jsonSerialize()['@self']['unread'] ?? null, $rows));
	}//end testAPagePrimesItsReadStateOnce()

	/**
	 * Without `_extend` asking for them, a page asks neither the watchers nor the read state.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-unread-is-a-filter-and-a-badge-resolved-in-the-query-req-ors-002
	 */
	public function testAPageWithoutTheExtrasAsksNoMarkers(): void {
		$this->givenSchema();
		$readState = $this->readState(uid: 'anna', unread: ['u-2']);
		$readState->expects($this->never())->method('primeUnreadMarkers');
		$rows = $this->render(container: $this->containerWithReadState($readState))->renderRows(entities: $this->pageOf(['u-1', 'u-2']), selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: []));
		$this->assertSame([null, null], array_map(fn (ObjectEntity $row): ?bool => $row->jsonSerialize()['@self']['unread'] ?? null, $rows));

		$watchers = $this->watchers(maySee: true, counts: ['u-1' => 2]);
		$watchers->expects($this->never())->method('callerUid');
		$this->render(container: $this->containerWithWatchers($watchers))->renderRows(entities: $this->pageOf(['u-1']), selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: []));
	}//end testAPageWithoutTheExtrasAsksNoMarkers()

	/**
	 * An anonymous page and a single read prime nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-unread-is-a-filter-and-a-badge-resolved-in-the-query-req-ors-002
	 */
	public function testNoReadStatePrimeForAnonymousOrOutsideAPage(): void {
		$this->givenSchema();
		$anonymous = $this->readState(uid: null);
		$anonymous->expects($this->never())->method('primeUnreadMarkers');
		$this->render(container: $this->containerWithReadState($anonymous))->renderRows(entities: $this->pageOf(['u-1', 'u-2']), selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: []));

		$single = $this->readState(uid: 'anna', unread: [self::UUID]);
		$single->expects($this->never())->method('primeUnreadMarkers');
		$this->render(container: $this->containerWithReadState($single))->renderEntity(entity: $this->entity());
	}//end testNoReadStatePrimeForAnonymousOrOutsideAPage()

	/**
	 * Registry state is read only for an annotated schema; a failure is only logged.
	 *
	 * @return void
	 */
	public function testRegistryStateIsReadForAnAnnotatedSchema(): void {
		$this->givenSchema();
		$registry = $this->createMock(RegistrySubscriptionService::class);
		$registry->method('annotationFor')->willReturnOnConsecutiveCalls(['source' => 'x'], null, ['source' => 'x']);
		$registry->method('stateFor')
			->willReturnOnConsecutiveCalls(['status' => 'subscribed'], $this->throwException(new RuntimeException('boom')));
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(RegistrySubscriptionService::class)->willReturn($registry);
		$messages = $this->collectDebugMessages();

		$render = $this->render(container: $container);
		$this->assertSame(['status' => 'subscribed'], $render->renderEntity(entity: $this->entity())->getRegistryState());
		$this->assertNull($render->renderEntity(entity: $this->entity())->getRegistryState());
		$this->assertNull($render->renderEntity(entity: $this->entity())->getRegistryState());
		$this->assertContains(
			'[RenderObject] registry subscription state lookup failed for '.self::UUID.': boom',
			$messages->getArrayCopy()
		);
	}//end testRegistryStateIsReadForAnAnnotatedSchema()

	/**
	 * A page of a registry schema asks the subscription state of all its rows once, and no row asks on its own.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-an-object-carries-a-subscription-state-a-user-can-request-or-end
	 */
	public function testAPageAsksTheRegistryStateOfItsRowsOnce(): void {
		$this->givenSchema();
		$registry = $this->createMock(RegistrySubscriptionService::class);
		$registry->method('annotationFor')->willReturn(['source' => 'x']);
		$registry->expects($this->once())->method('statesFor')->with(['u-1', 'u-2', 'u-3'])
			->willReturn(['u-1' => ['status' => 'subscribed'], 'u-3' => ['status' => 'requested']]);
		$registry->expects($this->never())->method('stateFor');
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(RegistrySubscriptionService::class)->willReturn($registry);

		$rows = $this->render(container: $container)->renderRows(entities: $this->pageOf(['u-1', 'u-2', 'u-3']), selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: []));

		$this->assertSame(
			[['status' => 'subscribed'], null, ['status' => 'requested']],
			array_map(fn (ObjectEntity $row): ?array => $row->getRegistryState(), $rows)
		);
	}//end testAPageAsksTheRegistryStateOfItsRowsOnce()

	/**
	 * A row without a uuid is left out of the page's one registry ask.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-an-object-carries-a-subscription-state-a-user-can-request-or-end
	 */
	public function testAPageRegistryAskLeavesOutARowWithoutAUuid(): void {
		$this->givenSchema();
		$registry = $this->createMock(RegistrySubscriptionService::class);
		$registry->method('annotationFor')->willReturn(['source' => 'x']);
		$registry->expects($this->once())->method('statesFor')->with(['u-1'])->willReturn(['u-1' => ['status' => 'subscribed']]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($registry);

		[$kept, $noUuid] = $this->pageOf(['u-1', 'u-2']);
		$noUuid->setUuid(null);

		$rows = $this->render(container: $container)->renderRows(entities: [$kept, $noUuid], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: []));

		$this->assertSame(['status' => 'subscribed'], $rows[0]->getRegistryState());
	}//end testAPageRegistryAskLeavesOutARowWithoutAUuid()

	/**
	 * A page without a registry schema asks nothing, a failed page ask falls back per row, and a single read asks per row.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-an-object-carries-a-subscription-state-a-user-can-request-or-end
	 */
	public function testARegistryStatePagePrimeOnlyWhenItCan(): void {
		$this->givenSchema();
		$plain = $this->createMock(RegistrySubscriptionService::class);
		$plain->method('annotationFor')->willReturn(null);
		$plain->expects($this->never())->method('statesFor');
		$plain->expects($this->never())->method('stateFor');
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($plain);
		$this->render(container: $container)->renderRows(entities: $this->pageOf(['u-1', 'u-2']), selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: []));

		$failing = $this->createMock(RegistrySubscriptionService::class);
		$failing->method('annotationFor')->willReturn(['source' => 'x']);
		$failing->method('statesFor')->willThrowException(new RuntimeException('down'));
		$failing->expects($this->exactly(2))->method('stateFor')->willReturn(['status' => 'subscribed']);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($failing);
		$rows = $this->render(container: $container)->renderRows(entities: $this->pageOf(['u-1', 'u-2']), selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: []));
		$this->assertSame(['status' => 'subscribed'], $rows[1]->getRegistryState());

		$single = $this->createMock(RegistrySubscriptionService::class);
		$single->method('annotationFor')->willReturn(['source' => 'x']);
		$single->expects($this->never())->method('statesFor');
		$single->expects($this->once())->method('stateFor')->with(self::UUID)->willReturn(null);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($single);
		$this->assertNull($this->render(container: $container)->renderEntity(entity: $this->entity())->getRegistryState());
	}//end testARegistryStatePagePrimeOnlyWhenItCan()

	/**
	 * A failing language-meta attach is logged and leaves the object rendered.
	 *
	 * @return void
	 */
	public function testALanguageMetaFailureIsOnlyLogged(): void {
		$this->givenSchema();
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static function (string $key, $default = null) {
				if ($key === '_translationMeta') {
					return 'true';
				}

				return $default;
			}
		);
		$this->translationHandler->method('getTranslatableProperties')->willThrowException(new RuntimeException('boom'));
		$messages = $this->collectDebugMessages();

		$rendered = $this->render(request: $request)->renderEntity(entity: $this->entity());

		$this->assertSame('Z-1', $rendered->getObject()['title']);
		$languageMeta = array_values(
			array_filter(
				$messages->getArrayCopy(),
				static fn (string $message): bool => str_contains($message, 'languageMeta')
			)
		);
		$this->assertCount(1, $languageMeta);
		$this->assertSame('[RenderObject] languageMeta attach failed for '.self::UUID.': boom', $languageMeta[0]);
	}//end testALanguageMetaFailureIsOnlyLogged()

	/**
	 * A request asking _translationMeta=true.
	 *
	 * @return IRequest
	 */
	private function languageMetaRequest(): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, $default = null) => ($key === '_translationMeta' ? 'true' : $default)
		);

		return $request;
	}//end languageMetaRequest()

	/**
	 * The served-language status of each row's title in its language meta.
	 *
	 * @param list<ObjectEntity> $rows The rendered rows.
	 *
	 * @return list<string|null>
	 */
	private static function titleStatuses(array $rows): array {
		return array_map(
			static fn (ObjectEntity $row): ?string => ($row->getObject()['_meta']['languageMeta']['title']['status'] ?? null),
			$rows
		);
	}//end titleStatuses()

	/**
	 * A page asking the language meta reads the sidecar statuses of all its rows once, and no row asks per property.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/i18n-source-of-truth/spec.md
	 */
	public function testAPageAsksItsSidecarStatusesOnce(): void {
		$this->givenSchema();
		$this->translationHandler->method('getTranslatableProperties')->willReturn(['title']);
		$languages = $this->createMock(LanguageService::class);
		$languages->method('getPreferredLanguage')->willReturn('en');
		$sidecar = $this->createMock(TranslationMapper::class);
		$sidecar->expects($this->once())->method('rowStatusesFor')->with(['u-1', 'u-2', 'u-3'], 'en')
			->willReturn(['u-1' => ['title' => 'published'], 'u-3' => ['title' => 'draft']]);
		$sidecar->expects($this->never())->method('rowStatus');

		$rows = $this->render(request: $this->languageMetaRequest(), translationMapper: $sidecar, languageService: $languages)
			->renderRows(entities: $this->pageOf(['u-1', 'u-2', 'u-3']), selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: []));

		$this->assertSame(['published', 'missing', 'draft'], self::titleStatuses($rows));
	}//end testAPageAsksItsSidecarStatusesOnce()

	/**
	 * Without _translationMeta nothing is asked; a failed page ask and a single read ask per property.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/i18n-source-of-truth/spec.md
	 */
	public function testSidecarStatusesArePrimedOnlyWhenAskedAndItCan(): void {
		$this->givenSchema();
		$this->translationHandler->method('getTranslatableProperties')->willReturn(['title']);
		$languages = $this->createMock(LanguageService::class);
		$languages->method('getPreferredLanguage')->willReturn('en');

		$unasked = $this->createMock(TranslationMapper::class);
		$unasked->expects($this->never())->method('rowStatusesFor');
		$this->render(translationMapper: $unasked, languageService: $languages)->renderRows(entities: $this->pageOf(['u-1']), selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: []));

		$failing = $this->createMock(TranslationMapper::class);
		$failing->method('rowStatusesFor')->willThrowException(new RuntimeException('down'));
		$failing->expects($this->exactly(2))->method('rowStatus')->willReturn('published');
		$rows = $this->render(request: $this->languageMetaRequest(), translationMapper: $failing, languageService: $languages)
			->renderRows(entities: $this->pageOf(['u-1', 'u-2']), selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: []));
		$this->assertSame(['published', 'published'], self::titleStatuses($rows));

		$single = $this->createMock(TranslationMapper::class);
		$single->expects($this->never())->method('rowStatusesFor');
		$single->expects($this->once())->method('rowStatus')->willReturn(null);
		$rendered = $this->render(request: $this->languageMetaRequest(), translationMapper: $single, languageService: $languages)
			->renderEntity(entity: $this->entity());
		$this->assertSame(['missing'], self::titleStatuses([$rendered]));
	}//end testSidecarStatusesArePrimedOnlyWhenAskedAndItCan()

	/**
	 * An unknown schema is looked up once per render.
	 *
	 * getSchema() remembers a miss as well as a hit, so the eight places a render
	 * asks for the entity's schema cost one lookup (was eight queries).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/render-remembers-an-unresolved-schema-ref/specs/upgrade-performance/spec.md#requirement-a-render-resolves-each-schema-reference-once
	 */
	public function testAMissingSchemaIsLookedUpAFixedNumberOfTimes(): void {
		$this->schemaMapper->expects($this->once())
			->method('find')
			->willThrowException(new \Exception('not found'));

		$this->render()->renderEntity(entity: $this->entity(), _extend: ['title']);
	}//end testAMissingSchemaIsLookedUpAFixedNumberOfTimes()

	/**
	 * A filter mismatch empties the object before anything else renders.
	 *
	 * @return void
	 */
	public function testAFilterMismatchStopsTheRender(): void {
		$this->givenSchema();
		$this->urnService->expects($this->never())->method('buildForObject');

		$rendered = $this->render()->renderEntity(entity: $this->entity(), filter: ['title' => 'other']);

		$this->assertSame(['id' => self::UUID], $rendered->getObject());
	}//end testAFilterMismatchStopsTheRender()

	/**
	 * Requested fields keep `id` and drop everything else that is not named.
	 *
	 * @return void
	 */
	public function testFieldSelectionKeepsIdAndNamedFields(): void {
		$this->givenSchema();

		$rendered = $this->render()->renderEntity(
			entity: $this->entity(['id' => self::UUID, 'title' => 'Z-1', 'other' => 'x', 'empty' => null]),
			fields: ['title', 'empty']
		);

		$this->assertSame(['id' => self::UUID, 'title' => 'Z-1'], $rendered->getObject());
	}//end testFieldSelectionKeepsIdAndNamedFields()
}//end class
