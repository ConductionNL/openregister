<?php

/**
 * Unit tests for GeneratedIdentifierListener.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Listener\GeneratedIdentifierListener;
use OCA\OpenRegister\Service\Object\ObjectEventGate;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclaration;
use OCA\OpenRegister\Service\Schemas\IdentityRewriteScope;
use OCA\OpenRegister\Service\SequenceScope;
use OCA\OpenRegister\Service\RunningNumbers;
use OCA\OpenRegister\Service\SequenceService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * What the listener writes, what it refuses, and what it leaves alone.
 *
 * Two of these can only be asserted by COUNTING calls to the sequence service.
 * A create that supplies its own value must take NO number, and an update must
 * take none either. Both return the same object to the caller whether a number
 * was burnt or not, so the call count is the only thing that separates a
 * working guard from a counter quietly running away.
 *
 */
#[CoversClass(\OCA\OpenRegister\Listener\GeneratedIdentifierListener::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectCreatingEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectUpdatingEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectEventGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\RunningNumbers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\IdentityRewriteScope::class)]
class GeneratedIdentifierListenerTest extends TestCase {

	/**
	 * The sequence service double.
	 *
	 * @var SequenceService&MockObject
	 */
	private $sequences;

	/**
	 * The schema mapper double.
	 *
	 * @var SchemaMapper&MockObject
	 */
	private $schemaMapper;

	/**
	 * The listener under test.
	 *
	 * @var GeneratedIdentifierListener
	 */
	private GeneratedIdentifierListener $listener;

	/**
	 * Build fresh doubles for each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->sequences = $this->createMock(SequenceService::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->listener = new GeneratedIdentifierListener(
			$this->schemaMapper,
			new RunningNumbers($this->sequences),
			$this->createMock(LoggerInterface::class),
			// The real gate: it decides what a draft is held from, here as after a write.
			new ObjectEventGate($this->createMock(IEventDispatcher::class))
		);

	}//end setUp()

	/**
	 * Wire the schema mapper to answer a schema with the given properties.
	 *
	 * @param array<string, mixed> $properties The schema's properties.
	 *
	 * @return void
	 */
	private function schemaWith(array $properties): void {
		$schema = new Schema();
		$schema->setProperties($properties);

		$this->schemaMapper->method('find')->willReturn($schema);

	}//end schemaWith()

	/**
	 * One declared identifier property.
	 *
	 * @param string $sequence The counter's name.
	 * @param string $format The format.
	 *
	 * @return array<string, mixed> The property definition.
	 */
	private function declaredProperty(string $sequence = 'case', string $format = 'Z-{year}-{seq:5}'): array {
		return [
			'type' => 'string',
			GeneratedIdentifierDeclaration::ANNOTATION => [
				'sequence' => $sequence,
				'format' => $format,
				'resetOn' => 'year',
			],
		];

	}//end declaredProperty()

	/**
	 * An object carrying a body and a schema.
	 *
	 * @param array<string, mixed> $body The object's data.
	 *
	 * @return ObjectEntity&MockObject The object double.
	 */
	private function objectWith(array $body): ObjectEntity {
		// A REAL entity, not a double. `setObject()` is answered by the
		// Entity base class's `__call`, so a double cannot be told what to do
		// with it, and a double that could would be asserting itself: the
		// listener's whole job on create is what it writes back through that
		// setter.
		$object = new ObjectEntity();
		$object->setSchema('777');
		$object->setObject($body);

		return $object;

	}//end objectWith()

	/**
	 * An empty declared property is filled from its counter.
	 *
	 * @return void
	 */
	public function testAnEmptyIdentifierIsFilled(): void {
		$this->schemaWith(properties: ['identifier' => $this->declaredProperty()]);
		$this->sequences->expects($this->once())
			->method('reserveNext')
			->willReturn(1);

		$object = $this->objectWith(body: ['title' => 'A case']);

		$this->listener->handle(new ObjectCreatingEvent($object));

		$this->assertMatchesRegularExpression(
			'/^Z-\d{4}-00001$/',
			(string)($object->getObject()['identifier'] ?? '')
		);
		$this->assertSame(
			'A case',
			($object->getObject()['title'] ?? null),
			'filling the identifier must not drop the rest of the body'
		);

	}//end testAnEmptyIdentifierIsFilled()

