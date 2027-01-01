<?php

/**
 * ObjectLinking: the link step's work per item. It creates an object and writes its uuid into the
 * item's relation, or it hands the item's object over through a declared handoff.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-two-built-in-nodes-cover-transitions-and-linked-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\HandoffException;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectHandoffInterface;
use OCA\OpenRegister\Kernel\Contracts\LookupReadInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\Nodes\LinkObjectNode;
use OCA\OpenRegister\Service\Flow\Nodes\LinkPorts;
use OCA\OpenRegister\Service\Flow\Nodes\LinkSubjects;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectLinking;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LinkPorts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LinkSubjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\RelationLink::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectLinking::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Exception\HandoffException::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
final class ObjectLinkingTest extends TestCase {

	private ObjectOperationsInterface&MockObject $objects;

	private ObjectHandoffInterface&MockObject $handoffs;

	/**
	 * Every save, as [data, register, schema, uuid].
	 *
	 * @var array<int, array{0: array, 1: mixed, 2: mixed, 3: ?string}>
	 */
	private array $saves = [];

	/**
	 * The object find() answers for the item's uuid, or null when it is gone.
	 *
	 * @var ObjectEntity|null
	 */
	private ?ObjectEntity $source = null;

	protected function setUp(): void {
		parent::setUp();

		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions()): ObjectEntity {
				$this->saves[] = [$object, $options->target->register, $options->target->schema, $options->uuid];
				return self::entity(uuid: 'new-1', data: ['title' => 'created']);
			}
		);
		$this->objects->method('find')->willReturnCallback(fn () => $this->source);
		$this->handoffs = $this->createMock(ObjectHandoffInterface::class);
	}//end setUp()

	public function testWithoutARelationTheCreatedObjectIsLinkedAndNothingIsWrittenBack(): void {
		$out = $this->linking()->linkEach(items: [self::item()], config: ['register' => 'notes', 'schema' => 'note', 'data' => ['kind' => 'memo']]);

		self::assertSame([[['kind' => 'memo'], 'notes', 'note', null]], $this->saves);
		self::assertSame('new-1', $out[0][FlowItems::JSON]['linked']['id']);
		self::assertSame('req-1', $out[0][FlowItems::JSON]['uuid']);
	}

	public function testAScalarRelationIsReplacedOnTheItemsObject(): void {
		$this->source = self::entity(uuid: 'req-1', data: ['title' => 'Aanvraag', 'note' => 'old-9']);

		$this->linking()->linkEach(items: [self::item()], config: ['register' => 'notes', 'schema' => 'note', 'relation' => ' note ']);

		self::assertCount(2, $this->saves);
		self::assertSame([['id' => 'req-1', 'title' => 'Aanvraag', 'note' => 'new-1'], '3', '7', 'req-1'], $this->saves[1]);
	}

	public function testAListRelationGainsTheUuidOnceAndKeepsItsOrder(): void {
		$this->source = self::entity(uuid: 'req-1', data: ['notes' => ['a', 'new-1', 'b']]);

		$this->linking()->linkEach(items: [self::item()], config: ['register' => 'notes', 'schema' => 'note', 'relation' => 'notes']);

		self::assertSame(['a', 'new-1', 'b'], $this->saves[1][0]['notes']);

		$this->saves  = [];
		$this->source = self::entity(uuid: 'req-1', data: ['notes' => ['a']]);
		$this->linking()->linkEach(items: [self::item()], config: ['register' => 'notes', 'schema' => 'note', 'relation' => 'notes']);

		self::assertSame(['a', 'new-1'], $this->saves[1][0]['notes']);
	}

	public function testAVanishedSourceFailsTheStepBeforeAnyWriteBack(): void {
		$this->source = null;

		try {
			$this->linking()->linkEach(items: [self::item()], config: ['register' => 'notes', 'schema' => 'note', 'relation' => 'note']);
			self::fail('a vanished source did not fail the step');
		} catch (RuntimeException $e) {
			self::assertSame('The object to link to no longer exists.', $e->getMessage());
		}

		self::assertCount(1, $this->saves);
	}

	public function testAHandoffHandsTheItemsObjectOverAndCreatesNothing(): void {
		$this->handoffs->expects(self::once())->method('execute')
			->with('3', '7', 'req-1', 'convert-to-case')
			->willReturn(['case' => 'c-1']);

		$out = $this->linking()->linkEach(items: [self::item()], config: ['handoff' => ' convert-to-case ', 'register' => 'notes', 'schema' => 'note']);

		self::assertSame(['case' => 'c-1'], $out[0][FlowItems::JSON]['linked']);
		self::assertSame([], $this->saves);
	}

	public function testAnUnavailableHandoffProviderIsNamedInTheStepFailure(): void {
		$refusal = new HandoffException(errorCode: HandoffException::PROVIDER_UNAVAILABLE, message: 'No app implements Case.');
		$this->handoffs->method('execute')->willThrowException($refusal);

		try {
			$this->linking()->linkEach(items: [self::item()], config: ['handoff' => 'convert-to-case']);
			self::fail('the refused handoff did not fail the step');
		} catch (RuntimeException $e) {
			self::assertSame(LinkObjectNode::NOT_AVAILABLE.': No app implements Case.', $e->getMessage());
			self::assertSame($refusal, $e->getPrevious());
		}
	}

	public function testAnyOtherHandoffRefusalKeepsItsOwnMessage(): void {
		$this->handoffs->method('execute')->willThrowException(
			new HandoffException(errorCode: HandoffException::NOT_DECLARED, message: 'The schema declares no handoff convert-to-case.')
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The schema declares no handoff convert-to-case.');

		$this->linking()->linkEach(items: [self::item()], config: ['handoff' => 'convert-to-case']);
	}

	public function testEachItemIsLinkedAndKeepsItsBinaryAndItsIndex(): void {
		$second = FlowItems::item(json: ['uuid' => 'req-2', '@self' => ['register' => '3', 'schema' => '7']], binary: ['file' => ['name' => 'a.pdf']]);

		$out = $this->linking()->linkEach(items: [self::item(), $second], config: ['register' => 'notes', 'schema' => 'note']);

		self::assertCount(2, $out);
		self::assertCount(2, $this->saves);
		self::assertSame(['file' => ['name' => 'a.pdf']], $out[1][FlowItems::BINARY]);
		self::assertSame(1, $out[1][FlowItems::PAIRED_ITEM]['item']);
	}

	private function linking(): ObjectLinking {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$lookups = $this->createMock(LookupReadInterface::class);
		$lookups->method('asLookup')->willReturnCallback(fn (callable $operation): mixed => $operation());

		return new ObjectLinking(
			subjects: new LinkSubjects(l10n: $l10n, lookups: $lookups),
			ports: new LinkPorts(objects: $this->objects, handoffs: $this->handoffs)
		);
	}//end linking()

	private static function item(): array {
		return FlowItems::item(json: ['uuid' => 'req-1', '@self' => ['register' => '3', 'schema' => '7']]);
	}//end item()

	private static function entity(string $uuid, array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister('3');
		$object->setSchema('7');
		$object->setObject($data);
		return $object;
	}//end entity()
}//end class
