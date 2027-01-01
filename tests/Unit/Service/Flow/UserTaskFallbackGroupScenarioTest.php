<?php

/**
 * A user-task step whose assignee is read from the case falls back to its
 * declared group when the case names nobody, and only that group may answer.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Exception\TaskAccessDeniedException;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\Nodes\UserTaskConfig;
use OCA\OpenRegister\Service\Flow\Nodes\UserTaskItemPerformers;
use OCA\OpenRegister\Service\Flow\Nodes\UserTaskPerformers;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\Task\TaskAct;
use OCA\OpenRegister\Service\Task\TaskAuthorizationService;
use OCA\OpenRegister\Service\Task\TaskFormReader;
use OCA\OpenRegister\Service\Task\TaskFormSources;
use OCP\App\IAppManager;
use OCP\IGroupManager;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * From the step's configuration to who may answer the task it creates.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\UserTaskItemPerformers::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\UserTaskConfig::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowFieldPath::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemShape::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowItems::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowValueRenderer::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowValueTemplate::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TaskConfigCommon::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\UserTaskPerformers::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Principal\PrincipalReference::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Form\FormDestinationAccessFindings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Form\FormDestinationValidator::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Form\FormFieldValueFindings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Form\FormRequiredFindings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\Authorization\FailClosedGroups::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\Authorization\TaskAssigneeMatch::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\Authorization\TaskVerbAttempt::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskAct::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskAuthorizationService::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskFormReader::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskFormSources::class)]
final class UserTaskFallbackGroupScenarioTest extends TestCase {

	/**
	 * The step's configuration as the run resolves it against one case.
	 *
	 * @param array<string, mixed> $case The case the run reached the step with.
	 *
	 * @return array<string, mixed>
	 */
	private static function resolved(array $case): array {
		return UserTaskItemPerformers::resolve(
			config: [
				'title' => 'Behandel de melding',
				'assignee' => ['type' => 'user', 'id' => '{{ assignee }}'],
				'routingFallback' => ['type' => 'group', 'id' => 'behandelaars'],
			],
			items: [FlowItems::item(json: $case)]
		);
	}//end resolved()

	private function config(): UserTaskConfig {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$forms = new TaskFormReader(
			new TaskFormSources($this->createMock(SchemaMapper::class), $this->createMock(TransitionEngine::class)),
			$this->createMock(IAppManager::class),
			$l10n
		);

		return new UserTaskConfig(l10n: $l10n, forms: $forms);
	}//end config()

	/**
	 * The task the step stores, as its assignee and performer type say.
	 *
	 * @param array<string, mixed> $resolved The resolved configuration.
	 *
	 * @return Task
	 */
	private function task(array $resolved): Task {
		$config = $this->config();
		$task   = new Task();
		$task->setUuid('t-1');
		$task->setState(Task::STATE_ACTIVE);
		$task->setRequester('rita');
		$task->setAssignee($config->assignee(config: $resolved));
		$task->setPerformerType(UserTaskPerformers::kindFor(config: $resolved, performers: $config->performers(config: $resolved)));

		return $task;
	}//end task()

	private function authorization(): TaskAuthorizationService {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);
		$groups->method('groupExists')->willReturn(true);
		$groups->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $group): bool => ($group === 'behandelaars' && in_array($uid, ['sanne', 'joris'], true))
		);

		return new TaskAuthorizationService(groupManager: $groups);
	}//end authorization()

	/**
	 * @spec openspec/specs/flow-user-task-node/spec.md#scenario-a-case-without-a-handler-goes-to-the-declared-group
	 *
	 * @return void
	 */
	public function testACaseWithoutAHandlerGoesToTheDeclaredGroupAndOnlyItsMembersMayAnswer(): void {
		$task = $this->task(resolved: self::resolved(case: ['id' => 'melding-1']));

		$this->assertSame('group:behandelaars', $task->getAssignee());

		$guard = $this->authorization();
		$guard->assertMay(act: new TaskAct(verb: 'complete', actor: 'sanne'), task: $task);
		$guard->assertMay(act: new TaskAct(verb: 'complete', actor: 'joris'), task: $task);

		foreach (['mallory', 'rita'] as $outsider) {
			try {
				$guard->assertMay(act: new TaskAct(verb: 'complete', actor: $outsider), task: $task);
				$this->fail($outsider . ' answered a task assigned to behandelaars');
			} catch (TaskAccessDeniedException $denied) {
				$this->assertStringContainsString('complete', $denied->getMessage());
			}
		}
	}//end testACaseWithoutAHandlerGoesToTheDeclaredGroupAndOnlyItsMembersMayAnswer()

	/**
	 * The control: without the fallback the empty assignee would leave the task
	 * unassigned, and a case that names its handler is not routed to the group.
	 *
	 * @return void
	 */
	public function testACaseWithAHandlerIsNotRoutedToTheGroup(): void {
		$task = $this->task(resolved: self::resolved(case: ['id' => 'melding-2', 'assignee' => 'sanne']));

		$this->assertSame('user:sanne', $task->getAssignee());
	}//end testACaseWithAHandlerIsNotRoutedToTheGroup()
}//end class
