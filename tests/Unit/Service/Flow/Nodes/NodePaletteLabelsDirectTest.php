<?php

/**
 * Every flow step names itself in the editor's palette: label, help text, icon.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\ActionInputsNode;
use OCA\OpenRegister\Service\Flow\Nodes\AuditTrailNode;
use OCA\OpenRegister\Service\Flow\Nodes\DecisionTableNode;
use OCA\OpenRegister\Service\Flow\Nodes\ExtendInputNode;
use OCA\OpenRegister\Service\Flow\Nodes\FilterNode;
use OCA\OpenRegister\Service\Flow\Nodes\FlowStateNode;
use OCA\OpenRegister\Service\Flow\Nodes\HarvestSourceNode;
use OCA\OpenRegister\Service\Flow\Nodes\IterateNode;
use OCA\OpenRegister\Service\Flow\Nodes\LinkObjectNode;
use OCA\OpenRegister\Service\Flow\Nodes\LockObjectNode;
use OCA\OpenRegister\Service\Flow\Nodes\MapNode;
use OCA\OpenRegister\Service\Flow\Nodes\MergeNode;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadNode;
use OCA\OpenRegister\Service\Flow\Nodes\RouterNode;
use OCA\OpenRegister\Service\Flow\Nodes\SendEmailNode;
use OCA\OpenRegister\Service\Flow\Nodes\SendNotificationNode;
use OCA\OpenRegister\Service\Flow\Nodes\SendTalkMessageNode;
use OCA\OpenRegister\Service\Flow\Nodes\SetFieldsNode;
use OCA\OpenRegister\Service\Flow\Nodes\SubFlowNode;
use OCA\OpenRegister\Service\Flow\Nodes\SurveyInviteNode;
use OCA\OpenRegister\Service\Flow\Nodes\SwitchNode;
use OCA\OpenRegister\Service\Flow\Nodes\TagObjectNode;
use OCA\OpenRegister\Service\Flow\Nodes\TransitionNode;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerCalendarNode;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerManualNode;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerObjectNode;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerScheduleNode;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode;
use OCA\OpenRegister\Service\Flow\Nodes\UnlockObjectNode;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileNode;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * Calls getDisplayName(), getDescription() and getIcon() of each flow node by
 * name: the palette shows these three, and a node whose label goes through
 * the wrong text, is left untranslated or points at an icon the server does
 * not ship is missing from (or wrong in) the flow editor.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
class NodePaletteLabelsDirectTest extends TestCase {

	/**
	 * The texts that went through the translator, in order.
	 *
	 * @var string[]
	 */
	private array $translated = [];

	/**
	 * Each node with its expected palette label, help text and icon (app, image).
	 *
	 * @return array<string, array{0: class-string, 1: string, 2: string, 3: string, 4: string}>
	 */
	public static function nodes(): array {
		return [
			'ActionInputsNode' => [
				ActionInputsNode::class,
				'Action inputs',
				'Make the inputs the action was run with readable as {{inputs.name}}.',
				'core',
				'actions/rename.svg',
			],
			'AuditTrailNode' => [
				AuditTrailNode::class,
				'Read audit trail',
				'Put the audit trail of an object, or one entry of it, on the item.',
				'core',
				'actions/history.svg',
			],
			'DecisionTableNode' => [
				DecisionTableNode::class,
				'Evaluate a decision table',
				'Apply a table of rules to each item and write the outcome onto it.',
				'core',
				'actions/checkmark.svg',
			],
			'ExtendInputNode' => [
				ExtendInputNode::class,
				'Extend references',
				'Replace the object references in chosen fields of the item with the objects they name.',
				'core',
				'actions/external.svg',
			],
			'FilterNode' => [
				FilterNode::class,
				'Filter',
				'Keep only the items matching a condition.',
				'core',
				'actions/filter.svg',
			],
			'FlowStateNode' => [
				FlowStateNode::class,
				'Flow state',
				'Remember something between runs of this flow — a counter, a cursor, or a table of slots.',
				'core',
				'actions/history.svg',
			],
			'HarvestSourceNode' => [
				HarvestSourceNode::class,
				'Harvest a source',
				'Read a source and bring its records into the register, with its mapping, conflict and delete settings.',
				'core',
				'actions/download.svg',
			],
			'IterateNode' => [
				IterateNode::class,
				'Repeat until done',
				'Run a chain of steps once per batch, until the source runs out.',
				'core',
				'actions/history.svg',
			],
			'LinkObjectNode' => [
				LinkObjectNode::class,
				'Create or link an object',
				'Create a related object and link it, or hand the object over to another app.',
				'core',
				'actions/public.svg',
			],
			'LockObjectNode' => [
				LockObjectNode::class,
				'Lock an object',
				'Hold an object for this run so nobody else can change it. If another run holds it, this step waits and tries again.',
				'openregister',
				'lock.svg',
			],
			'MapNode' => [
				MapNode::class,
				'Map',
				'Reshape each item through a stored mapping.',
				'core',
				'actions/rename.svg',
			],
			'MergeNode' => [
				MergeNode::class,
				'Merge',
				'Combine the items arriving from several branches into one list.',
				'core',
				'actions/menu.svg',
			],
			'ObjectReadNode' => [
				ObjectReadNode::class,
				'Read objects',
				'Find objects in a register and put them on the item.',
				'core',
				'actions/search.svg',
			],
			'RouterNode' => [
				RouterNode::class,
				'Route items',
				'Send each item down a different branch, chosen per item by a rule.',
				'core',
				'actions/arrow-right.svg',
			],
			'SendEmailNode' => [
				SendEmailNode::class,
				'Send an email',
				'Send an email to people, at this point in the flow.',
				'core',
				'actions/mail.svg',
			],
			'SendNotificationNode' => [
				SendNotificationNode::class,
				'Send a notification',
				'Send an in-app notification to people, at this point in the flow.',
				'core',
				'actions/sound.svg',
			],
			'SendTalkMessageNode' => [
				SendTalkMessageNode::class,
				'Send a Talk message',
				'Post a chat message to a Talk conversation, as the user this flow runs as.',
				'core',
				'actions/comment.svg',
			],
			'SetFieldsNode' => [
				SetFieldsNode::class,
				'Edit fields',
				'Set, rename or remove fields on every item passing through.',
				'core',
				'actions/rename.svg',
			],
			'SubFlowNode' => [
				SubFlowNode::class,
				'Run a flow',
				'Run another flow as a step — wait for its result, or start it and carry on.',
				'core',
				'actions/external.svg',
			],
			'SurveyInviteNode' => [
				SurveyInviteNode::class,
				'Invite to a survey',
				'Invite someone to answer a survey about the object, optionally after a delay. A person asked too '
				.'often is recorded as blocked instead.',
				'core',
				'actions/mail.svg',
			],
			'SwitchNode' => [
				SwitchNode::class,
				'Switch',
				'Send the flow down one of several branches, chosen by the condition on each.',
				'core',
				'actions/caret.svg',
			],
			'TagObjectNode' => [
				TagObjectNode::class,
				'Tag an object',
				'Put a tag on the object, or take it off. A tag can carry a colour.',
				'openregister',
				'tag.svg',
			],
			'TransitionNode' => [
				TransitionNode::class,
				'Lifecycle transition',
				'Move the object to its next status through a declared lifecycle transition.',
				'core',
				'actions/confirm.svg',
			],
			'TriggerCalendarNode' => [
				TriggerCalendarNode::class,
				'At a date on a record',
				'Start the flow at a date on each record plus an offset, such as thirty days before a contract ends. '
				.'The record is the run\'s subject.',
				'core',
				'places/calendar.svg',
			],
			'TriggerManualNode' => [
				TriggerManualNode::class,
				'When someone runs it',
				'Start the flow on demand. Says "a person starts this" out loud, which a flow with no trigger at all cannot.',
				'core',
				'actions/play.svg',
			],
			'TriggerObjectNode' => [
				TriggerObjectNode::class,
				'When an object changes',
				'Start the flow when one kind of object is created, updated or deleted. One event, one register, one '
				.'schema — use a mapping node to normalise other shapes.',
				'core',
				'actions/play.svg',
			],
			'TriggerScheduleNode' => [
				TriggerScheduleNode::class,
				'On a schedule',
				'Start the flow on a cron schedule. The run begins with no object — the first node has to fetch what it works on.',
				'core',
				'actions/history.svg',
			],
			'TriggerWebhookNode' => [
				TriggerWebhookNode::class,
				'When another system calls',
				'Start the flow when another system posts a signed call to the flow\'s own address. The call\'s JSON '
				.'body is the run\'s input.',
				'core',
				'actions/share.svg',
			],
			'UnlockObjectNode' => [
				UnlockObjectNode::class,
				'Unlock an object',
				'Release an object this run is holding, so others can change it again. The run releases its locks '
				.'when it ends anyway; this frees them sooner.',
				'openregister',
				'unlock.svg',
			],
			'WriteFileNode' => [
				WriteFileNode::class,
				'Write a file',
				'Save content from the item as a file on the object. A file with the same name is replaced.',
				'core',
				'filetypes/text.svg',
			],
		];
	}//end nodes()

	/**
	 * The label, help text and icon come from the translator and the URL generator.
	 *
	 * @param class-string $class       The node class.
	 * @param string       $displayName The palette label.
	 * @param string       $description The palette help text.
	 * @param string       $iconApp     The app whose image the icon is.
	 * @param string       $iconImage   The image path within that app.
	 *
	 * @return void
	 */
	#[DataProvider('nodes')]
	public function testThePaletteShowsTheNodesOwnTranslatedLabelHelpAndIcon(
		string $class,
		string $displayName,
		string $description,
		string $iconApp,
		string $iconImage,
	): void {
		$node = $this->build(class: $class);

		$this->assertSame(expected: '['.$displayName.']', actual: $node->getDisplayName());
		$this->assertSame(expected: '['.$description.']', actual: $node->getDescription());
		$this->assertSame(expected: '/img/'.$iconApp.'/'.$iconImage, actual: $node->getIcon());
		$this->assertSame(expected: [$displayName, $description], actual: $this->translated);
	}//end testThePaletteShowsTheNodesOwnTranslatedLabelHelpAndIcon()

	/**
	 * Construct a node with a recording translator, a URL generator and a
	 * double for every other collaborator.
	 *
	 * @param class-string $class The node class.
	 *
	 * @return object
	 */
	private function build(string $class): object {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			function (string $text, array|string $parameters = []): string {
				$this->translated[] = $text;
				return '['.$text.']';
			}
		);
		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->method('imagePath')->willReturnCallback(
			static fn (string $app, string $image): string => '/img/'.$app.'/'.$image
		);

		return $this->construct(reflection: new ReflectionClass($class), l10n: $l10n, urls: $urls);
	}//end build()

	/**
	 * Construct a class through its constructor, every parameter filled by argumentFor().
	 *
	 * @param ReflectionClass $reflection The class.
	 * @param IL10N           $l10n       The recording translator.
	 * @param IURLGenerator   $urls       The URL generator.
	 *
	 * @return object
	 */
	private function construct(ReflectionClass $reflection, IL10N $l10n, IURLGenerator $urls): object {
		$arguments = [];
		foreach (($reflection->getConstructor()?->getParameters() ?? []) as $parameter) {
			$arguments[$parameter->getName()] = $this->argumentFor(parameter: $parameter, l10n: $l10n, urls: $urls);
		}

		return $reflection->newInstanceArgs($arguments);
	}//end construct()

	/**
	 * The value one constructor parameter receives.
	 *
	 * @param ReflectionParameter $parameter The parameter.
	 * @param IL10N               $l10n      The recording translator.
	 * @param IURLGenerator       $urls      The URL generator.
	 *
	 * @return mixed
	 */
	private function argumentFor(ReflectionParameter $parameter, IL10N $l10n, IURLGenerator $urls): mixed {
		$type = $parameter->getType();
		if ($type instanceof ReflectionNamedType === false || $type->isBuiltin() === true) {
			if ($parameter->isDefaultValueAvailable() === true) {
				return $parameter->getDefaultValue();
			}

			return null;
		}

		$name = $type->getName();
		if ($name === IL10N::class) {
			return $l10n;
		}

		if ($name === IURLGenerator::class) {
			return $urls;
		}

		if ($name === FlowNodePresentation::class) {
			return new FlowNodePresentation(l10n: $l10n, urls: $urls);
		}

		if ($parameter->isDefaultValueAvailable() === true) {
			return $parameter->getDefaultValue();
		}

		$target = new ReflectionClass($name);
		if ($target->isFinal() === true) {
			return $this->construct(reflection: $target, l10n: $l10n, urls: $urls);
		}

		return $this->createMock(originalClassName: $name);
	}//end argumentFor()
}//end class