	/**
	 * The schema is read without the writer's RBAC and multitenancy, so a writer outside the schema's organisation still gets the number.
	 *
	 * @return void
	 */
	public function testTheSchemaIsReadAsTheSystem(): void {
		$schema = new Schema();
		$schema->setProperties(['identifier' => $this->declaredProperty()]);
		$this->schemaMapper->expects($this->once())
			->method('find')
			->with(777, [], false, false)
			->willReturn($schema);
		$this->sequences->method('reserveNext')->willReturn(7);

		$object = $this->objectWith(body: ['title' => 'A case']);

		$this->listener->handle(new ObjectCreatingEvent($object));

		$this->assertMatchesRegularExpression('/^Z-\d{4}-00007$/', (string)($object->getObject()['identifier'] ?? ''));

	}//end testTheSchemaIsReadAsTheSystem()

	/**
	 * An object without a schema, or whose schema cannot be read, takes no number; the unreadable schema is logged.
	 *
	 * @return void
	 */
	public function testWithoutAReadableSchemaNoNumberIsTaken(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')
			->with('[GeneratedIdentifierListener] schema 777 not readable: schema gone');
		$this->schemaMapper->method('find')->willThrowException(new \RuntimeException('schema gone'));
		$this->sequences->expects($this->never())->method('reserveNext');
		$listener = new GeneratedIdentifierListener(
			$this->schemaMapper,
			new RunningNumbers($this->sequences),
			$logger,
			new ObjectEventGate($this->createMock(IEventDispatcher::class))
		);

		$unreadable = $this->objectWith(body: ['title' => 'A case']);
		$listener->handle(new ObjectCreatingEvent($unreadable));

		$schemaless = new ObjectEntity();
		$schemaless->setObject(['title' => 'No schema']);
		$listener->handle(new ObjectCreatingEvent($schemaless));

		$this->assertArrayNotHasKey('identifier', $unreadable->getObject());
		$this->assertSame('A case', $unreadable->getObject()['title']);
		$this->assertSame('No schema', $schemaless->getObject()['title']);
	}//end testWithoutAReadableSchemaNoNumberIsTaken()

	/**
	 * A named counter is drawn at register 0 and schema 0, keyed by its name.
	 *
	 * That sentinel is what lets two schemas share one counter. Scoped to the
	 * real register and schema instead, "cases and complaints number from one
	 * counter" silently becomes two counters that both start at one.
	 *
	 * @return void
	 */
	public function testANamedCounterIsGlobalAndKeyedByItsName(): void {
		$this->schemaWith(properties: ['identifier' => $this->declaredProperty(sequence: 'register')]);

		$seenScope = null;
		$this->sequences->expects($this->once())
			->method('reserveNext')
			->willReturnCallback(
				static function (SequenceScope $sequence) use (&$seenScope): int {
					[$registerId, $schemaId, $scopeKey] = [$sequence->registerId, $sequence->schemaId, $sequence->scopeKey];
					$seenScope = [$registerId, $schemaId, $scopeKey];

					return 7;
				}
			);

		$this->listener->handle(new ObjectCreatingEvent($this->objectWith(body: [])));

		$this->assertSame(0, $seenScope[0]);
		$this->assertSame(0, $seenScope[1]);
		$this->assertStringContainsString('register', $seenScope[2]);

	}//end testANamedCounterIsGlobalAndKeyedByItsName()

