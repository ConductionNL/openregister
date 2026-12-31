<?php

/**
 * The author's pins on a flow's draft: one map of step id to items, refused
 * whole when malformed, and never in the document a live run walks.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-pins/spec.md#requirement-an-author-keeps-pinned-step-output-on-the-draft-req-pin-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowTriggerMapper;
use OCA\OpenRegister\Db\FlowVersionMapper;
use OCA\OpenRegister\Service\Flow\FlowDraftPins;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowLocatorStores;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * Tests for FlowDraftPins.
 */
class FlowDraftPinsTest extends TestCase {
	private const NODES = [['id' => 'fetch', 'type' => 'http'], ['id' => 'tell', 'type' => 'mail']];

	public function testARecordOrAListIsStoredAsTheEngineItemList(): void {
		$stored = (new FlowDraftPins())->normalise(pins: ['fetch' => ['status' => 200], 'tell' => [['json' => ['sent' => true]]]], nodes: self::NODES);

		self::assertSame(['status' => 200], $stored['fetch'][0]['json']);
		self::assertSame(['sent' => true], $stored['tell'][0]['json']);
		self::assertCount(1, $stored['tell']);
	}

	public function testAnEmptyMapOrNullClearsEveryPin(): void {
		self::assertNull((new FlowDraftPins())->normalise(pins: [], nodes: self::NODES));
		self::assertNull((new FlowDraftPins())->normalise(pins: null, nodes: self::NODES));
		self::assertNull((new FlowDraftPins())->normalise(pins: '', nodes: self::NODES));
	}

	public function testAPinOnAStepTheFlowDoesNotHaveIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The flow has no step "ghost" to pin.');

		(new FlowDraftPins())->normalise(pins: ['fetch' => [], 'ghost' => []], nodes: self::NODES);
	}

	public function testAPinWhoseOutputIsNoListOrRecordIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The pinned output of step "tell" must be a list of items or a record.');

		(new FlowDraftPins())->normalise(pins: ['fetch' => [], 'tell' => 'sent', 'ghost' => []], nodes: self::NODES);
	}

	public function testAnUnknownStepIsRefusedBeforeItsOutputIsRead(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The flow has no step "ghost" to pin.');

		(new FlowDraftPins())->normalise(pins: ['ghost' => 'not items'], nodes: self::NODES);
	}

	public function testAListInPlaceOfAMapIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		(new FlowDraftPins())->normalise(pins: [['json' => []]], nodes: self::NODES);
	}

	public function testAScalarPinIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		(new FlowDraftPins())->normalise(pins: ['fetch' => 'yes'], nodes: self::NODES);
	}

	public function testAMapOverTheSizeLimitIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		(new FlowDraftPins())->normalise(pins: ['fetch' => ['blob' => str_repeat('x', FlowDraftPins::MAX_BYTES)]], nodes: self::NODES);
	}

	/**
	 * The flow document a live run walks carries no pins, so the draft's pins never skip a step there.
	 *
	 * @spec openspec/specs/flow-pins/spec.md#scenario-a-live-run-never-reads-the-drafts-pins
	 *
	 * @return void
	 */
	public function testTheDocumentALiveRunWalksCarriesNoPins(): void {
		$flow = new Flow();
		$flow->setUuid('f1');
		$flow->setNodes(self::NODES);
		$flow->setPins(['fetch' => [['json' => ['status' => 200]]]]);
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findByUuid')->willReturn($flow);

		$locator = new FlowLocator(
			new FlowLocatorStores($mapper, $this->createMock(FlowTriggerMapper::class), $this->createMock(FlowVersionMapper::class)),
			$this->createMock(ContainerInterface::class),
			new NullLogger()
		);

		$document = $locator->resolveFlow(flowId: 'f1');
		self::assertIsArray($document);
		self::assertArrayNotHasKey('pins', $document);
	}

	public function testTheFlowSerialisesItsPins(): void {
		$flow = new Flow();
		$flow->setPins(['fetch' => [['json' => ['status' => 200]]]]);

		self::assertSame(['fetch' => [['json' => ['status' => 200]]]], $flow->jsonSerialize()['pins']);
		self::assertSame([], (new Flow())->jsonSerialize()['pins']);
	}
}
