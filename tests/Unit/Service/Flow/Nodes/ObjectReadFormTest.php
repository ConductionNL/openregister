<?php

/**
 * ObjectReadForm: the fields an object-read step is edited through, in order, typed and translated.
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
 * The form an object-read step is edited through.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
 */
class ObjectReadFormTest extends TestCase {

	/**
	 * The fields, keyed by their config key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function fields(): array {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'T:' . $text);
		$form = new ObjectReadForm(new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class)));

		return array_column($form->fields(), null, 'key');
	}

	public function testTheFieldsComeInTheOrderTheFormShowsThem(): void {
		$this->assertSame(['register', 'schema', 'fanOut', 'limit', 'paged', 'output'], array_keys($this->fields()));
	}

	public function testEachFieldHasItsInputType(): void {
		$this->assertSame(
			['register' => 'select', 'schema' => 'select', 'fanOut' => 'boolean', 'limit' => 'number', 'paged' => 'boolean', 'output' => 'text'],
			array_map(static fn (array $field): string => $field['type'], $this->fields())
		);
	}

	public function testOnlyRegisterAndSchemaAreRequired(): void {
		$required = array_keys(array_filter($this->fields(), static fn (array $field): bool => ($field['required'] ?? false) === true));

		$this->assertSame(['register', 'schema'], $required);
	}

	public function testRegisterAndSchemaOfferTheirOptionsFromTheApi(): void {
		$fields = $this->fields();

		$this->assertSame('/apps/openregister/api/v1/registers', $fields['register']['optionsFrom']);
		$this->assertSame('/apps/openregister/api/v1/schemas', $fields['schema']['optionsFrom']);
		$this->assertArrayNotHasKey('optionsFrom', $fields['limit']);
	}

	public function testLabelsAndHelpAreTranslated(): void {
		$fields = $this->fields();

		$this->assertSame('T:Register', $fields['register']['label']);
		$this->assertSame('T:Schema', $fields['schema']['label']);
		$this->assertSame('T:One item per object', $fields['fanOut']['label']);
		$this->assertSame('T:At most this many objects', $fields['limit']['label']);
		$this->assertSame('T:Read one page per pass', $fields['paged']['label']);
		$this->assertSame('T:Put the list under', $fields['output']['label']);
		$this->assertSame('T:Defaults to 100, and is capped at 1000.', $fields['limit']['help']);
		foreach ($fields as $field) {
			$this->assertStringStartsWith('T:', $field['help']);
		}
	}
}
