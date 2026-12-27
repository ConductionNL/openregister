<?php

/**
 * The read-objects step's form offers the six fields the node reads, the two lookups as selects fed by the register API.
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

use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadForm;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Flow\Nodes\ObjectReadForm
 * @uses   \OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class ObjectReadFormTest extends TestCase {

	/** @return array<int, array<string, mixed>> */
	private function fields(): array {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'nl:' . $text);

		return (new ObjectReadForm(new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class))))->fields();
	}

	public function testTheFormHasTheSixFieldsInOrder(): void {
		$this->assertSame(
			['register', 'schema', 'fanOut', 'limit', 'paged', 'output'],
			array_column($this->fields(), 'key')
		);
	}

	public function testTheFieldTypesFitWhatTheNodeReads(): void {
		$types = array_column($this->fields(), 'type', 'key');

		$this->assertSame(
			['register' => 'select', 'schema' => 'select', 'fanOut' => 'boolean', 'limit' => 'number', 'paged' => 'boolean', 'output' => 'text'],
			$types
		);
	}

	public function testOnlyTheRegisterAndSchemaAreRequiredAndFedByTheApi(): void {
		$fields = array_column($this->fields(), null, 'key');

		$this->assertTrue($fields['register']['required']);
		$this->assertTrue($fields['schema']['required']);
		$this->assertSame('/apps/openregister/api/v1/registers', $fields['register']['optionsFrom']);
		$this->assertSame('/apps/openregister/api/v1/schemas', $fields['schema']['optionsFrom']);
		foreach (['fanOut', 'limit', 'paged', 'output'] as $key) {
			$this->assertArrayNotHasKey('required', $fields[$key], $key . ' is optional');
			$this->assertArrayNotHasKey('optionsFrom', $fields[$key], $key . ' has no lookup');
		}
	}

	public function testEveryLabelAndHelpIsTranslated(): void {
		foreach ($this->fields() as $field) {
			$this->assertStringStartsWith('nl:', $field['label'], $field['key']);
			$this->assertStringStartsWith('nl:', $field['help'], $field['key']);
		}
	}

	public function testTheHelpStatesTheLimitsTheNodeEnforces(): void {
		$fields = array_column($this->fields(), null, 'key');

		$this->assertStringContainsString('Defaults to 100, and is capped at 1000', $fields['limit']['help']);
		$this->assertStringContainsString('Defaults to "objects"', $fields['output']['help']);
	}
}
