<?php

/**
 * Direct tests for ObjectPreviewText: the title, description and property rows of an object's preview card.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Reference
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d1
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Reference;

use OCA\OpenRegister\Service\Reference\ObjectPreviewText;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The fallbacks, limits and filters behind a preview card's text.
 */
#[CoversClass(\OCA\OpenRegister\Service\Reference\ObjectPreviewText::class)]
final class ObjectPreviewTextCasesTest extends TestCase {

	/**
	 * The preview text with an l10n that answers the English source string.
	 *
	 * @return ObjectPreviewText
	 */
	private function text(): ObjectPreviewText {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);

		return new ObjectPreviewText(l10n: $l10n);
	}//end text()

	/**
	 * The title is the first filled one of @self.name, title and name, then the id, then "Unknown Object".
	 *
	 * @return void
	 */
	public function testTheTitleFallsBackInOrder(): void {
		$text = $this->text();
		$data = ['title' => 'Kapvergunning', 'name' => 'kap-1', 'id' => 'uuid-data'];

		$this->assertSame('Zelfnaam', $text->extractTitle(objectData: $data, selfData: ['name' => 'Zelfnaam', 'id' => 'uuid-self']));
		$this->assertSame('Kapvergunning', $text->extractTitle(objectData: $data, selfData: ['name' => '']));
		$this->assertSame('kap-1', $text->extractTitle(objectData: ['title' => '', 'name' => 'kap-1'], selfData: []));
		$this->assertSame('uuid-self', $text->extractTitle(objectData: ['title' => 42, 'id' => 'uuid-data'], selfData: ['id' => 'uuid-self']));
		$this->assertSame('uuid-data', $text->extractTitle(objectData: ['id' => 'uuid-data'], selfData: []));
		$this->assertSame('Unknown Object', $text->extractTitle(objectData: ['id' => 7], selfData: []));
	}//end testTheTitleFallsBackInOrder()

	/**
	 * A summary wins over a description and is cut at 200 characters without an ellipsis.
	 *
	 * @return void
	 */
	public function testASummaryWinsAndIsCutWithoutAnEllipsis(): void {
		$summary = str_repeat('é', 250);

		$described = $this->text()->extractDescription(objectData: ['summary' => $summary, 'description' => 'Lang verhaal']);

		$this->assertSame(str_repeat('é', 200), $described);
	}//end testASummaryWinsAndIsCutWithoutAnEllipsis()

	/**
	 * A description longer than 200 characters is cut and ends in "..."; one of exactly 200 is kept whole.
	 *
	 * @return void
	 */
	public function testALongDescriptionIsCutWithAnEllipsis(): void {
		$text = $this->text();

		$this->assertSame(str_repeat('a', 200) . '...', $text->extractDescription(objectData: ['description' => str_repeat('a', 201)]));
		$this->assertSame(str_repeat('a', 200), $text->extractDescription(objectData: ['description' => str_repeat('a', 200)]));
		$this->assertSame('Kort', $text->extractDescription(objectData: ['summary' => '', 'description' => 'Kort']));
	}//end testALongDescriptionIsCutWithAnEllipsis()

	/**
	 * Without a filled summary or description string the description is empty.
	 *
	 * @return void
	 */
	public function testNoTextGivesAnEmptyDescription(): void {
		$text = $this->text();

		$this->assertSame('', $text->extractDescription(objectData: []));
		$this->assertSame('', $text->extractDescription(objectData: ['summary' => ['a'], 'description' => 12]));
	}//end testNoTextGivesAnEmptyDescription()

	/**
	 * Preview rows skip internal, underscore and at-sign keys and values that are no string or number, label the key
	 * with a capital, cut strings at 100 characters, and stop at four rows.
	 *
	 * @return void
	 */
	public function testPreviewRowsSkipInternalsAndStopAtFour(): void {
		$rows = $this->text()->extractPreviewProperties(
			objectData: [
				'id'          => 'uuid-1',
				'@self'       => ['name' => 'x'],
				'_hidden'     => 'nee',
				'@context'    => 'nee',
				'naam'        => 'Boom',
				'tags'        => ['a', 'b'],
				'leeg'        => '',
				'hoogte'      => 12,
				'gewicht'     => 3.5,
				'actief'      => true,
				'omschrijving' => str_repeat('x', 150),
				'vijfde'      => 'niet getoond',
			]
		);

		$this->assertSame(
			[
				['label' => 'Naam', 'value' => 'Boom'],
				['label' => 'Hoogte', 'value' => '12'],
				['label' => 'Gewicht', 'value' => '3.5'],
				['label' => 'Omschrijving', 'value' => str_repeat('x', 100)],
			],
			$rows
		);
	}//end testPreviewRowsSkipInternalsAndStopAtFour()

	/**
	 * The summary text joins label and value pairs with a middle dot; no rows give an empty text.
	 *
	 * @return void
	 */
	public function testTheSummaryTextJoinsTheRows(): void {
		$text = $this->text();

		$this->assertSame(
			'Status: open · Bedrag: 12',
			$text->summaryText(rows: [['label' => 'Status', 'value' => 'open'], ['label' => 'Bedrag', 'value' => '12']])
		);
		$this->assertSame('', $text->summaryText(rows: []));
	}//end testTheSummaryTextJoinsTheRows()

	/**
	 * A card's declared rows are kept as they are; without them the card falls back to the preview rows.
	 *
	 * @return void
	 */
	public function testCardPropertiesPreferTheDeclaredRows(): void {
		$text = $this->text();
		$declared = [['label' => 'Zaak', 'value' => 'Z-1']];

		$this->assertSame($declared, $text->cardProperties(rows: $declared, objectData: ['naam' => 'Boom']));
		$this->assertSame([['label' => 'Naam', 'value' => 'Boom']], $text->cardProperties(rows: [], objectData: ['naam' => 'Boom']));
	}//end testCardPropertiesPreferTheDeclaredRows()
}//end class
