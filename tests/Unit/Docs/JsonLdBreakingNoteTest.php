<?php

/**
 * The `#this` change is called out as breaking in the release notes and the docs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Docs
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Docs;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * String presence of the breaking note in CHANGELOG.md and docs/Features/json-ld.md.
 *
 * @spec openspec/changes/rdf-serialisation/specs/json-ld-output/spec.md#requirement-id-must-be-the-objects-thing-iri-distinct-from-its-document-iri
 */
#[CoversNothing]
class JsonLdBreakingNoteTest extends TestCase {
	/**
	 * What the note must name: the suffix, the fetch that still works, the document node, before and after.
	 *
	 * @var array<int, string>
	 */
	private const REQUIRED = [
		'Breaking: object `@id` now ends in `#this`',
		'the same URL',
		'or:ObjectDocument',
		'Before:',
		'After:',
	];

	public function testReleaseNotesAndDocsCarryTheBreakingParagraph(): void {
		$root = dirname(__DIR__, 3);
		foreach (['CHANGELOG.md', 'docs/Features/json-ld.md'] as $file) {
			$text = (string)file_get_contents($root . '/' . $file);
			foreach (self::REQUIRED as $needle) {
				$this->assertStringContainsString($needle, $text, $file . ' must carry "' . $needle . '"');
			}
		}

		$this->assertStringContainsString('### Identity', (string)file_get_contents($root . '/docs/Features/json-ld.md'));
	}
}
