<?php

/**
 * BaserowCells: select cells map their option id to the option's label.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use OCA\OpenRegister\Service\Import\BaserowCells;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BaserowCells::class)]
final class BaserowCellsTest extends TestCase {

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
	 * A single select shows the label of its option.
	 *
	 * @return void
	 */
	public function testSingleSelectMapsTheOptionIdToItsLabel(): void {
		$value = (new BaserowCells())->value(2, $this->selectField('single_select'));

		$this->assertSame('Closed', $value);
	}//end testSingleSelectMapsTheOptionIdToItsLabel()

	/**
	 * An id the field does not list stays as the id itself.
	 *
	 * @return void
	 */
	public function testUnknownOptionIdIsKeptAsString(): void {
		$value = (new BaserowCells())->value(99, $this->selectField('single_select'));

		$this->assertSame('99', $value);
	}//end testUnknownOptionIdIsKeptAsString()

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
