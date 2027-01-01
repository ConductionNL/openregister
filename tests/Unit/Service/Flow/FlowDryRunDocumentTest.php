<?php

/**
 * Unit tests for FlowDryRunDocument.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowDryRunDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The flow document and the pins a dry run walks with travel unchanged.
 */
#[CoversClass(FlowDryRunDocument::class)]
final class FlowDryRunDocumentTest extends TestCase {

	/**
	 * The document and the pins are the ones given, each in its own place.
	 *
	 * @return void
	 */
	public function testKeepsTheDocumentAndThePinsApart(): void {
		$document = ['nodes' => [['id' => 'n1', 'type' => 'read']], 'edges' => []];
		$pins     = ['n1' => [['id' => 'pinned']]];

		$flow = new FlowDryRunDocument(document: $document, pins: $pins);

		self::assertSame(expected: $document, actual: $flow->document);
		self::assertSame(expected: $pins, actual: $flow->pins);
	}//end testKeepsTheDocumentAndThePinsApart()

	/**
	 * A draft without pins carries an empty pin map, not the document.
	 *
	 * @return void
	 */
	public function testADraftWithoutPinsCarriesNone(): void {
		$flow = new FlowDryRunDocument(document: ['nodes' => []], pins: []);

		self::assertSame(expected: [], actual: $flow->pins);
		self::assertSame(expected: ['nodes' => []], actual: $flow->document);
	}//end testADraftWithoutPinsCarriesNone()
}//end class
