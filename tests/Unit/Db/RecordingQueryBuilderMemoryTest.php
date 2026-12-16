<?php

/**
 * Recording builders a test lets go of are freed during the test.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use PHPUnit\Framework\TestCase;

/**
 * Memory stays flat over many recording builders, where it once grew by every builder made.
 *
 * Tests that loop over combinations (MagicRbacHandlerGoldenTest) build a recording builder per
 * combination; when the test case kept each one, the PHPUnit job ran out of its 2 GB.
 */
class RecordingQueryBuilderMemoryTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * Builders made, used and dropped do not add up.
	 *
	 * @return void
	 */
	public function testDroppedBuildersAreFreed(): void {
		$this->useAndDropBuilders(count: 20);
		gc_collect_cycles();
		$before = memory_get_usage();

		$this->useAndDropBuilders(count: 200);
		gc_collect_cycles();
		$growth = (memory_get_usage() - $before);

		// One builder with its helpers costs about 100 KB, so 200 kept ones would add some 20 MB.
		$this->assertLessThan(2 * 1024 * 1024, $growth, 'Recording builders are kept after the code under test let go of them.');
		$this->assertCount(220 * 4, $this->queryLog);
	}//end testDroppedBuildersAreFreed()

	/**
	 * Make builders, run one query on each and drop them.
	 *
	 * @param int $count How many.
	 *
	 * @return void
	 */
	private function useAndDropBuilders(int $count): void {
		for ($i = 0; $i < $count; $i++) {
			$qb = $this->recordingBuilder();
			$qb->select('*')->where($qb->expr()->eq('id', $qb->createNamedParameter($i)));
		}
	}//end useAndDropBuilders()
}//end class
