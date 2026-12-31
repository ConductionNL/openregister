<?php

/**
 * ObjectPreviewText: the title, description and preview rows a link preview shows for an object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Reference;

use OCA\OpenRegister\Service\Reference\ObjectPreviewText;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Reference\ObjectPreviewText::class)]
final class ObjectPreviewTextTest extends TestCase {

	/**
	 * A preview text helper whose translator returns the English text.
	 *
	 * @return ObjectPreviewText
	 */
	private function text(): ObjectPreviewText {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);

		return new ObjectPreviewText(l10n: $l10n);
	}//end text()

	/**
	 * The title is @self.name, then title, then name, then the id, then "Unknown Object".
	 *
	 * @return void
	 */
	public function testTitleFallsBackInOrder(): void {
		$text = $this->text();

		$this->assertSame('Self name', $text->extractTitle(objectData: ['title' => 'T', 'name' => 'N'], selfData: ['name' => 'Self name']));
		$this->assertSame('T', $text->extractTitle(objectData: ['title' => 'T', 'name' => 'N'], selfData: ['name' => '']));
		$this->assertSame('N', $text->extractTitle(objectData: ['title' => 42, 'name' => 'N'], selfData: []));
		$this->assertSame('self-id', $text->extractTitle(objectData: ['id' => 'object-id'], selfData: ['id' => 'self-id']));
		$this->assertSame('object-id', $text->extractTitle(objectData: ['id' => 'object-id'], selfData: []));
		$this->assertSame('Unknown Object', $text->extractTitle(objectData: ['id' => 7], selfData: []));
		$this->assertSame('Unknown Object', $text->extractTitle(objectData: [], selfData: []));
	}//end testTitleFallsBackInOrder()

	/**
	 * A summary wins and is cut at 200 characters without an ellipsis.
	 *
	 * @return void
	 */
	public function testSummaryWinsAndIsCut(): void {
		$summary = str_repeat('s', 250);

		$this->assertSame(str_repeat('s', 200), $this->text()->extractDescription(objectData: ['summary' => $summary, 'description' => 'd']));
	}//end testSummaryWinsAndIsCut()

	/**
	 * A description is cut at 200 characters with an ellipsis, and kept whole when it fits.
	 *
	 * @return void
	 */
	public function testDescriptionIsCutWithEllipsis(): void {
		$text = $this->text();

		$this->assertSame(str_repeat('é', 200) . '...', $text->extractDescription(objectData: ['description' => str_repeat('é', 201)]));
		$this->assertSame(str_repeat('é', 200), $text->extractDescription(objectData: ['description' => str_repeat('é', 200)]));
		$this->assertSame('Kort', $text->extractDescription(objectData: ['summary' => '', 'description' => 'Kort']));
		$this->assertSame('', $text->extractDescription(objectData: ['description' => ['not', 'text']]));
		$this->assertSame('', $text->extractDescription(objectData: []));
	}//end testDescriptionIsCutWithEllipsis()

	/**
	 * Preview rows skip internal and underscore fields and values that are not text or numbers, and stop at four.
	 *
	 * @return void
	 */
	public function testPreviewPropertiesSkipAndStopAtFour(): void {
		$rows = $this->text()->extractPreviewProperties(
			objectData: [
				'@self'     => ['id' => 'x'],
				'id'        => 'x',
				'uuid'      => 'y',
				'_created'  => '2027',
				'_private'  => 'p',
				'@type'     => 't',
				'status'    => 'open',
				'tags'      => ['a'],
				'empty'     => '',
				'bedrag'    => 12.5,
				'aantal'    => 3,
				'actief'    => true,
				'omschrijving' => str_repeat('o', 120),
				'vijfde'    => 'not shown',
			]
		);

		$this->assertSame(
			[
				['label' => 'Status', 'value' => 'open'],
				['label' => 'Bedrag', 'value' => '12.5'],
				['label' => 'Aantal', 'value' => '3'],
				['label' => 'Omschrijving', 'value' => str_repeat('o', 100)],
			],
			$rows
		);
	}//end testPreviewPropertiesSkipAndStopAtFour()

	/**
	 * The summary text joins label and value pairs with a middle dot.
	 *
	 * @return void
	 */
	public function testSummaryTextJoinsRows(): void {
		$this->assertSame(
			'Status: open · Bedrag: 12',
			$this->text()->summaryText(rows: [['label' => 'Status', 'value' => 'open'], ['label' => 'Bedrag', 'value' => '12']])
		);
		$this->assertSame('', $this->text()->summaryText(rows: []));
	}//end testSummaryTextJoinsRows()

	/**
	 * Card properties keep given rows, and fall back to the object's preview rows.
	 *
	 * @return void
	 */
	public function testCardPropertiesFallBack(): void {
		$text  = $this->text();
		$given = [['label' => 'X', 'value' => 'y']];

		$this->assertSame($given, $text->cardProperties(rows: $given, objectData: ['status' => 'open']));
		$this->assertSame([['label' => 'Status', 'value' => 'open']], $text->cardProperties(rows: [], objectData: ['status' => 'open']));
	}//end testCardPropertiesFallBack()
}//end class
