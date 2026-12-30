<?php

/**
 * Unit tests for FlowDryRunWalk: one dry-run walk, its context and the answer built from the engine's log.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\FlowDefinitionBuilder;
use OCA\OpenRegister\Service\Flow\FlowDryRunDocument;
use OCA\OpenRegister\Service\Flow\FlowDryRunLookups;
use OCA\OpenRegister\Service\Flow\FlowDryRunWalk;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\FlowRunWalkServices;
use OCA\OpenRegister\Service\Flow\FlowServiceInterface;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/PreviewStepDispatcherTest.php';

/**
 * Tests for FlowDryRunWalk.
 */
final class FlowDryRunWalkTest extends TestCase {
	private const DOCUMENT = [
		'id' => 'f1',
		'nodes' => [
			['id' => 'check', 'type' => 'set', 'label' => 'Check'],
			['id' => 'tell', 'type' => 'mail', 'label' => 'Tell the controller'],
		],
		'edges' => [
			['id' => 'e1', 'from' => 'check', 'to' => 'tell'],
		],
	];

	private DryRunCountingNode $mail;

	private function walker(?IUserSession $session=null): FlowDryRunWalk {
		$this->mail = new DryRunCountingNode('mail');
		$nodes      = ['mail' => $this->mail, 'set' => new DryRunPureNode('set')];
		$registry   = $this->createMock(originalClassName: FlowNodeRegistry::class);
		$registry->method('get')->willReturnCallback(static fn (string $type): IFlowNode => $nodes[$type]);

		return new FlowDryRunWalk(
			walk: new FlowRunWalkServices(
				engine: new FlowEngine(builder: new FlowDefinitionBuilder(), logger: $this->createMock(originalClassName: LoggerInterface::class)),
				registry: $registry
			),
			lookups: new FlowDryRunLookups(
				flows: $this->createMock(originalClassName: FlowServiceInterface::class),
				locator: $this->createMock(originalClassName: FlowLocator::class),
				objects: $this->createMock(originalClassName: ObjectOperationsInterface::class),
				session: $session
			)
		);
	}

	private static function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('o1');
		$object->setObject(['amount' => 5]);

		return $object;
	}

	public function testReportsEveryStepWithItsLabelAndPreviewAndPerformsNoSideEffect(): void {
		$answer = $this->walker()->walk(flow: new FlowDryRunDocument(document: self::DOCUMENT, pins: []), object: self::object());

		self::assertSame(expected: 'completed', actual: $answer['status']);
		self::assertSame(expected: ['check', 'tell'], actual: array_column($answer['steps'], 'nodeId'));
		self::assertSame(expected: ['Check', 'Tell the controller'], actual: array_column($answer['steps'], 'label'));
		self::assertSame(expected: ['performed' => false, 'summary' => 'Counting mail would run'], actual: $answer['steps'][1]['preview']);
		self::assertSame(expected: 0, actual: $this->mail->runs);
		self::assertArrayNotHasKey(key: 'error', array: $answer);
	}

	public function testAPinnedStepIsNotWalkedAndReportsAsPinned(): void {
		$flow   = new FlowDryRunDocument(document: self::DOCUMENT, pins: ['tell' => [['json' => ['sent' => true]]]]);
		$answer = $this->walker()->walk(flow: $flow, object: self::object());

		self::assertSame(expected: 'pinned', actual: $answer['steps'][1]['status']);
		self::assertNull(actual: $answer['steps'][1]['preview']);
		self::assertSame(expected: 1, actual: $answer['steps'][1]['itemsOut']);
	}

	public function testWalksAsTheSignedInCallerAndWithoutOneWhenNobodyIsSignedIn(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$signedIn  = $this->walker(session: $session)->walk(flow: new FlowDryRunDocument(document: self::DOCUMENT, pins: []), object: self::object());
		$anonymous = $this->walker()->walk(flow: new FlowDryRunDocument(document: self::DOCUMENT, pins: []), object: self::object());

		self::assertSame(expected: 'completed', actual: $signedIn['status']);
		self::assertSame(expected: 'completed', actual: $anonymous['status']);
		self::assertSame(expected: array_column($signedIn['steps'], 'nodeId'), actual: array_column($anonymous['steps'], 'nodeId'));
	}
}//end class
