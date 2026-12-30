<?php

/**
 * Tests for FlowDocumentEdit.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowDocumentEdit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A flow save carries the new document and, on an update, the stored one.
 */
#[CoversClass(FlowDocumentEdit::class)]
final class FlowDocumentEditTest extends TestCase {

	/**
	 * An update holds both documents unchanged.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
	 */
	public function testAnUpdateHoldsBothDocuments(): void {
		$edit = new FlowDocumentEdit(
			document: ['nodes' => [['type' => 'openregister.set-fields']]],
			stored: ['nodes' => [['type' => 'openregister.send-email']]]
		);

		$this->assertSame(expected: ['nodes' => [['type' => 'openregister.set-fields']]], actual: $edit->document);
		$this->assertSame(expected: ['nodes' => [['type' => 'openregister.send-email']]], actual: $edit->stored);
	}//end testAnUpdateHoldsBothDocuments()

	/**
	 * A create has no stored document.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
	 */
	public function testACreateHasNoStoredDocument(): void {
		$edit = new FlowDocumentEdit(document: ['nodes' => []]);

		$this->assertSame(expected: ['nodes' => []], actual: $edit->document);
		$this->assertNull(actual: $edit->stored);
	}//end testACreateHasNoStoredDocument()
}//end class
