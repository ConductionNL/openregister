<?php

/**
 * A state condition site keeps its state and properties when it is relabelled.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Lifecycle\StateConditionSite;
use PHPUnit\Framework\TestCase;

class StateConditionSiteTest extends TestCase {

	public function testRelabellingGivesANewSiteWithTheSameStateAndProperties(): void {
		$site      = new StateConditionSite('approved', 'Approved by the board', ['amount', 'signedBy']);
		$relabeled = $site->withLabel('Goedgekeurd');

		$this->assertNotSame($site, $relabeled);
		$this->assertSame('Goedgekeurd', $relabeled->label);
		$this->assertSame('approved', $relabeled->state);
		$this->assertSame(['amount', 'signedBy'], $relabeled->properties);
	}

	public function testRelabellingLeavesTheOriginalSiteAsItWas(): void {
		$site = new StateConditionSite('draft', 'Draft', []);
		$site->withLabel('Concept');

		$this->assertSame('Draft', $site->label);
	}
}
