<?php

/**
 * ObjectNoteSyncConfig: which sync settings an object-note step refuses and how it reads the adoption mode.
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
 * The editor form of the note node lists every setting the node reads.
 */
class ObjectNoteConfigFormTest extends TestCase {

	/**
	 * The fields of the form, with translations passed through.
	 *
	 * @return array<int, array<string, mixed>> The fields.
	 */
	private function fields(): array {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => $text);

		return (new ObjectNoteConfigForm($l10n))->fields();
	}//end fields()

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
}//end class
