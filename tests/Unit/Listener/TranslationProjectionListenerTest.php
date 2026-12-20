<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\BackgroundJob\TranslationProjectionJob;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\Lifecycle\TransitionMove;
use OCA\OpenRegister\Listener\TranslationProjectionListener;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationProjectionInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The listener defers the heavy projection to TranslationProjectionJob for
 * schemas with translatable properties and keeps the cheap paths inline:
 * delete-time purge, the no-translatable-properties prune, and the kill
 * switch.
 */
class TranslationProjectionListenerTest extends TestCase {
	private TranslationProjectionInterface&MockObject $projection;
	private SchemaMapper&MockObject $schemaMapper;
	private ObjectReaderInterface&MockObject $translationHandler;
	private ListenerDeferralService&MockObject $deferral;

	protected function setUp(): void {
		parent::setUp();
		$this->projection = $this->createMock(TranslationProjectionInterface::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->translationHandler = $this->createMock(ObjectReaderInterface::class);
		$this->deferral = $this->createMock(ListenerDeferralService::class);
	}

	private function makeListener(): TranslationProjectionListener {
		return new TranslationProjectionListener(
			projection: $this->projection,
			schemaMapper: $this->schemaMapper,
			objects: $this->translationHandler,
			deferral: $this->deferral,
		);
	}

	private function fixtureObject(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setRegister('test-register');
		$object->setSchema('test-schema');
		return $object;
	}

	public function testTranslatableSchemaDefersInsteadOfProjectingInline(): void {
		$object = $this->fixtureObject();
		$this->schemaMapper->method('find')->willReturn(new Schema());
		$this->translationHandler->method('translatableProperties')->willReturn(['title']);
		$this->deferral->method('isDeferralEnabled')->willReturn(true);

		// The heavy reconciliation must NOT run on the request path.
		$this->projection->expects($this->never())->method('project');
		$this->deferral->expects($this->once())->method('defer')
			->willReturnCallback(
				function (string $jobClass, array $entry, int $chunkSize, ?string $dedupeKey): void {
					$this->assertSame(TranslationProjectionJob::class, $jobClass);
					$this->assertSame('obj-1', $entry['uuid']);
					$this->assertSame('test-register', $entry['register']);
					$this->assertSame('test-schema', $entry['schema']);
					// Repeat saves of one object converge to one projection.
					$this->assertSame('obj-1', $dedupeKey);
				}
			);

		$this->makeListener()->handle(new ObjectCreatedEvent($object));
	}

	public function testUpdatedEventUsesTheNewObject(): void {
		$object = $this->fixtureObject();
		$this->schemaMapper->method('find')->willReturn(new Schema());
		$this->translationHandler->method('translatableProperties')->willReturn(['title']);
		$this->deferral->method('isDeferralEnabled')->willReturn(true);

		$this->deferral->expects($this->once())->method('defer');
		$this->projection->expects($this->never())->method('project');

		$this->makeListener()->handle(new ObjectUpdatedEvent($object, $object));
	}

	/**
	 * @spec openspec/specs/register-i18n/spec.md#scenario-purge-on-deletion
	 */
	public function testDeleteEventPurgesInline(): void {
		$object = $this->fixtureObject();

		// Purge stays synchronous: cheap bounded DELETE and the entity is
		// not re-fetchable once the delete lands.
		$this->projection->expects($this->once())->method('purge')->with($object);
		$this->deferral->expects($this->never())->method('defer');

		$this->makeListener()->handle(new ObjectDeletedEvent($object));
	}

	public function testSchemaWithoutTranslatablePropertiesRunsTheInlinePrune(): void {
		$object = $this->fixtureObject();
		$this->schemaMapper->method('find')->willReturn(new Schema());
		$this->translationHandler->method('translatableProperties')->willReturn([]);
		$this->deferral->method('isDeferralEnabled')->willReturn(true);

		// Parity with pre-deferral behaviour: project() performs only the
		// stale-row prune for schemas without translatable properties.
		$this->projection->expects($this->once())->method('project')->with($object);
		$this->deferral->expects($this->never())->method('defer');

		$this->makeListener()->handle(new ObjectUpdatedEvent($object, $object));
	}

	public function testACreateOnASchemaWithoutTranslatablePropertiesReadsNothing(): void {
		$object = $this->fixtureObject();
		$this->schemaMapper->method('find')->willReturn(new Schema());
		$this->translationHandler->method('translatableProperties')->willReturn([]);
		$this->deferral->method('isDeferralEnabled')->willReturn(true);

		// A new object has no earlier translation row to prune.
		$this->projection->expects($this->never())->method('project');
		$this->deferral->expects($this->never())->method('defer');

		$this->makeListener()->handle(new ObjectCreatedEvent($object));
	}

	public function testKillSwitchProjectsInline(): void {
		$object = $this->fixtureObject();
		$this->deferral->method('isDeferralEnabled')->willReturn(false);

		$this->projection->expects($this->once())->method('project')->with($object);
		$this->deferral->expects($this->never())->method('defer');

		$this->makeListener()->handle(new ObjectCreatedEvent($object));
	}

	public function testUnresolvableSchemaFallsBackToInlineProjection(): void {
		$object = $this->fixtureObject();
		$this->schemaMapper->method('find')->willThrowException(new \RuntimeException('missing'));
		$this->deferral->method('isDeferralEnabled')->willReturn(true);

		// project() re-resolves the schema itself and bails safely.
		$this->projection->expects($this->once())->method('project')->with($object);
		$this->deferral->expects($this->never())->method('defer');

		$this->makeListener()->handle(new ObjectCreatedEvent($object));
	}

	public function testASchemaLessObjectProjectsInlineWithoutASchemaLookup(): void {
		$object = new ObjectEntity();
		$object->setUuid('obj-2');
		$this->deferral->method('isDeferralEnabled')->willReturn(true);

		$this->schemaMapper->expects($this->never())->method('find');
		$this->projection->expects($this->once())->method('project')->with($object);
		$this->deferral->expects($this->never())->method('defer');

		$this->makeListener()->handle(new ObjectCreatedEvent($object));
	}

	/**
	 * On the inline path (deferral switched off) a created object is projected
	 * as it was stored; with deferral on TranslationProjectionJob makes the
	 * same project() call.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-project-on-object-creation
	 *
	 * @return void
	 */
	public function testACreatedObjectIsProjected(): void {
		$object = $this->fixtureObject();
		$this->deferral->method('isDeferralEnabled')->willReturn(false);

		$this->projection->expects($this->once())->method('project')->with($this->identicalTo($object));
		$this->projection->expects($this->never())->method('purge');

		$this->makeListener()->handle(new ObjectCreatedEvent($object));
	}

	/**
	 * An update projects the new state, never the old one.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-re-project-on-update-using-the-new-object-state
	 *
	 * @return void
	 */
	public function testAnUpdateProjectsTheNewStateNotTheOld(): void {
		$old = $this->fixtureObject();
		$new = $this->fixtureObject();
		$new->setVersion('1.0.1');
		$this->deferral->method('isDeferralEnabled')->willReturn(false);

		$this->projection->expects($this->once())->method('project')->with($this->identicalTo($new));
		$this->projection->expects($this->never())->method('purge');

		$this->makeListener()->handle(new ObjectUpdatedEvent($new, $old));
	}

	/**
	 * A lifecycle transition re-projects the transitioned object.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-re-project-on-transition
	 *
	 * @return void
	 */
	public function testATransitionReProjectsTheObject(): void {
		$object = $this->fixtureObject();
		$this->deferral->method('isDeferralEnabled')->willReturn(false);

		$this->projection->expects($this->once())->method('project')->with($this->identicalTo($object));
		$this->projection->expects($this->never())->method('purge');

		$this->makeListener()->handle(
			new ObjectTransitionedEvent(
				object: $object,
				move: new TransitionMove(action: 'close', from: 'open', to: 'closed'),
				scope: new RegisterSchemaRef(register: 'test-register', schema: 'test-schema')
			)
		);
	}

	/**
	 * An event that carries no ObjectEntity neither projects nor purges.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-non-objectentity-payload-is-ignored
	 *
	 * @return void
	 */
	public function testAnotherEventNeitherProjectsNorPurges(): void {
		$this->projection->expects($this->never())->method('project');
		$this->projection->expects($this->never())->method('purge');
		$this->deferral->expects($this->never())->method('defer');

		$this->makeListener()->handle(new \OCP\EventDispatcher\Event());
	}

	/**
	 * A soft-deleted object keeps its projection until the permanent delete.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-events/spec.md
	 */
	public function testASoftDeleteKeepsTheProjection(): void {
		$this->projection->expects($this->never())->method('purge');
		$this->projection->expects($this->never())->method('project');
		$this->deferral->expects($this->never())->method('defer');

		$this->makeListener()->handle((new ObjectDeletedEvent(object: $this->fixtureObject()))->asSoft());
	}
}
