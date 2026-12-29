<?php

/**
 * The editor form of the object-note flow step.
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
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\ObjectNoteConfigForm;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * The form lists every field once, in editor order, with the right types and choices.
 *
 * @covers \OCA\OpenRegister\Service\Flow\Nodes\ObjectNoteConfigForm
 */
final class ObjectNoteConfigFormTest extends TestCase {

	/**
	 * The form with labels passed through untranslated.
	 *
	 * @return ObjectNoteConfigForm
	 */
	private function form(): ObjectNoteConfigForm {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $t, array $p = []): string => vsprintf($t, $p));

		return new ObjectNoteConfigForm(l10n: $l10n);
	}//end form()

	/**
	 * The target, dedupe and sync fields come in that order, each key once.
	 *
	 * @return void
	 */
	public function testFieldsComeInEditorOrder(): void {
		$keys = array_column($this->form()->fields(), 'key');

		$this->assertSame(
			[
				'uuid', 'message', 'visibility', 'externalId', 'dedupe', 'author',
				'sourceSystem', 'sourceUrl', 'sourceVersion', 'createdAt', 'authorName', 'sourceVisibility',
				'adopt', 'unknownAuthor',
			],
			$keys
		);
	}//end testFieldsComeInEditorOrder()

	/**
	 * The message is required; text fields carry help, selects carry their choices in order.
	 *
	 * @return void
	 */
	public function testFieldShapes(): void {
		$fields = array_column($this->form()->fields(), null, 'key');

		$this->assertTrue($fields['message']['required']);
		$this->assertSame('text', $fields['uuid']['type']);
		$this->assertArrayNotHasKey('required', $fields['uuid']);
		$this->assertNotSame('', $fields['sourceUrl']['help']);
		$this->assertSame('select', $fields['dedupe']['type']);
		$this->assertSame(['none', 'externalId', 'message'], array_column($fields['dedupe']['options'], 'value'));
		$this->assertSame(['internal', 'public'], array_column($fields['visibility']['options'], 'value'));
		$this->assertSame(['', 'true', 'only'], array_column($fields['adopt']['options'], 'value'));
		$this->assertSame(['refuse', 'external'], array_column($fields['unknownAuthor']['options'], 'value'));
		$this->assertSame('Fail the item (default)', $fields['unknownAuthor']['options'][0]['label']);
	}//end testFieldShapes()
}//end class
