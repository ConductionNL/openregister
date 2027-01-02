<?php

/**
 * Unit tests for TaskInboxCriteriaBuilder.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\TaskInboxCriteriaBuilder;
use OCA\OpenRegister\Controller\Support\TaskInboxRequest;
use OCA\OpenRegister\Db\TaskInboxAudience;
use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Service\Task\TaskTemporalProjection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TaskInboxCriteriaBuilder::class)]
class TaskInboxCriteriaBuilderTest extends TestCase {

	/**
	 * The criteria of these raw inbox parameters for alice.
	 *
	 * @param array<string, mixed> $params The parameters.
	 *
	 * @return TaskInboxCriteria|string The criteria or the error.
	 */
	private function build(array $params): TaskInboxCriteria|string {
		$request = TaskInboxRequest::fromParams(params: $params);

		return (new TaskInboxCriteriaBuilder(temporal: new TaskTemporalProjection()))->build(
			audience: new TaskInboxAudience(uid: 'alice', groupIds: ['staff'], isAdmin: false, scope: 'assigned'),
			query: $request->query
		);
	}//end build()

	/**
	 * The audience is carried and no overdue filter by default.
	 *
	 * @return void
	 */
	public function testTheAudienceIsCarriedAndNoOverdueFilterByDefault(): void {
		$criteria = $this->build([]);

		$this->assertInstanceOf(TaskInboxCriteria::class, $criteria);
		$this->assertSame('alice', $criteria->uid);
		$this->assertSame(['staff'], $criteria->groupIds);
		$this->assertNull($criteria->overdueAt);
	}//end testTheAudienceIsCarriedAndNoOverdueFilterByDefault()

	/**
	 * Overdue takes the clock instant.
	 *
	 * @return void
	 */
	public function testOverdueTakesTheClockInstant(): void {
		$before   = time();
		$criteria = $this->build(['overdue' => 'true']);

		$this->assertInstanceOf(TaskInboxCriteria::class, $criteria);
		$this->assertNotNull($criteria->overdueAt);
		$this->assertGreaterThanOrEqual($before, $criteria->overdueAt->getTimestamp());
	}//end testOverdueTakesTheClockInstant()

	/**
	 * An unparseable due instant is the message.
	 *
	 * @return void
	 */
	public function testAnUnparseableDueInstantIsTheMessage(): void {
		$this->assertSame('dueAfter is not a valid instant', $this->build(['dueAfter' => 'not a date']));
	}//end testAnUnparseableDueInstantIsTheMessage()
}//end class
