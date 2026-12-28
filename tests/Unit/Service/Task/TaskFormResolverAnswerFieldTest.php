<?php

/**
 * A task form field declared as an answer is described as one: kept on the
 * task, not written to the subject.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-task-forms/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Kernel\Contracts\Integrations\LinkedFormsInterface;
use OCA\OpenRegister\Service\Flow\FlowPublishedGraph;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\Task\TaskFormReader;
use OCA\OpenRegister\Service\Task\TaskFormResolver;
use OCA\OpenRegister\Service\Task\TaskFormResolverServices;
use OCA\OpenRegister\Service\Task\TaskFormSources;
use OCP\App\IAppManager;
use OCP\IL10N;
use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Form\FormDestinationAccessFindings;
use OCA\OpenRegister\Service\Form\FormDestinationValidator;
use OCA\OpenRegister\Service\Form\FormFieldValueFindings;
use OCA\OpenRegister\Service\Form\FormRequiredFindings;
use OCA\OpenRegister\Service\Task\TaskForm;
use OCA\OpenRegister\Service\Task\TaskFormFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TaskFormResolver::class)]
#[UsesClass(TaskFormSources::class)]
#[UsesClass(TaskFormResolverServices::class)]
#[UsesClass(TaskFormReader::class)]
#[UsesClass(TaskFormFields::class)]
#[UsesClass(TaskForm::class)]
#[UsesClass(FormRequiredFindings::class)]
#[UsesClass(FormFieldValueFindings::class)]
#[UsesClass(FormDestinationValidator::class)]
#[UsesClass(FormDestinationAccessFindings::class)]
#[UsesClass(ListQuery::class)]
#[UsesClass(Task::class)]
#[UsesClass(Schema::class)]
#[UsesClass(FlowSelection::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class TaskFormResolverAnswerFieldTest extends TestCase {

	public function testAnAnswerFieldIsDescribedAsAnAnswer(): void {
		$schema = new Schema();
		$schema->setId(5);
		$schema->setSlug('case');
		$schema->setTitle('Case');
		$schema->setProperties(['reason' => ['type' => 'string'], 'verdict' => ['type' => 'string']]);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn($schema);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$resolver = new TaskFormResolver(
			services: new TaskFormResolverServices(
				runs: $this->createMock(FlowRunMapper::class),
				flows: $this->createMock(FlowMapper::class),
				published: $this->createMock(FlowPublishedGraph::class),
				formLinks: $this->createMock(originalClassName: LinkedFormsInterface::class)
			),
			reader: new TaskFormReader(
				sources: new TaskFormSources(schemas: $schemas, engine: $this->createMock(TransitionEngine::class)),
				apps: $this->createMock(IAppManager::class),
				l10n: $l10n
			),
			l10n: $l10n
		);

		$task = new Task();
		$task->setUuid('t-1');
		$task->setObjectUuid('obj-1');
		$task->setMetadata(
			[
				'form' => [
					'kind' => 'fields',
					'schema' => 'case',
					'fields' => [['field' => 'reason', 'required' => true], ['field' => 'verdict', 'required' => false, 'answer' => true]],
				],
			]
		);

		$fields = $resolver->describe(task: $task)['form']['fields'];

		$this->assertArrayNotHasKey('answer', $fields[0]);
		$this->assertTrue($fields[1]['answer']);
	}//end testAnAnswerFieldIsDescribedAsAnAnswer()
}//end class
