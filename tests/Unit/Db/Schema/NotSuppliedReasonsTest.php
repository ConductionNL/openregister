<?php

/**
 * The reasons a schema declares for a value that was not supplied.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

use OCA\OpenRegister\Db\Schema\NotSuppliedReasons;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for NotSuppliedReasons.
 */
class NotSuppliedReasonsTest extends TestCase {

	/**
	 * Without the annotation, or with one that is not an object, there are no reasons.
	 *
	 * @return void
	 */
	public function testNoAnnotationMeansNoReasons(): void {
		$reasons = new NotSuppliedReasons();

		$this->assertSame(expected: [], actual: $reasons->reasons(configuration: null));
		$this->assertSame(expected: [], actual: $reasons->reasons(configuration: []));
		$this->assertSame(expected: [], actual: $reasons->reasons(configuration: ['x-openregister-not-supplied-reasons' => 'onbekend']));
	}//end testNoAnnotationMeansNoReasons()

	/**
	 * Only entries with a non-empty text code and a non-empty text label are reasons, in declared order.
	 *
	 * @return void
	 */
	public function testOnlyTextCodesWithTextLabelsAreReasons(): void {
		$configuration = [
			'x-openregister-not-supplied-reasons' => [
				'onbekend' => 'De waarde is niet bekend',
				'geweigerd' => 'De betrokkene weigert',
				'' => 'Geen code',
				'leeg' => '',
				'getal' => 3,
				0 => 'Numerieke code',
				'nvt' => 'Niet van toepassing',
			],
		];

		$this->assertSame(
			expected: ['onbekend' => 'De waarde is niet bekend', 'geweigerd' => 'De betrokkene weigert', 'nvt' => 'Niet van toepassing'],
			actual: (new NotSuppliedReasons())->reasons(configuration: $configuration)
		);
	}//end testOnlyTextCodesWithTextLabelsAreReasons()
}//end class
