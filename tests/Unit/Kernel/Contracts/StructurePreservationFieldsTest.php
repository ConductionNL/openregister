<?php

/**
 * StructurePreservationTest
 *
 * Unit tests for {@see \OCA\OpenRegister\Kernel\Contracts\StructurePreservation}
 * — the `structurePreservation` result contract's field-set (design.md D2).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

use OCA\OpenRegister\Kernel\Contracts\StructurePreservation;
use PHPUnit\Framework\TestCase;

/**
 * Tests for {@see StructurePreservation}.
 */
class StructurePreservationFieldsTest extends TestCase {

	/**
	 * `jsonSerialize()` emits exactly the five contracted keys, with the
	 * documented types, and no additional or renamed field (REQ-ORTPR-003).
	 *
	 * @return void
	 */
	public function testJsonSerializeFieldSet(): void {
		$preservation = new StructurePreservation(
			requested: true,
			preserved: false,
			tagCountBefore: 42,
			tagCountAfter: 42,
			lossReasons: [StructurePreservation::LOSS_REASON_MARKED_CONTENT_BROKEN]
		);

		$serialised = $preservation->jsonSerialize();

		self::assertSame(
			['requested', 'preserved', 'tagCountBefore', 'tagCountAfter', 'lossReasons'],
			array_keys($serialised)
		);

		self::assertIsBool($serialised['requested']);
		self::assertIsBool($serialised['preserved']);
		self::assertIsInt($serialised['tagCountBefore']);
		self::assertIsInt($serialised['tagCountAfter']);
		self::assertIsArray($serialised['lossReasons']);

		self::assertSame(
			[
				'requested' => true,
				'preserved' => false,
				'tagCountBefore' => 42,
				'tagCountAfter' => 42,
				'lossReasons' => ['marked-content-correspondence-broken'],
			],
			$serialised
		);
	}//end testJsonSerializeFieldSet()

	/**
	 * `lossReasons` is empty by default (no fifth positional arg required).
	 *
	 * @return void
	 */
	public function testLossReasonsDefaultsToEmptyArray(): void {
		$preservation = new StructurePreservation(
			requested: true,
			preserved: true,
			tagCountBefore: 10,
			tagCountAfter: 10
		);

		self::assertSame([], $preservation->lossReasons);
		self::assertSame([], $preservation->jsonSerialize()['lossReasons']);
	}//end testLossReasonsDefaultsToEmptyArray()

	/**
	 * The enumerated loss-reason set (design.md D2) is stable and contains
	 * exactly the five documented reason strings.
	 *
	 * @return void
	 */
	public function testEnumeratedLossReasonsMatchDesignDocument(): void {
		self::assertSame(
			[
				'engine-cannot-reauthor-structtree',
				'marked-content-correspondence-broken',
				'structtreeroot-dropped-on-rebuild',
				'input-not-tagged',
				'page-structure-not-preservable',
			],
			StructurePreservation::LOSS_REASONS
		);
	}//end testEnumeratedLossReasonsMatchDesignDocument()
}//end class
