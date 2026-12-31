<?php

/**
 * How the merge reads the actor, summary and action of each source's spelling.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-activity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Integration\ActivityFeedMerge;
use PHPUnit\Framework\TestCase;

/**
 * ActivityFeedMerge::normalise.
 *
 * @spec openspec/specs/integration-activity/spec.md
 */
class ActivityFeedMergeNormaliseTest extends TestCase {

	public function testThePreferredSpellingWinsOverTheOthers(): void {
		$row = (new ActivityFeedMerge())->normalise(
			['id' => 7, 'actor' => 'ann', 'actor_id' => 'bob', 'summary' => 'Said', 'title' => 'T', 'action' => 'note', 'type' => 'x'],
			'notes'
		);

		$this->assertSame('7', $row['id']);
		$this->assertSame('notes', $row['kind']);
		$this->assertSame('ann', $row['actor']);
		$this->assertSame('Said', $row['summary']);
		$this->assertSame('note', $row['action']);
	}

	public function testEachLaterSpellingIsReadWhenTheEarlierOnesAreMissing(): void {
		$merge = new ActivityFeedMerge();

		$this->assertSame('bob', $merge->normalise(['actor_id' => 'bob'], 'audit')['actor']);
		$this->assertSame('cas', $merge->normalise(['user' => 'cas'], 'audit')['actor']);
		$this->assertSame('dee', $merge->normalise(['affecteduser' => 'dee'], 'activity')['actor']);
		$this->assertSame('Title', $merge->normalise(['title' => 'Title'], 'tasks')['summary']);
		$this->assertSame('Subject', $merge->normalise(['subject' => 'Subject'], 'mail')['summary']);
		$this->assertSame('updated', $merge->normalise(['type' => 'updated'], 'audit')['action']);
	}

	public function testANullSpellingFallsThroughAndNoSpellingIsEmpty(): void {
		$merge = new ActivityFeedMerge();

		$this->assertSame('cas', $merge->normalise(['actor' => null, 'actor_id' => null, 'user' => 'cas'], 'audit')['actor']);
		$row = $merge->normalise([], 'audit');
		$this->assertSame('', $row['actor']);
		$this->assertSame('', $row['summary']);
		$this->assertSame('', $row['action']);
		$this->assertSame('', $row['url']);
	}
}//end class
