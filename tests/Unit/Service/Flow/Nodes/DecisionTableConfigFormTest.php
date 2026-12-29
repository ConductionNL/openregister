<?php

/**
 * Unit tests for the decision-table node's editor form.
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

use OCA\OpenRegister\Service\Dmn\DecisionTableStore;
use OCA\OpenRegister\Service\Flow\Nodes\DecisionTableConfigForm;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * The form lists one field per setting the node reads, in editing order.
 */
class DecisionTableConfigFormTest extends TestCase {

	/**
	 * The fields of the form, with translations passed through.
	 *
	 * @return array<int, array<string, mixed>> The fields.
	 */
	private function fields(): array {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => $text);

		return (new DecisionTableConfigForm($l10n))->fields();
	}//end fields()

	public function testFieldsAreListedInEditingOrder(): void {
		self::assertSame(
			['table', 'tableRef', 'inputMapping', 'outputMapping', 'defaultOutputs', 'resultKey'],
			array_column($this->fields(), 'key')
		);
	}//end testFieldsAreListedInEditingOrder()

	public function testStoredTableIsPickedFromTheDecisionTableRegister(): void {
		$ref = $this->fields()[1];

		self::assertSame('select', $ref['type']);
		self::assertSame('/apps/openregister/api/v1/objects/'.DecisionTableStore::REGISTER.'/'.DecisionTableStore::SCHEMA, $ref['optionsFrom']);
	}//end testStoredTableIsPickedFromTheDecisionTableRegister()

	public function testEveryFieldHasALabelAndHelp(): void {
		foreach ($this->fields() as $field) {
			self::assertNotSame('', $field['label']);
			self::assertNotSame('', $field['help']);
		}
	}//end testEveryFieldHasALabelAndHelp()
}//end class
