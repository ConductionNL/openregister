<?php

/**
 * The user-task step's config form: field order, required title, and the performer types a registry declares.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.


use OCA\OpenRegister\Service\Flow\Nodes\UserTaskConfigForm;
use OCA\OpenRegister\Service\Flow\Principal\PrincipalResolverRegistry;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * UserTaskConfigForm.
 */
class UserTaskConfigFormTest extends TestCase {

	private function l10n(): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		return $l10n;
	}//end l10n()

	public function testTheFieldsComeInTheOrderTheSpecNamesThem(): void {
		$keys = array_column((new UserTaskConfigForm($this->l10n()))->fields(), 'key');

		$this->assertSame(
			[
				'title', 'description', 'outcomes', 'attachTo', 'assignee', 'candidates', 'prompt',
				'candidateUsers', 'candidateGroups', 'candidateRole', 'routingStrategy', 'routingFallback', 'requiredMandate',
				'priority', 'dueAt', 'expiresAt', 'onTimeout', 'onReject', 'heartbeatMinutes',
				'outcomeKey', 'failOnReject', 'failOnWithdraw', 'advance',
				'formKind', 'formSchema', 'formAction', 'formFields', 'formId', 'formRequireChecklist',
			],
			$keys
		);
	}//end testTheFieldsComeInTheOrderTheSpecNamesThem()

	public function testOnlyTheTitleIsRequired(): void {
		$required = array_column(
			array_filter((new UserTaskConfigForm($this->l10n()))->fields(), static fn (array $f): bool => ($f['required'] ?? false) === true),
			'key'
		);

		$this->assertSame(['title'], $required);
	}//end testOnlyTheTitleIsRequired()

	public function testEveryPrincipalFieldCarriesTheRegistrysTypes(): void {
		$registry = $this->createMock(PrincipalResolverRegistry::class);
		$registry->method('types')->willReturn(['user', 'group', 'role']);

		$fields = (new UserTaskConfigForm($this->l10n(), $registry))->fields();
		$principal = array_values(array_filter($fields, static fn (array $f): bool => $f['type'] === 'principal'));

		$this->assertSame(
			['assignee', 'candidates', 'candidateUsers', 'candidateGroups', 'candidateRole', 'routingFallback'],
			array_column($principal, 'key')
		);
		foreach ($principal as $field) {
			$this->assertSame(['user', 'group', 'role'], $field['principalTypes']);
		}
	}//end testEveryPrincipalFieldCarriesTheRegistrysTypes()

	/**
	 * Scenario "The catalog serves the node with typed performer fields": no performer field is plain text.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#scenario-the-catalog-serves-the-node-with-typed-performer-fields
	 *
	 * @return void
	 */
	public function testNoPerformerFieldIsPlainText(): void {
		$byKey = [];
		foreach ((new UserTaskConfigForm(l10n: $this->l10n()))->fields() as $field) {
			$byKey[$field['key']] = $field['type'];
		}

		$this->assertSame(expected: 'principal', actual: $byKey['assignee']);
		$this->assertSame(expected: 'principal', actual: $byKey['candidates']);
		foreach (['assignee', 'candidates', 'candidateUsers', 'candidateGroups', 'candidateRole', 'routingFallback'] as $performer) {
			$this->assertNotSame(expected: 'text', actual: $byKey[$performer], message: $performer);
		}
	}//end testNoPerformerFieldIsPlainText()

	public function testWithoutARegistryNoFieldDeclaresTypes(): void {
		foreach ((new UserTaskConfigForm($this->l10n()))->fields() as $field) {
			$this->assertArrayNotHasKey('principalTypes', $field);
		}
	}//end testWithoutARegistryNoFieldDeclaresTypes()
}//end class
