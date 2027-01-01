<?php

/**
 * FlowSelectionTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\Flow\FlowSelection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A flow selection narrows by the column values it was given, and by nothing it leaves out or empty.
 */
#[CoversClass(\OCA\OpenRegister\Db\Flow\FlowSelection::class)]
class FlowSelectionTest extends TestCase {

	public function testEveryGivenValueIsAColumnUnderItsColumnName(): void {
		$selection = new FlowSelection(
			app: 'openconnector',
			applicationSlug: 'zaken',
			organisation: 'org-1',
			enabled: true,
			slug: 'nightly-sync',
			configuration: 'conf-1'
		);

		$this->assertSame(
			[
				'app'              => 'openconnector',
				'application_slug' => 'zaken',
				'organisation'     => 'org-1',
				'slug'             => 'nightly-sync',
				'configuration'    => 'conf-1',
			],
			$selection->columnValues()
		);
	}//end testEveryGivenValueIsAColumnUnderItsColumnName()

	public function testEmptyOrMissingValuesAreNoColumn(): void {
		$this->assertSame([], (new FlowSelection())->columnValues());
		$this->assertSame(['organisation' => 'org-1'], (new FlowSelection(app: '', organisation: 'org-1', slug: ''))->columnValues());
	}//end testEmptyOrMissingValuesAreNoColumn()

	public function testTheEnabledFlagAndSharedOnlyAreNotColumnValues(): void {
		$selection = new FlowSelection(enabled: false, sharedOnly: true);

		$this->assertSame([], $selection->columnValues());
		$this->assertFalse($selection->enabled);
		$this->assertTrue($selection->sharedOnly);
	}//end testTheEnabledFlagAndSharedOnlyAreNotColumnValues()
}//end class
