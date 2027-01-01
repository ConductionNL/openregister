<?php

/**
 * Direct tests for DecisionTableConfigFields: the form fields of the decision-table node.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Dmn\DecisionTableStore;
use OCA\OpenRegister\Service\Flow\Nodes\DecisionTableConfigFields;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\DecisionTableConfigFields::class)]
final class DecisionTableConfigFieldsTest extends TestCase {

	/**
	 * The fields, over a localiser that returns its source text.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function fields(): array {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return (new DecisionTableConfigFields(l10n: $l10n))->all();
	}//end fields()

	/**
	 * The form offers the six fields in order, each with a key, a label, a type and a help text.
	 *
	 * @return void
	 */
	public function testTheFormOffersTheSixFieldsInOrder(): void {
		$fields = $this->fields();

		$this->assertSame(['table', 'tableRef', 'inputMapping', 'outputMapping', 'defaultOutputs', 'resultKey'], array_column($fields, 'key'));
		foreach ($fields as $field) {
			$this->assertNotSame('', (string)$field['label']);
			$this->assertNotSame('', (string)$field['type']);
			$this->assertNotSame('', (string)$field['help']);
		}
	}//end testTheFormOffersTheSixFieldsInOrder()

	/**
	 * The stored-table field is a select fed from the decision-tables register and schema.
	 *
	 * @return void
	 */
	public function testTheStoredTableFieldPointsAtTheDecisionTablesRegister(): void {
		$ref = $this->fields()[1];

		$this->assertSame('select', $ref['type']);
		$this->assertSame('/apps/openregister/api/v1/objects/'.DecisionTableStore::REGISTER.'/'.DecisionTableStore::SCHEMA, $ref['optionsFrom']);
	}//end testTheStoredTableFieldPointsAtTheDecisionTablesRegister()

	/**
	 * The labels and help texts go through the localiser.
	 *
	 * @return void
	 */
	public function testTextsAreTranslated(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->expects($this->atLeast(12))->method('t')->willReturnCallback(static fn (string $text): string => '['.$text.']');

		$fields = (new DecisionTableConfigFields(l10n: $l10n))->all();

		$this->assertSame('[Decision table]', $fields[0]['label']);
		$this->assertStringStartsWith('[', (string)$fields[5]['help']);
	}//end testTextsAreTranslated()
}//end class
