<?php

/**
 * What every node this app ships actually declares.
 *
 * 🔑 THE ASSIGNMENTS ARE PINNED, NOT SPOT-CHECKED. Twenty-seven nodes each
 * declare a kind and a category, and the interesting failure is not "a method
 * is missing" — the interface catches that — but "somebody changed what a step
 * IS". A `switch` that stops being a `gateway` changes what a BPMN export says
 * about the process, and nothing else in the suite would notice.
 *
 * The table below IS the review the change asked for, made mechanical: a new
 * node fails here until somebody writes down what kind of thing it is, and a
 * changed assignment fails until somebody changes it here too, deliberately.
 *
 * ⚠️ THE NODES ARE BUILT WITHOUT THEIR CONSTRUCTORS. `getKind()` and
 * `getCategory()` return a constant and read no state, so an instance with no
 * dependencies answers exactly as a real one does. Constructing them for real
 * would mean mocking l10n, url generators and mappers for 27 classes to ask
 * each of them one question that cannot depend on any of it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-node-taxonomy/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Every shipped node's declared kind and category.
 *
 * 🔑 `@covers` PER NODE, NOT `@coversNothing`. The first draft used the latter
 * and the coverage guard was right to still refuse the change: a test that
 * attributes no coverage leaves 54 new methods reading as untested, which is
 * indistinguishable from not having written it.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ActionInputsNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\LinkObjectNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\TransitionNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\AwaitSignalNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\CodeNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\DecisionTableNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\EndNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ExplodeNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\FilterNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\FlowStateNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\IterateNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\LockObjectNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\LoopNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\AuditTrailNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\AuditTrailReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\AuditTrailServices::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ExtendInputNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\MapNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\MergeNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectReadNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\PortalTaskNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\RouterNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\SendEmailNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\SendNotificationNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\SendTalkMessageNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\SetFieldsNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\SubFlowNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\SubFlowChildRuns::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\SurveyInviteNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\SwitchNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerManualNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerObjectNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerCalendarNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerScheduleNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\UnlockObjectNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\UserTaskNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\WaitNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LogicNodeBase::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\MessagingNodeBase::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectNodeBase::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerNodeBase::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\HarvestSourceNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\McpClientNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TagObjectNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\WriteFileNode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\AggregateNode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\AntiJoinNode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\CollectNode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\EntityReadNode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\JoinNode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectFollowNode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectNoteNode::class)]
final class FlowNodeDeclaredTaxonomyTest extends TestCase {

	/**
	 * Where the node classes live.
	 *
	 * @var string
	 */
	private const NODE_DIR = __DIR__ . '/../../../../lib/Service/Flow/Nodes';

	/**
	 * What each node declares: class => [kind, category].
	 *
	 * @return array<string, array{0: string, 1: string}> The expected table.
	 */
	private function expected(): array {
		return [
			// Ways in. An `event` is what BPMN calls a start, whatever fires it.
			'TriggerObjectNode' => ['event', 'triggers'],
			'TriggerManualNode' => ['event', 'triggers'],
			'TriggerCalendarNode' => ['event', 'triggers'],
			'TriggerWebhookNode' => ['event', 'triggers'],
			'TriggerScheduleNode' => ['event', 'triggers'],

			// People. `await-signal` is a receiveTask by kind and `human` by
			// category on purpose: it is the machine half of a pair whose other
			// half is "Ask a person".
			'UserTaskNode' => ['userTask', 'human'],
			'PortalTaskNode' => ['userTask', 'human'],
			'ActionInputsNode' => ['scriptTask', 'logic'],
			'TransitionNode' => ['serviceTask', 'objects'],
			'LinkObjectNode' => ['serviceTask', 'objects'],
			'AwaitSignalNode' => ['receiveTask', 'human'],

			// Objects. Calling the register is a serviceTask; that it is OUR
			// register is the category's business, not the kind's.
			'ObjectReadNode' => ['serviceTask', 'objects'],
			'AuditTrailNode' => ['serviceTask', 'objects'],
			'ExtendInputNode' => ['serviceTask', 'objects'],
			'ObjectWriteNode' => ['serviceTask', 'objects'],
			'LockObjectNode' => ['serviceTask', 'objects'],
			'UnlockObjectNode' => ['serviceTask', 'objects'],
			'TagObjectNode' => ['serviceTask', 'objects'],
			'ObjectNoteNode' => ['serviceTask', 'objects'],
			'ObjectFollowNode' => ['serviceTask', 'objects'],
			'WriteFileNode' => ['serviceTask', 'objects'],
			'LoopNode' => ['serviceTask', 'objects'],

			// Integrations. Reading a source is a serviceTask.
			'HarvestSourceNode' => ['serviceTask', 'integrations'],
			'EntityReadNode' => ['serviceTask', 'integrations'],
			'McpClientNode' => ['serviceTask', 'integrations'],

			// Logic. Branches and joins are gateways; reshaping is a scriptTask.
			'SwitchNode' => ['gateway', 'logic'],
			'RouterNode' => ['gateway', 'logic'],
			'MergeNode' => ['gateway', 'logic'],
			'JoinNode' => ['gateway', 'logic'],
			'FilterNode' => ['scriptTask', 'logic'],
			'IterateNode' => ['scriptTask', 'logic'],
			'ExplodeNode' => ['scriptTask', 'logic'],
			'AggregateNode' => ['scriptTask', 'logic'],
			'AntiJoinNode' => ['scriptTask', 'logic'],
			'CollectNode' => ['scriptTask', 'logic'],
			'MapNode' => ['scriptTask', 'logic'],
			'SetFieldsNode' => ['scriptTask', 'logic'],
			'FlowStateNode' => ['scriptTask', 'logic'],
			'CodeNode' => ['scriptTask', 'logic'],
			'WaitNode' => ['event', 'logic'],
			'EndNode' => ['event', 'logic'],
			'SubFlowNode' => ['subProcess', 'logic'],
			'DecisionTableNode' => ['businessRuleTask', 'logic'],

			// Messaging.
			'SendEmailNode' => ['sendTask', 'messaging'],
			'SendNotificationNode' => ['sendTask', 'messaging'],
			'SendTalkMessageNode' => ['sendTask', 'messaging'],
			'SurveyInviteNode' => ['sendTask', 'messaging'],
		];
	}//end expected()

	/**
	 * Every node class this app ships, by short name.
	 *
	 * @return array<int, string> The class short names.
	 */
	private function shippedNodes(): array {
		$names = [];
		foreach ((scandir(self::NODE_DIR) ?: []) as $file) {
			if (str_ends_with($file, 'Node.php') === false) {
				continue;
			}

			$names[] = substr($file, 0, -4);
		}

		sort($names);

		return $names;
	}//end shippedNodes()

	/**
	 * 🔴 EVERY SHIPPED NODE IS IN THE TABLE, AND THE TABLE HAS NOTHING ELSE.
	 *
	 * A new node with no entry fails here rather than shipping as `other`,
	 * which is what an unreviewed node would otherwise become — visible, but
	 * only to whoever opens the palette.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-node-taxonomy/spec.md#scenario-the-gate-refuses-an-undeclared-node-here-and-ignores-one-elsewhere
	 */
	public function testEveryShippedNodeIsAccountedFor(): void {
		$this->assertSame(
			$this->shippedNodes(),
			$this->sorted(array_keys($this->expected())),
			'a node added without an entry here has not been reviewed; one removed leaves a stale row'
		);
	}//end testEveryShippedNodeIsAccountedFor()

	/**
	 * Each node declares exactly what the table says.
	 *
	 * @return void
	 */
	public function testEachNodeDeclaresWhatTheTableSays(): void {
		foreach ($this->expected() as $short => [$kind, $category]) {
			$class = 'OCA\\OpenRegister\\Service\\Flow\\Nodes\\' . $short;
			$this->assertTrue(class_exists($class), $short . ' should exist');

			$node = (new ReflectionClass($class))->newInstanceWithoutConstructor();

			$this->assertInstanceOf(
				IFlowNodeTaxonomy::class,
				$node,
				$short . ' must declare its taxonomy'
			);
			$this->assertSame($kind, $node->getKind(), $short . ' declares the wrong kind');
			$this->assertSame($category, $node->getCategory(), $short . ' declares the wrong category');
		}
	}//end testEachNodeDeclaresWhatTheTableSays()

	/**
	 * Every declared value is in the closed vocabulary.
	 *
	 * A typo would otherwise be served as the node wrote it until the registry
	 * quietly replaced it with the default, which is a fallback nobody reads.
	 *
	 * @return void
	 */
	public function testEveryDeclaredValueIsInItsVocabulary(): void {
		foreach ($this->expected() as $short => [$kind, $category]) {
			$this->assertContains($kind, IFlowNodeTaxonomy::KINDS, $short . ' declares an unknown kind');
			$this->assertContains(
				$category,
				IFlowNodeTaxonomy::CATEGORIES,
				$short . ' declares an unknown category'
			);
		}
	}//end testEveryDeclaredValueIsInItsVocabulary()

	/**
	 * A sorted copy.
	 *
	 * @param array<int, string> $values The values.
	 *
	 * @return array<int, string> Sorted.
	 */
	private function sorted(array $values): array {
		sort($values);

		return $values;
	}//end sorted()
}//end class