	/**
	 * A case and then a complaint, two schemas naming sequence `register`, draw
	 * from one counter: the complaint's number is one higher than the case's.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-cases-and-complaints-number-from-one-counter
	 *
	 * @return void
	 */
	public function testTwoSchemasNamingOneSequenceShareItsCounter(): void {
		$caseSchema = new Schema();
		$caseSchema->setProperties(['identifier' => $this->declaredProperty(sequence: 'register', format: 'Z-{year}-{seq:5}')]);
		$complaintSchema = new Schema();
		$complaintSchema->setProperties(['identifier' => $this->declaredProperty(sequence: 'register', format: 'K-{year}-{seq:5}')]);
		$this->schemaMapper->method('find')->willReturnCallback(
			static fn (...$args): Schema => ((string)($args['id'] ?? $args[0]) === '801') ? $complaintSchema : $caseSchema
		);

		// A counter per scope, as the sequences table keeps them.
		$counters = [];
		$this->sequences->method('reserveNext')->willReturnCallback(
			static function (SequenceScope $scope) use (&$counters): int {
				$key = $scope->registerId.'/'.$scope->schemaId.'/'.$scope->scopeKey;
				$counters[$key] = (($counters[$key] ?? 0) + 1);
				return $counters[$key];
			}
		);

		$case = $this->objectWith(body: []);
		$complaint = $this->objectWith(body: []);
		$complaint->setSchema('801');

		$this->listener->handle(new ObjectCreatingEvent($case));
		$this->listener->handle(new ObjectCreatingEvent($complaint));

		$this->assertMatchesRegularExpression('/^Z-\d{4}-00001$/', (string)($case->getObject()['identifier'] ?? ''));
		$this->assertMatchesRegularExpression('/^K-\d{4}-00002$/', (string)($complaint->getObject()['identifier'] ?? ''));
		$this->assertCount(1, $counters, 'both schemas took from the one counter');
	}//end testTwoSchemasNamingOneSequenceShareItsCounter()

	/**
	 * Two creates in one year without an identifier get consecutive numbers of that year.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-two-creates-get-consecutive-identifiers
	 *
	 * @return void
	 */
	public function testTwoCreatesGetConsecutiveIdentifiersOfTheYear(): void {
		$this->schemaWith(properties: ['identifier' => $this->declaredProperty()]);
		$counters = [];
		$this->sequences->method('reserveNext')->willReturnCallback(
			static function (SequenceScope $scope) use (&$counters): int {
				$counters[$scope->scopeKey] = (($counters[$scope->scopeKey] ?? 0) + 1);
				return $counters[$scope->scopeKey];
			}
		);

		$first = $this->objectWith(body: []);
		$second = $this->objectWith(body: []);
		$this->listener->handle(new ObjectCreatingEvent($first));
		$this->listener->handle(new ObjectCreatingEvent($second));

		$year = (new \DateTimeImmutable('now'))->format('Y');
		$this->assertSame(['Z-'.$year.'-00001', 'Z-'.$year.'-00002'], [$first->getObject()['identifier'] ?? null, $second->getObject()['identifier'] ?? null]);
	}//end testTwoCreatesGetConsecutiveIdentifiersOfTheYear()

	/**
	 * A second declared identifier gets its own number, not nothing.
	 *
	 * A loop that stopped at the first declaration would leave this one empty,
	 * and an empty string is exactly what the property would have held anyway.
	 *
	 * @return void
	 */
	public function testASecondDeclaredIdentifierIsAlsoFilled(): void {
		$this->schemaWith(
			properties: [
				'identifier' => $this->declaredProperty(sequence: 'case'),
				'publicNumber' => $this->declaredProperty(sequence: 'public', format: 'P-{year}-{seq:3}'),
			]
		);
		$this->sequences->expects($this->exactly(2))
			->method('reserveNext')
			->willReturn(4);

		$object = $this->objectWith(body: []);

		$this->listener->handle(new ObjectCreatingEvent($object));

		$this->assertMatchesRegularExpression(
			'/^Z-\d{4}-00004$/',
			(string)($object->getObject()['identifier'] ?? '')
		);
		$this->assertMatchesRegularExpression(
			'/^P-\d{4}-004$/',
			(string)($object->getObject()['publicNumber'] ?? '')
		);

	}//end testASecondDeclaredIdentifierIsAlsoFilled()

