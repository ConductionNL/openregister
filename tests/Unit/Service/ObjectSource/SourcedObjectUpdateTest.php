<?php

/**
 * SourcedObjectUpdate carries the object id and the data of an object-source update unchanged.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Service\ObjectSource\SourcedObjectUpdate;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SourcedObjectUpdate.
 */
class SourcedObjectUpdateTest extends TestCase {

	/**
	 * A composite id and the data, including nulls, come back as given.
	 *
	 * @return void
	 */
	public function testTheIdAndDataComeBackAsGiven(): void {
		$update = new SourcedObjectUpdate(id: '3::C', data: ['label' => 'Third', 'note' => null]);

		self::assertSame('3::C', $update->id);
		self::assertSame(['label' => 'Third', 'note' => null], $update->data);
	}//end testTheIdAndDataComeBackAsGiven()

	/**
	 * An update without data keeps an empty map, which the providers refuse themselves.
	 *
	 * @return void
	 */
	public function testAnEmptyUpdateKeepsAnEmptyMap(): void {
		self::assertSame([], (new SourcedObjectUpdate(id: '1', data: []))->data);
	}//end testAnEmptyUpdateKeepsAnEmptyMap()
}//end class
