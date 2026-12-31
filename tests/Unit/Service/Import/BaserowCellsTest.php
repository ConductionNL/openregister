<?php

/**
 * A Baserow cell becomes the value OpenRegister stores, per Baserow field type.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Import\BaserowCells;
use PHPUnit\Framework\TestCase;

/**
 * Covers BaserowCells::value() for every field type it maps.
 *
 * @spec exclude unit test of the Baserow cell mapping; no scenario of its own
 */
final class BaserowCellsTest extends TestCase {

	/**
	 * The mapper under test.
	 *
	 * @var BaserowCells
	 */
	private BaserowCells $cells;

	protected function setUp(): void {
		$this->cells = new BaserowCells();
	}//end setUp()

	public function testAnEmptyCellIsNullWhateverTheType(): void {
		$this->assertNull($this->cells->value(null, ['type' => 'number']));
		$this->assertNull($this->cells->value('', ['type' => 'link_row']));
	}//end testAnEmptyCellIsNullWhateverTheType()

	public function testATextCellKeepsItsValueAndTheTypeDefaultsToText(): void {
		$this->assertSame('Amsterdam', $this->cells->value('Amsterdam', ['type' => 'text']));
		$this->assertSame('Utrecht', $this->cells->value('Utrecht', []));
	}//end testATextCellKeepsItsValueAndTheTypeDefaultsToText()

	public function testALinkRowBecomesTheLinkedRowIdsAsStrings(): void {
		$raw = [['id' => 7, 'value' => 'Row seven'], 12, ['value' => 'no id']];

		$this->assertSame(['7', '12', ''], $this->cells->value($raw, ['type' => 'link_row']));
	}//end testALinkRowBecomesTheLinkedRowIdsAsStrings()

	public function testASingleSelectBecomesTheOptionLabel(): void {
		$field = [
			'type'           => 'single_select',
			'select_options' => [['id' => 1, 'value' => 'Open'], ['id' => 2, 'value' => 'Closed']],
		];

		$this->assertSame('Closed', $this->cells->value(2, $field));
		$this->assertSame('Open', $this->cells->value('1', $field));
	}//end testASingleSelectBecomesTheOptionLabel()

	public function testAnUnknownOptionKeepsItsId(): void {
		$field = ['type' => 'single_select', 'select_options' => ['not an option', ['id' => 1, 'value' => 'Open']]];

		$this->assertSame('99', $this->cells->value(99, $field));
	}//end testAnUnknownOptionKeepsItsId()

	public function testAMultipleSelectBecomesOneLabelPerOption(): void {
		$field = [
			'type'           => 'multiple_select',
			'select_options' => [['id' => 1, 'value' => 'Red'], ['id' => 2, 'value' => 'Blue']],
		];

		$this->assertSame(['Blue', 'Red', '3'], $this->cells->value([2, 1, 3], $field));
	}//end testAMultipleSelectBecomesOneLabelPerOption()

	public function testANumberBecomesAnIntegerOrAFloatAndNonNumericTextStays(): void {
		$field = ['type' => 'number'];

		$this->assertSame(42, $this->cells->value('42', $field));
		$this->assertSame(3.5, $this->cells->value('3.5', $field));
		$this->assertSame('n/a', $this->cells->value('n/a', $field));
	}//end testANumberBecomesAnIntegerOrAFloatAndNonNumericTextStays()

	public function testARatingBecomesAnInteger(): void {
		$this->assertSame(4, $this->cells->value('4', ['type' => 'rating']));
	}//end testARatingBecomesAnInteger()

	public function testAFileCellNamesEachFileByItsVisibleNameAndKeepsItsArchiveEntry(): void {
		$raw = [
			[
				'name'         => 'abc123_report.pdf',
				'visible_name' => 'report.pdf',
				'size'         => 2048,
				'mime_type'    => 'application/pdf',
				'url'          => 'https://baserow.example/media/abc123_report.pdf',
			],
		];

		$this->assertSame(
			[
				[
					'name'  => 'report.pdf',
					'size'  => 2048,
					'mime'  => 'application/pdf',
					'url'   => 'https://baserow.example/media/abc123_report.pdf',
					'entry' => 'abc123_report.pdf',
				],
			],
			$this->cells->value($raw, ['type' => 'file'])
		);
	}//end testAFileCellNamesEachFileByItsVisibleNameAndKeepsItsArchiveEntry()

	/**
	 * The serialised select field the tests read.
	 *
	 * @param string $type The Baserow field type.
	 *
	 * @return array<string, mixed>
	 */
	private function selectField(string $type): array {
		return [
			'type'           => $type,
			'select_options' => [
				['id' => 1, 'value' => 'Open'],
				['id' => 2, 'value' => 'Closed'],
			],
		];
	}//end selectField()

	/**
	 * Runs a callable and returns the PHP warnings it raised.
	 *
	 * @param callable $run The code to watch.
	 *
	 * @return array{result: mixed, warnings: list<string>}
	 */
	private function watchWarnings(callable $run): array {
		$warnings = [];
		set_error_handler(
			function (int $no, string $message) use (&$warnings): bool {
				$warnings[] = $message;
				return true;
			}
		);
		try {
			$result = $run();
		} finally {
			restore_error_handler();
		}

		return ['result' => $result, 'warnings' => $warnings];
	}//end watchWarnings()

	/**
	 * A non-scalar option id maps to null without a PHP warning.
	 *
	 * @return void
	 */
	public function testNonScalarSingleSelectIdMapsToNullWithoutWarning(): void {
		$seen = $this->watchWarnings(
			fn () => (new BaserowCells())->value(['id' => 99], $this->selectField('single_select'))
		);

		$this->assertNull($seen['result']);
		$this->assertSame([], $seen['warnings']);
	}//end testNonScalarSingleSelectIdMapsToNullWithoutWarning()

	/**
	 * A multiple select keeps its good options and nulls the non-scalar one, without a warning.
	 *
	 * @return void
	 */
	public function testNonScalarMultipleSelectIdMapsToNullWithoutWarning(): void {
		$seen = $this->watchWarnings(
			fn () => (new BaserowCells())->value([1, ['id' => 99], 2], $this->selectField('multiple_select'))
		);

		$this->assertSame(['Open', null, 'Closed'], $seen['result']);
		$this->assertSame([], $seen['warnings']);
	}//end testNonScalarMultipleSelectIdMapsToNullWithoutWarning()
}//end class
