<?php

/**
 * MagicUnionPage: a limited page is fetched in steps no larger than the cap.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicUnionPage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnionPage::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\QueryLimit::class)]
class MagicUnionPageStepsTest extends TestCase {

	/**
	 * A limited page past an offset is read in capped steps from the start, carrying the query.
	 *
	 * @return void
	 */
	public function testALimitedPageIsReadInCappedSteps(): void {
		$page = new MagicUnionPage(['_offset' => 15, '_limit' => 25, 'status' => 'open'], 10);

		$this->assertSame(
			[
				['_offset' => 0, '_limit' => 10, 'status' => 'open'],
				['_offset' => 10, '_limit' => 10, 'status' => 'open'],
				['_offset' => 20, '_limit' => 5, 'status' => 'open'],
			],
			iterator_to_array($page->batchSteps(), false)
		);
	}//end testALimitedPageIsReadInCappedSteps()

	/**
	 * An unlimited page is one step: the batch query.
	 *
	 * @return void
	 */
	public function testAnUnlimitedPageIsOneStep(): void {
		$page = new MagicUnionPage(['_offset' => 5], 10);

		$this->assertSame([['_offset' => 0]], iterator_to_array($page->batchSteps(), false));
	}//end testAnUnlimitedPageIsOneStep()
}//end class
