<?php

/**
 * Run constants: kept once in the token, read by every step as an item field.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-run-constants/specs/flow-token/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowDefinitionBuilder;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowNodePreflight;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\FlowRunConstants;
use OCA\OpenRegister\Service\Flow\FlowRunMarkingStore;
use OCA\OpenRegister\Service\Flow\FlowRunStart;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowToken;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Db\FlowRun;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use stdClass;
use UnexpectedValueException;

/**
 * @spec openspec/changes/flow-run-constants/specs/flow-token/spec.md
 */
final class FlowRunConstantsTest extends TestCase {

	/**
	 * A step sees each constant its record lacks, and its own field wins.
	 *
	 * @return void
	 */
	public function testAStepSeesTheConstantsItsRecordLacks(): void {
		$items = (new FlowRunConstants())->view(
			items: [['json' => ['id' => 1]], ['json' => ['id' => 2, 'settings' => 'own']]],
			constants: ['settings' => ['site' => 'x']]
		);

		$this->assertSame(['id' => 1, 'settings' => ['site' => 'x']], $items[0]['json']);
		$this->assertSame(['id' => 2, 'settings' => 'own'], $items[1]['json'], 'the item keeps its own value');
	}//end testAStepSeesTheConstantsItsRecordLacks()

	/**
	 * Only a field holding exactly the constant's value is taken off.
	 *
	 * @return void
	 */
	public function testOnlyAFieldHoldingTheConstantIsTakenOff(): void {
		$items = (new FlowRunConstants())->strip(
			items: [['json' => ['id' => 1, 'settings' => ['site' => 'x']]], ['json' => ['id' => 2, 'settings' => ['site' => 'y']]]],
			constants: ['settings' => ['site' => 'x']]
		);

		$this->assertSame(['id' => 1], $items[0]['json']);
		$this->assertSame(['id' => 2, 'settings' => ['site' => 'y']], $items[1]['json']);
	}//end testOnlyAFieldHoldingTheConstantIsTakenOff()

	/**
	 * A declared field is kept in the token from the first item and taken off every item.
	 *
	 * @return void
	 */
	public function testADeclaredFieldIsKeptInTheTokenOnce(): void {
		$token = new FlowToken(['other' => 1]);
		$items = (new FlowRunConstants())->settle(
			step: ['id' => 'settings', 'type' => 'x.map', 'runConstants' => ['settings']],
			carried: [
				'items' => [['json' => ['id' => 1, 'settings' => ['a' => 1]]], ['json' => ['id' => 2, 'settings' => ['a' => 1]]]],
				'context' => [FlowToken::CONTEXT_KEY => $token],
			]
		);

		$this->assertSame(['settings' => ['a' => 1]], $token->get(FlowRunConstants::KEY));
		$this->assertSame(1, $token->get('other'));
		$this->assertSame([['json' => ['id' => 1]], ['json' => ['id' => 2]]], $items);
	}//end testADeclaredFieldIsKeptInTheTokenOnce()

	/**
	 * A later declaration of the same field replaces the kept value and keeps the others.
	 *
	 * @return void
	 */
	public function testALaterDeclarationReplacesTheValue(): void {
		$token = new FlowToken([FlowRunConstants::KEY => ['settings' => 'old', 'lookup' => 'kept']]);
		(new FlowRunConstants())->settle(
			step: ['runConstants' => ['settings']],
			carried: ['items' => [['json' => ['settings' => 'new']]], 'context' => [FlowToken::CONTEXT_KEY => $token]]
		);

		$this->assertSame(['settings' => 'new', 'lookup' => 'kept'], $token->get(FlowRunConstants::KEY));
	}//end testALaterDeclarationReplacesTheValue()

	/**
	 * Without a token the declared field stays on the items, as before.
	 *
	 * @return void
	 */
	public function testWithoutATokenTheFieldStaysOnTheItems(): void {
		$items = (new FlowRunConstants())->settle(
			step: ['runConstants' => ['settings']],
			carried: ['items' => [['json' => ['settings' => 'x']]], 'context' => []]
		);

		$this->assertSame([['json' => ['settings' => 'x']]], $items);
	}//end testWithoutATokenTheFieldStaysOnTheItems()

