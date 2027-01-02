<?php

/**
 * `object.noteAdded` and `ignoreWritesFrom`: validation, filtering, the writing
 * flow's name on the firing, and the note event reaching the trigger service.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use InvalidArgumentException;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\AddedNote;
use OCA\OpenRegister\Event\ObjectNoteAddedEvent;
use OCA\OpenRegister\Event\ObjectNoteChangedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\CurrentFlowRunInterface;
use OCA\OpenRegister\Listener\FlowTriggerListener;
use OCA\OpenRegister\Kernel\Contracts\Core\DeferredEntryObjectResolverInterface;
use OCA\OpenRegister\Service\Flow\FlowTrigger;
use OCA\OpenRegister\Service\Flow\FlowTriggerFilter;
use OCA\OpenRegister\Service\Flow\FlowTriggerServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowTriggerSlugsInterface;
use OCA\OpenRegister\Service\Flow\FlowFiringOrigin;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerObjectNode;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-trigger-origin/spec.md
 */
final class FlowTriggerOriginTest extends TestCase {

	private const INBOUND = '0b6e3c1a-1111-4b2a-9c1d-000000000001';

	private function node(): TriggerObjectNode {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new TriggerObjectNode($l10n, $this->createMock(IURLGenerator::class));
	}

	private static function config(string $event, array $extra = []): array {
		return ['event' => $event, 'register' => 'zaken', 'schema' => 'zaak'] + $extra;
	}

	private static function graph(array $config): array {
		return ['nodes' => [['id' => 't', 'type' => 'openregister.trigger-object', 'config' => $config]]];
	}

	public function testANoteTriggerWithAVisibilityFilterIsValid(): void {
		$this->node()->validateConfig(self::config('object.noteAdded', ['visibility' => ['public']]));
		$this->node()->validateConfig(self::config('object.updated', ['ignoreWritesFrom' => [self::INBOUND]]));
		$this->addToAssertionCount(2);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function refusedConfigs(): array {
		return [
			'visibility on another event' => [self::config('object.updated', ['visibility' => ['public']])],
			'unknown visibility' => [self::config('object.noteAdded', ['visibility' => ['secret']])],
			'empty ignore list' => [self::config('object.updated', ['ignoreWritesFrom' => []])],
			'ignore list of non-names' => [self::config('object.updated', ['ignoreWritesFrom' => [42]])],
		];
	}

	#[DataProvider('refusedConfigs')]
	public function testAMalformedFilterIsRefused(array $config): void {
		$this->expectException(InvalidArgumentException::class);
		$this->node()->validateConfig($config);
	}

	public function testAWriteByAnIgnoredFlowDoesNotStartTheFlow(): void {
		$graph = self::graph(self::config('object.updated', ['ignoreWritesFrom' => [self::INBOUND]]));
		$filter = new FlowTriggerFilter();

		$this->assertFalse($filter->accepts(graph: $graph, trigger: new FlowTrigger(event: 'object.updated', context: [FlowFiringOrigin::FLOW => self::INBOUND])));
		$this->assertTrue($filter->accepts(graph: $graph, trigger: new FlowTrigger(event: 'object.updated', context: [FlowFiringOrigin::FLOW => 'another-flow'])));
		$this->assertTrue($filter->accepts(graph: $graph, trigger: new FlowTrigger(event: 'object.updated', context: [])));
	}

	public function testTheIgnoreListCombinesWithChangedFields(): void {
		$graph = self::graph(self::config('object.updated', ['ignoreWritesFrom' => [self::INBOUND], 'changedFields' => ['title']]));
		$filter = new FlowTriggerFilter();

		$this->assertTrue($filter->accepts(graph: $graph, trigger: new FlowTrigger(event: 'object.updated', context: ['changedFields' => ['title']])));
		$this->assertFalse($filter->accepts(graph: $graph, trigger: new FlowTrigger(event: 'object.updated', context: ['changedFields' => ['title'], FlowFiringOrigin::FLOW => self::INBOUND])));
	}

	public function testANoteTriggerNarrowsOnVisibility(): void {
		$graph = self::graph(self::config('object.noteAdded', ['visibility' => ['public']]));
		$filter = new FlowTriggerFilter();

		$this->assertTrue($filter->accepts(graph: $graph, trigger: new FlowTrigger(event: 'object.noteAdded', context: ['visibility' => 'public'])));
		$this->assertFalse($filter->accepts(graph: $graph, trigger: new FlowTrigger(event: 'object.noteAdded', context: ['visibility' => 'internal'])));
	}

	public function testTheOriginNamesTheWritingRunAndItsFlow(): void {
		$current = $this->createMock(CurrentFlowRunInterface::class);
		$current->method('currentRunUuid')->willReturn('run-1');
		$run = new FlowRun();
		$run->setFlowId(self::INBOUND);
		$runs = $this->createMock(FlowRunMapperInterface::class);
		$runs->method('findByUuid')->with('run-1')->willReturn($run);

		$this->assertSame(
			[FlowFiringOrigin::RUN => 'run-1', FlowFiringOrigin::FLOW => self::INBOUND],
			(new FlowFiringOrigin($current, $runs))->context()
		);
	}

	public function testOutsideARunThereIsNoOrigin(): void {
		$current = $this->createMock(CurrentFlowRunInterface::class);
		$current->method('currentRunUuid')->willReturn(null);

		$this->assertSame([], (new FlowFiringOrigin($current, $this->createMock(FlowRunMapperInterface::class)))->context());
	}

	public function testAnUnreadableRunNamesOnlyTheRun(): void {
		$current = $this->createMock(CurrentFlowRunInterface::class);
		$current->method('currentRunUuid')->willReturn('run-2');
		$runs = $this->createMock(FlowRunMapperInterface::class);
		$runs->method('findByUuid')->willThrowException(new DoesNotExistException('gone'));

		$this->assertSame([FlowFiringOrigin::RUN => 'run-2'], (new FlowFiringOrigin($current, $runs))->context());
	}

	private static function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setRegister('7');
		$object->setSchema('9');

		return $object;
	}

