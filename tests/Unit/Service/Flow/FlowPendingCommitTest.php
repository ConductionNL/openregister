<?php

/**
 * Unit tests for FlowPendingCommit: what a commit is about to change.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-runs-status-must-stay-derivable-from-its-streams-with-no-new-value
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\FlowPendingCommit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FlowPendingCommit::class)]
final class FlowPendingCommitTest extends TestCase {

	public function testACommitWithoutChangesProducesNoPlacesAndSettlesNoStream(): void {
		$commit = new FlowPendingCommit();

		$this->assertSame([], $commit->producedPlaces());
		$this->assertNull($commit->settling);
	}

	public function testTheProducedPlacesBecomeASetOfStrings(): void {
		$commit = new FlowPendingCommit(produced: ['review', 'archive', 'review'], settling: 'stream-2');

		$this->assertSame(['review' => true, 'archive' => true], $commit->producedPlaces());
		$this->assertSame('stream-2', $commit->settling);
	}
}