	/**
	 * A supplied value is kept, and the counter is pushed past it.
	 *
	 * Both halves are asserted. Keeping the value without advancing leaves the
	 * counter at zero, so the next create issues number one and the collision
	 * surfaces on the hundred-and-twentieth create rather than the first.
	 *
	 * @return void
	 */
	public function testASuppliedValueIsKeptAndAdvancesTheCounter(): void {
		$this->schemaWith(properties: ['identifier' => $this->declaredProperty()]);
		$this->sequences->expects($this->never())->method('reserveNext');
		$this->sequences->expects($this->once())
			->method('advanceTo')
			->with($this->callback(static fn (SequenceScope $s): bool => $s->registerId === 0 && $s->schemaId === 0 && str_contains($s->scopeKey, 'case')), 120);

		$object = $this->objectWith(body: ['identifier' => 'Z-2026-00120']);

		$this->listener->handle(new ObjectCreatingEvent($object));

		$this->assertSame(
			'Z-2026-00120',
			($object->getObject()['identifier'] ?? null),
			'a supplied identifier must be kept, not overwritten'
		);

	}//end testASuppliedValueIsKeptAndAdvancesTheCounter()

	/**
	 * A supplied value the format does not recognise is left entirely alone.
	 *
	 * An instance that numbered its cases by hand before the annotation
	 * existed still has to be importable, and its old numbers are not this
	 * counter's to reason about.
	 *
	 * @return void
	 */
	public function testAForeignSuppliedValueDoesNotTouchTheCounter(): void {
		$this->schemaWith(properties: ['identifier' => $this->declaredProperty()]);
		$this->sequences->expects($this->never())->method('reserveNext');
		$this->sequences->expects($this->never())->method('advanceTo');

		$this->listener->handle(new ObjectCreatingEvent($this->objectWith(body: ['identifier' => 'OLD/7'])));

	}//end testAForeignSuppliedValueDoesNotTouchTheCounter()

	/**
	 * A schema declaring nothing never touches the counter.
	 *
	 * The control: without it, a listener that issued a number for every
	 * create would pass every test above.
	 *
	 * @return void
	 */
	public function testASchemaWithoutADeclarationIsUntouched(): void {
		$this->schemaWith(properties: ['title' => ['type' => 'string']]);
		$this->sequences->expects($this->never())->method('reserveNext');

		$object = $this->objectWith(body: ['title' => 'A case']);

		$this->listener->handle(new ObjectCreatingEvent($object));

		$this->assertSame(
			'A case',
			($object->getObject()['title'] ?? null),
			'a schema declaring nothing must leave the body as it was'
		);
		$this->assertArrayNotHasKey(
			'identifier',
			$object->getObject(),
			'nothing may be written where no identifier was declared'
		);

	}//end testASchemaWithoutADeclarationIsUntouched()

	/**
	 * A counter that cannot be read refuses the create rather than issuing none.
	 *
	 * An object created without the number it was declared to carry is a record
	 * somebody will quote in a letter. Swallowing the failure would ship it.
	 *
	 * @return void
	 */
	public function testAnUnavailableCounterRefusesTheCreate(): void {
		$this->schemaWith(properties: ['identifier' => $this->declaredProperty()]);
		$this->sequences->method('reserveNext')->willThrowException(new \RuntimeException('db down'));

		$event = new ObjectCreatingEvent($this->objectWith(body: []));
		$this->listener->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertNotEmpty($event->getErrors());

	}//end testAnUnavailableCounterRefusesTheCreate()

	/**
	 * An update that changes the identifier is refused.
	 *
	 * @return void
	 */
	public function testAnUpdateThatChangesTheIdentifierIsRefused(): void {
		$this->schemaWith(properties: ['identifier' => $this->declaredProperty()]);

		$event = new ObjectUpdatingEvent(
			$this->objectWith(body: ['identifier' => 'Z-2026-00009']),
			$this->objectWith(body: ['identifier' => 'Z-2026-00001'])
		);

		$this->listener->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame(
			GeneratedIdentifierListener::ERROR_CODE,
			($event->getErrors()['code'] ?? null)
		);

	}//end testAnUpdateThatChangesTheIdentifierIsRefused()

