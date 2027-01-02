<?php

/**
 * The automatic transition a lifecycle pass considers.
 *
 * A pass runs a candidate inline only when its mode is sync, so a wrong answer from
 * isSync() runs an async flow inside the user's request or defers a sync one.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/declared-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Lifecycle\AutoTransitionCandidate;
use PHPUnit\Framework\TestCase;

/**
 * Coverage metadata is deliberately absent, as in ActionEvaluatedEventTest.
 */
class AutoTransitionCandidateTest extends TestCase {

	/**
	 * A candidate keeps the action, both states and the mode it was built with.
	 *
	 * @return void
	 */
	public function testKeepsEveryValueInItsOwnField(): void {
		$candidate = new AutoTransitionCandidate(
			action: 'approve',
			from: 'draft',
			to: 'approved',
			mode: Flow::MODE_ASYNC,
		);

		$this->assertSame(expected: 'approve', actual: $candidate->action);
		$this->assertSame(expected: 'draft', actual: $candidate->from);
		$this->assertSame(expected: 'approved', actual: $candidate->to);
		$this->assertSame(expected: Flow::MODE_ASYNC, actual: $candidate->mode);
	}//end testKeepsEveryValueInItsOwnField()

	/**
	 * A sync candidate answers true.
	 *
	 * @return void
	 */
	public function testSyncModeIsSync(): void {
		$candidate = new AutoTransitionCandidate(action: 'a', from: 'x', to: 'y', mode: Flow::MODE_SYNC);

		$this->assertTrue(condition: $candidate->isSync());
	}//end testSyncModeIsSync()

	/**
	 * An async candidate, and one with an unknown mode, answer false.
	 *
	 * @return void
	 */
	public function testAnyOtherModeIsNotSync(): void {
		$async = new AutoTransitionCandidate(action: 'a', from: 'x', to: 'y', mode: Flow::MODE_ASYNC);
		$unknown = new AutoTransitionCandidate(action: 'a', from: 'x', to: 'y', mode: 'later');

		$this->assertFalse(condition: $async->isSync());
		$this->assertFalse(condition: $unknown->isSync());
	}//end testAnyOtherModeIsNotSync()
}//end class