	/**
	 * A listener whose trigger service records what it was asked to fire.
	 *
	 * @param array<int, array<string, mixed>> $fired Receives each firing.
	 */
	private function listener(array &$fired, ?FlowFiringOrigin $origin): FlowTriggerListener {
		$triggers = $this->createMock(FlowTriggerServiceInterface::class);
		$triggers->method('fire')->willReturnCallback(
			static function (string $event, array $subject = [], ?string $user = null, array $context = []) use (&$fired): int {
				$fired[] = ['event' => $event, 'subject' => $subject, 'context' => $context];
				return 1;
			}
		);
		$slugs = $this->createMock(FlowTriggerSlugsInterface::class);
		$slugs->method('registerSlug')->willReturn('zaken');
		$slugs->method('schemaSlug')->willReturn('zaak');

		return new FlowTriggerListener($triggers, $this->createMock(IUserSession::class), $slugs, $origin);
	}

	/**
	 * A run of the inbound flow writing, with the note objects the resolver can find.
	 *
	 * @param ObjectEntity|null $noteObject What the resolver answers for a note's object.
	 */
	private function origin(?ObjectEntity $noteObject = null): FlowFiringOrigin {
		$current = $this->createMock(CurrentFlowRunInterface::class);
		$current->method('currentRunUuid')->willReturn('run-1');
		$run = new FlowRun();
		$run->setFlowId(self::INBOUND);
		$runs = $this->createMock(FlowRunMapperInterface::class);
		$runs->method('findByUuid')->willReturn($run);
		$objects = $this->createMock(DeferredEntryObjectResolverInterface::class);
		$objects->method('resolve')->willReturn($noteObject);

		return new FlowFiringOrigin($current, $runs, $objects);
	}

	public function testANoteFiresNoteAddedOnItsObject(): void {
		$fired = [];

		$this->listener($fired, $this->origin(noteObject: self::object()))->handle(new ObjectNoteAddedEvent('obj-1', new AddedNote('12', 'public', [], 'Please check the quote'), 'users', 'anna'));

		$this->assertSame([[
			'event' => 'object.noteAdded',
			'subject' => ['uuid' => 'obj-1', 'register' => 'zaken', 'schema' => 'zaak'],
			'context' => [
				'noteId' => '12',
				'actorType' => 'users',
				'actorId' => 'anna',
				'visibility' => 'public',
				'message' => 'Please check the quote',
				FlowFiringOrigin::RUN => 'run-1',
				FlowFiringOrigin::FLOW => self::INBOUND,
			],
		]], $fired);
	}