	/**
	 * The audited scheme migration may rewrite an issued identifier.
	 *
	 * Only inside the rewrite scope; the same change outside it is refused
	 * by the test above.
	 *
	 * @return void
	 */
	public function testTheSchemeMigrationMayRewriteTheIdentifier(): void {
		$this->schemaWith(properties: ['identifier' => $this->declaredProperty()]);

		$event = new ObjectUpdatingEvent(
			$this->objectWith(body: ['identifier' => 'Z-2026-00009']),
			$this->objectWith(body: ['identifier' => '2026-0009'])
		);

		(new IdentityRewriteScope())->run(fn () => $this->listener->handle($event));

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame([], $event->getErrors());

	}//end testTheSchemeMigrationMayRewriteTheIdentifier()

	/**
	 * An update that leaves the identifier alone is allowed.
	 *
	 * The control for the refusal: without it, a guard that refused every
	 * update would look exactly like a guard that works, and nothing on a
	 * schema with a case number could ever be edited again.
	 *
	 * @return void
	 */
	public function testAnUpdateThatKeepsTheIdentifierIsAllowed(): void {
		$this->schemaWith(properties: ['identifier' => $this->declaredProperty()]);

		$event = new ObjectUpdatingEvent(
			$this->objectWith(body: ['identifier' => 'Z-2026-00001', 'title' => 'New title']),
			$this->objectWith(body: ['identifier' => 'Z-2026-00001', 'title' => 'Old title'])
		);

		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());

	}//end testAnUpdateThatKeepsTheIdentifierIsAllowed()

	/**
	 * An update that omits the identifier is not a renumbering.
	 *
	 * A partial write that never mentioned the number is an ordinary edit.
	 * Refusing it would refuse most of them.
	 *
	 * @return void
	 */
	public function testAPartialUpdateOmittingTheIdentifierIsAllowed(): void {
		$this->schemaWith(properties: ['identifier' => $this->declaredProperty()]);

		$event = new ObjectUpdatingEvent(
			$this->objectWith(body: ['title' => 'New title']),
			$this->objectWith(body: ['identifier' => 'Z-2026-00001', 'title' => 'Old title'])
		);

		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());

	}//end testAPartialUpdateOmittingTheIdentifierIsAllowed()

	/**
	 * An update never burns a number.
	 *
	 * @return void
	 */
	public function testAnUpdateNeverTakesANumber(): void {
		$this->schemaWith(properties: ['identifier' => $this->declaredProperty()]);
		$this->sequences->expects($this->never())->method('reserveNext');

		$this->listener->handle(
			new ObjectUpdatingEvent(
				$this->objectWith(body: ['identifier' => 'Z-2026-00001']),
				$this->objectWith(body: ['identifier' => 'Z-2026-00001'])
			)
		);

	}//end testAnUpdateNeverTakesANumber()

	/**
	 * An object in a given status, carrying a body and a schema.
	 *
	 * @param string|null $status The stored status.
	 * @param array<string, mixed> $body The object's data.
	 *
	 * @return ObjectEntity The object.
	 */
	private function objectIn(?string $status, array $body): ObjectEntity {
		$object = $this->objectWith(body: $body);
		$object->setStatus($status);

		return $object;

	}//end objectIn()

	/**
	 * A draft takes no number: not on its first save, and not on a later one (decision 201).
	 *
	 * @return void
	 */
	public function testADraftTakesNoNumber(): void {
		$this->schemaWith(properties: ['identifier' => $this->declaredProperty()]);
		$this->sequences->expects($this->never())->method('reserveNext');
		$this->sequences->expects($this->never())->method('advanceTo');

		$draft = $this->objectIn(status: 'draft', body: ['title' => 'Half typed']);
		$this->listener->handle(new ObjectCreatingEvent($draft));

		$this->assertArrayNotHasKey('identifier', $draft->getObject());

		$later = $this->objectIn(status: 'draft', body: ['title' => 'Typed a little more']);
		$this->listener->handle(new ObjectUpdatingEvent($later, $draft));

		$this->assertArrayNotHasKey('identifier', $later->getObject());

	}//end testADraftTakesNoNumber()

	/**
	 * The save that leaves draft issues the number, once, and keeps the rest of the body.
	 *
	 * @return void
	 */
	public function testLeavingDraftIssuesTheNumber(): void {
		$this->schemaWith(properties: ['identifier' => $this->declaredProperty()]);
		$this->sequences->expects($this->once())->method('reserveNext')->willReturn(7);

		$draft = $this->objectIn(status: 'draft', body: ['title' => 'A case', 'identifier' => null]);
		$active = $this->objectIn(status: 'active', body: ['title' => 'A case', 'identifier' => null]);
		$event = new ObjectUpdatingEvent($active, $draft);

		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertMatchesRegularExpression(
			'/^Z-\d{4}-00007$/',
			(string)($active->getObject()['identifier'] ?? '')
		);
		$this->assertSame('A case', ($active->getObject()['title'] ?? null));

		// Control: from here on it is an ordinary object. Its next save takes
		// no number, and its number is frozen.
		$issued = $active->getObject()['identifier'];
		$next = $this->objectIn(status: 'active', body: ['title' => 'A case', 'identifier' => 'Z-1999-00001']);
		$refused = new ObjectUpdatingEvent($next, $active);
		$this->listener->handle($refused);

		$this->assertTrue($refused->isPropagationStopped());
		$this->assertSame($issued, ($refused->getErrors()['issued'] ?? null));

	}//end testLeavingDraftIssuesTheNumber()

	/**
	 * A number the draft already carried is kept on leaving draft, and the counter moves past it, as on a create.
	 *
	 * @return void
	 */
	public function testLeavingDraftKeepsASuppliedNumber(): void {
		$this->schemaWith(properties: ['identifier' => $this->declaredProperty()]);
		$this->sequences->expects($this->never())->method('reserveNext');
		$this->sequences->expects($this->once())->method('advanceTo');
		$year = date(format: 'Y');

		$draft = $this->objectIn(status: 'draft', body: ['identifier' => 'Z-' . $year . '-00042']);
		$active = $this->objectIn(status: 'active', body: ['identifier' => 'Z-' . $year . '-00042']);

		$this->listener->handle(new ObjectUpdatingEvent($active, $draft));

		$this->assertSame('Z-' . $year . '-00042', $active->getObject()['identifier']);

	}//end testLeavingDraftKeepsASuppliedNumber()

	/**
	 * When the counter is unavailable, the save that leaves draft is refused, as a create is.
	 *
	 * @return void
	 */
	public function testAnUnavailableCounterRefusesLeavingDraft(): void {
		$this->schemaWith(properties: ['identifier' => $this->declaredProperty()]);
		$this->sequences->method('reserveNext')->willThrowException(new \RuntimeException('counter down'));

		$event = new ObjectUpdatingEvent(
			$this->objectIn(status: 'active', body: ['title' => 'A case']),
			$this->objectIn(status: 'draft', body: ['title' => 'A case'])
		);
		$this->listener->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame('generated-identifier-unavailable', ($event->getErrors()['code'] ?? null));

	}//end testAnUnavailableCounterRefusesLeavingDraft()

	/**
	 * Some other event is not this listener's business.
	 *
	 * @return void
	 */
	public function testAnUnrelatedEventIsIgnored(): void {
		$this->sequences->expects($this->never())->method('reserveNext');
		$this->schemaMapper->expects($this->never())->method('find');

		$this->listener->handle(new Event());

	}//end testAnUnrelatedEventIsIgnored()
}//end class
