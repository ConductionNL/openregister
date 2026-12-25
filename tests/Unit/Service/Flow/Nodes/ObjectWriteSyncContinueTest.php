<?php

/**
 * Tests that a sync step turns a refused write into a failed item.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteSync;
use PHPUnit\Framework\TestCase;

/**
 * A refused write is a failed item, not a failed run, unless the step is fail-fast.
 */
class ObjectWriteSyncContinueTest extends TestCase {

	/**
	 * A sync step with no onError of its own continues; an explicit stop is fail-fast.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-a-refused-write-is-a-failed-item-not-a-failed-run-req-fesr-017
	 */
	public function testASyncStepContinuesUnlessItIsExplicitlyFailFast(): void {
		$sync = new ObjectWriteSync(config: ['itemOutcomes' => true]);

		self::assertTrue($sync->continuesOnError(stepOnError: null));
		self::assertTrue($sync->continuesOnError(stepOnError: 'continue'));
		self::assertFalse($sync->continuesOnError(stepOnError: 'stop'));
	}//end testASyncStepContinuesUnlessItIsExplicitlyFailFast()

	/**
	 * A plain write keeps the engine's default: it continues only under onError continue.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-a-refused-write-is-a-failed-item-not-a-failed-run-req-fesr-017
	 */
	public function testAPlainWriteContinuesOnlyUnderContinue(): void {
		$sync = new ObjectWriteSync(config: []);

		self::assertFalse($sync->continuesOnError(stepOnError: null));
		self::assertTrue($sync->continuesOnError(stepOnError: 'continue'));
		self::assertFalse($sync->continuesOnError(stepOnError: 'dead_letter'));
	}//end testAPlainWriteContinuesOnlyUnderContinue()
}//end class