	/**
	 * An internal note, or one limited to audience groups, starts the flow without its text.
	 *
	 * @param string            $visibility     The note's visibility.
	 * @param array<int,string> $audienceGroups The groups the note is limited to.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-trigger-origin/spec.md#requirement-an-object-trigger-can-start-a-flow-when-a-note-is-added-g-or9
	 */
	#[DataProvider('restrictedNotes')]
	public function testARestrictedNotesTextStaysOutOfTheRunContext(string $visibility, array $audienceGroups): void {
		$fired = [];

		$this->listener($fired, $this->origin(noteObject: self::object()))->handle(new ObjectNoteAddedEvent('obj-1', new AddedNote('12', $visibility, $audienceGroups, 'Salary of the applicant'), 'users', 'anna'));

		$this->assertCount(1, $fired);
		$this->assertSame(
			['noteId' => '12', 'actorType' => 'users', 'actorId' => 'anna', 'visibility' => $visibility],
			array_diff_key($fired[0]['context'], [FlowFiringOrigin::RUN => true, FlowFiringOrigin::FLOW => true])
		);
		$this->assertArrayNotHasKey('message', $fired[0]['context']);
	}

	/**
	 * @return array<string, array{0: string, 1: array<int, string>}>
	 */
	public static function restrictedNotes(): array {
		return [
			'internal' => ['internal', []],
			'internal with an audience' => ['internal', ['hr']],
			'public with an audience' => ['public', ['hr']],
		];
	}

	public function testAnEditedAndADeletedNoteFireTheirTriggersWithTheWritingFlow(): void {
		$fired = [];
		$listener = $this->listener($fired, $this->origin(noteObject: self::object()));

		$listener->handle(new ObjectNoteChangedEvent('obj-1', ['noteId' => '12', 'change' => ObjectNoteChangedEvent::EDITED, 'visibility' => 'internal']));
		$listener->handle(new ObjectNoteChangedEvent('obj-1', ['noteId' => '12', 'change' => ObjectNoteChangedEvent::DELETED, 'visibility' => 'internal']));

		$context = ['noteId' => '12', 'visibility' => 'internal', FlowFiringOrigin::RUN => 'run-1', FlowFiringOrigin::FLOW => self::INBOUND];
		$subject = ['uuid' => 'obj-1', 'register' => 'zaken', 'schema' => 'zaak'];
		$this->assertSame([
			['event' => 'object.noteEdited', 'subject' => $subject, 'context' => $context],
			['event' => 'object.noteDeleted', 'subject' => $subject, 'context' => $context],
		], $fired);
	}

	public function testASyncsOwnNoteEditDoesNotStartTheOutwardFlow(): void {
		$graph = self::graph(self::config('object.noteEdited', ['ignoreWritesFrom' => [self::INBOUND]]));
		$filter = new FlowTriggerFilter();

		$this->assertFalse($filter->accepts(graph: $graph, trigger: new FlowTrigger(event: 'object.noteEdited', context: [FlowFiringOrigin::FLOW => self::INBOUND])));
		$this->assertTrue($filter->accepts(graph: $graph, trigger: new FlowTrigger(event: 'object.noteEdited', context: [])));
	}

	public function testANoteChangeTriggerIsValid(): void {
		$this->node()->validateConfig(self::config('object.noteEdited', ['ignoreWritesFrom' => [self::INBOUND]]));
		$this->node()->validateConfig(self::config('object.noteDeleted'));
		$this->addToAssertionCount(2);
	}

	public function testANoteOnAnObjectThatCannotBeFoundFiresNothing(): void {
		$fired = [];

		$this->listener($fired, $this->origin(noteObject: null))->handle(new ObjectNoteAddedEvent('obj-x', new AddedNote('1', 'internal'), 'users', 'anna'));
		$this->listener($fired, null)->handle(new ObjectNoteAddedEvent('obj-x', new AddedNote('1', 'internal'), 'users', 'anna'));

		$this->assertSame([], $fired);
	}

	public function testAnObjectChangeCarriesTheWritingFlow(): void {
		$fired = [];
		$old   = self::object();
		$new   = self::object();
		$new->setObject(['title' => 'new']);

		$this->listener($fired, $this->origin())->handle(new ObjectUpdatedEvent($new, $old));

		$this->assertSame('object.updated', $fired[0]['event']);
		$this->assertSame(self::INBOUND, $fired[0]['context'][FlowFiringOrigin::FLOW]);
		$this->assertSame(['title'], $fired[0]['context']['changedFields']);
	}

	public function testTheEventCatalogAndTheTriggerNodeKnowNoteAdded(): void {
		$this->assertContains('object.noteAdded', TriggerObjectNode::EVENTS);
	}
}
