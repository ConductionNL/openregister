<?php

/**
 * PortalTaskForm: the fields a portal-task step is edited through, in order, typed and translated.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\Nodes\PortalTaskForm;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * The form a portal-task step is edited through.
 *
 * @spec openspec/specs/flow-portal-task/spec.md#requirement-a-portal-task-step-creates-one-external-task-and-suspends-the-run
 */
class PortalTaskFormTest extends TestCase {

	/**
	 * The fields, in form order.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function fields(): array {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'T:' . $text);

		return (new PortalTaskForm($l10n))->fields();
	}

	public function testTheFieldsComeInTheOrderTheEditorDrawsThem(): void {
		$this->assertSame(
			[
				'title', 'description', 'partyRole', 'uploadRequired', 'uploadMaxFiles', 'uploadAcceptedTypes', 'uploadMaxSizeMb',
				'dueAt', 'expiresAt', 'onTimeout', 'onReject', 'heartbeatMinutes', 'outcomeKey', 'reasonField', 'advance',
			],
			array_column($this->fields(), 'key')
		);
	}

	public function testOnlyTheTitleIsRequired(): void {
		$required = array_filter($this->fields(), static fn (array $field): bool => ($field['required'] ?? false) === true);

		$this->assertSame(['title'], array_column($required, 'key'));
	}

	public function testEachFieldHasItsInputType(): void {
		$this->assertSame(
			[
				'title' => 'text', 'description' => 'textarea', 'partyRole' => 'text', 'uploadRequired' => 'boolean',
				'uploadMaxFiles' => 'number', 'uploadAcceptedTypes' => 'text', 'uploadMaxSizeMb' => 'number',
				'dueAt' => 'text', 'expiresAt' => 'text', 'onTimeout' => 'text', 'onReject' => 'text',
				'heartbeatMinutes' => 'number', 'outcomeKey' => 'text', 'reasonField' => 'text', 'advance' => 'text',
			],
			array_column($this->fields(), 'type', 'key')
		);
	}

	public function testEveryFieldCarriesOnlyKeyLabelTypeHelpAndRequired(): void {
		foreach ($this->fields() as $field) {
			$expected = ['key', 'label', 'type', 'help'];
			if ($field['key'] === 'title') {
				$expected[] = 'required';
			}
			$this->assertSame($expected, array_keys($field), $field['key']);
		}
	}

	public function testLabelsAndHelpAreTranslated(): void {
		$fields = array_column($this->fields(), null, 'key');

		$this->assertSame('T:What is being asked', $fields['title']['label']);
		$this->assertSame('T:Party role on the case', $fields['partyRole']['label']);
		$this->assertSame('T:Accepted file types', $fields['uploadAcceptedTypes']['label']);
		$this->assertSame('T:Maximum file size (MB)', $fields['uploadMaxSizeMb']['label']);
		$this->assertSame('T:On timeout', $fields['onTimeout']['label']);
		$this->assertSame('T:Field carrying the reason to ask again', $fields['reasonField']['label']);
		$this->assertSame('T:Continue after the answer', $fields['advance']['label']);
		foreach ($fields as $field) {
			$this->assertStringStartsWith('T:', $field['label']);
			$this->assertStringStartsWith('T:', $field['help']);
		}
	}

	public function testTheTimeoutHelpIsThePortalTasksOwn(): void {
		$fields = array_column($this->fields(), null, 'key');

		$this->assertStringContainsString('when the ask expires', $fields['onTimeout']['help']);
		$this->assertStringContainsString('Defaults to "portalTask"', $fields['outcomeKey']['help']);
	}
}
