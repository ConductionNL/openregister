<?php

/**
 * ObjectNoteConfigForm: the editor form of the object-note step.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\ObjectNoteConfigForm;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNoteNode;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */
class ObjectNoteConfigFormTest extends TestCase {

	private function fields(): array {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);

		return (new ObjectNoteConfigForm($l10n))->fields();
	}

	public function testEveryFieldHasAKeyALabelAndAType(): void {
		$fields = $this->fields();
		$this->assertNotEmpty($fields);
		foreach ($fields as $field) {
			$this->assertNotSame('', (string) ($field['key'] ?? ''));
			$this->assertNotSame('', (string) ($field['label'] ?? ''));
			$this->assertContains($field['type'] ?? null, ['text', 'select', 'checkbox', 'textarea', 'number']);
		}
	}

	public function testTheFormCoversTheCoreKeysOfTheStep(): void {
		$keys = array_column($this->fields(), 'key');
		foreach (['uuid', 'message', 'visibility', 'externalId', 'author', 'dedupe', 'adopt'] as $expected) {
			$this->assertContains($expected, $keys);
		}
	}

	public function testASelectFieldListsItsChoicesAsValueAndLabel(): void {
		$selects = array_values(array_filter($this->fields(), static fn (array $field): bool => ($field['type'] ?? '') === 'select'));
		$this->assertNotEmpty($selects);
		foreach ($selects[0]['options'] as $option) {
			$this->assertArrayHasKey('value', $option);
			$this->assertArrayHasKey('label', $option);
		}
	}
	public function testTheFieldsComeInTheEditorsOrder(): void {
		$this->assertSame(
			[
				'uuid', 'message', 'visibility', 'externalId', 'dedupe', 'author',
				'sourceSystem', 'sourceUrl', 'sourceVersion', 'createdAt', 'authorName', 'sourceVisibility',
				'adopt', 'unknownAuthor',
			],
			array_column($this->fields(), 'key')
		);
	}

	public function testTheNoteTextIsRequiredAndTheAuthorHelpNamesWhoMaySetIt(): void {
		$byKey = array_column($this->fields(), null, 'key');
		$this->assertTrue($byKey['message']['required']);
		$this->assertStringContainsString('administrator', $byKey['author']['help']);
		$this->assertStringContainsString('noteAs', $byKey['author']['help']);
	}

	public function testEveryFormFieldIsAConfigKey(): void {
		$keys = array_column($this->fields(), 'key');

		self::assertSame([], array_values(array_diff($keys, ['uuid', 'message', 'visibility', 'externalId', 'dedupe', 'author',
			'authorName', 'unknownAuthor', 'sourceSystem', 'sourceUrl', 'sourceVersion', 'createdAt', 'sourceVisibility', 'adopt'])));
		self::assertCount(count($keys), array_unique($keys));
	}//end testEveryFormFieldIsAConfigKey()

	public function testMessageIsTheOnlyRequiredField(): void {
		$required = array_column(array_filter($this->fields(), static fn (array $f): bool => ($f['required'] ?? false) === true), 'key');

		self::assertSame(['message'], $required);
	}//end testMessageIsTheOnlyRequiredField()

	public function testDedupeChoicesMatchTheModesTheNodeAccepts(): void {
		$dedupe = array_values(array_filter($this->fields(), static fn (array $f): bool => $f['key'] === 'dedupe'))[0];

		self::assertSame('select', $dedupe['type']);
		self::assertSame(ObjectNoteNode::DEDUPE, array_column($dedupe['options'], 'value'));
	}//end testDedupeChoicesMatchTheModesTheNodeAccepts()

	public function testUnknownAuthorChoicesMatchTheModesTheNodeAccepts(): void {
		$field = array_values(array_filter($this->fields(), static fn (array $f): bool => $f['key'] === 'unknownAuthor'))[0];

		self::assertSame(ObjectNoteNode::UNKNOWN_AUTHOR, array_column($field['options'], 'value'));
	}//end testUnknownAuthorChoicesMatchTheModesTheNodeAccepts()
}