	/**
	 * A stored token (a plain array, as a seeded sub-flow holds it) is read too.
	 *
	 * @return void
	 */
	public function testAStoredTokenIsRead(): void {
		$constants = (new FlowRunConstants())->of(context: [FlowToken::CONTEXT_KEY => [FlowRunConstants::KEY => ['a' => 1]]]);

		$this->assertSame(['a' => 1], $constants);
	}//end testAStoredTokenIsRead()

	/**
	 * A declaration that is not a list of field names fails the step and the save.
	 *
	 * @return void
	 */
	public function testAMalformedDeclarationIsRefused(): void {
		$constants = new FlowRunConstants();
		$this->assertNull($constants->problemWith(step: ['type' => 'x.map']));
		$this->assertNull($constants->problemWith(step: ['runConstants' => ['settings']]));
		$this->assertNotNull($constants->problemWith(step: ['runConstants' => 'settings']));
		$this->assertNotNull($constants->problemWith(step: ['runConstants' => ['settings' => true]]));
		$this->assertNotNull($constants->problemWith(step: ['runConstants' => ['']]));

		$registry = $this->createMock(FlowNodeRegistry::class);
		$registry->method('get')->willReturn($this->createMock(IFlowNode::class));
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isEnabledForUser')->willReturn(true);
		$report = (new FlowNodePreflight($registry, $apps, $this->createMock(LoggerInterface::class)))->inspect(
			flow: [
				'name' => 'constants',
				'nodes' => [['id' => 'a', 'type' => 'openregister.route', 'runConstants' => 'settings'], ['id' => 'b']],
				'edges' => [['id' => 'e1', 'from' => 'a', 'to' => 'b']],
			]
		);
		$this->assertContains(FlowNodePreflight::REASON_RUN_CONSTANTS_INVALID, array_column($report['blocking'], 'reason'));

		$this->expectException(UnexpectedValueException::class);
		$constants->settle(step: ['runConstants' => [1]], carried: ['items' => [], 'context' => []]);
	}//end testAMalformedDeclarationIsRefused()

	/**
	 * In a walk, the step after a declaring step reads the constant, and the run's items do not hold it.
	 *
	 * @return void
	 */
	public function testAWalkLaysTheConstantUnderEveryLaterStep(): void {
		$seen = [];
		$dispatcher = new class ($seen) implements FlowStepDispatcher {
			/**
			 * Constructor.
			 *
			 * @param array $seen What each step received, by step id.
			 */
			public function __construct(public array &$seen) {
			}

			/**
			 * Record the items, and let the first step produce the settings.
			 *
			 * @param array $step    The step.
			 * @param array $items   The items.
			 * @param array $context The context.
			 *
			 * @return array The items.
			 */
			public function dispatch(array $step, array $items, array $context): array {
				$this->seen[(string)$step['id']] = $items;
				if ($step['id'] === 'settings') {
					return [['json' => ['settings' => ['site' => 's']]]];
				}

				return $items;
			}
		};

		$token = new FlowToken();
		$flow = [
			'id' => 'f',
			'nodes' => [
				['id' => 'settings', 'type' => 'x.settings', 'runConstants' => ['settings']],
				['id' => 'use', 'type' => 'x.use', 'exit' => true],
			],
			'edges' => [['id' => 'e', 'from' => 'settings', 'to' => 'use']],
		];
		$start = new FlowRunStart(flow: $flow, store: new FlowRunMarkingStore(run: new FlowRun()), subject: new stdClass(), dispatcher: $dispatcher);
		$result = (new FlowEngine(new FlowDefinitionBuilder(), new NullLogger()))->run(start: $start->withContext(context: [FlowToken::CONTEXT_KEY => $token]));

		$this->assertSame(['settings' => ['site' => 's']], $dispatcher->seen['use'][0]['json']);
		$this->assertSame([], $result['items'][0]['json'], 'the run carries the settings once, in its token');
		$this->assertSame(['settings' => ['site' => 's']], $token->get(FlowRunConstants::KEY));
	}//end testAWalkLaysTheConstantUnderEveryLaterStep()
}//end class
