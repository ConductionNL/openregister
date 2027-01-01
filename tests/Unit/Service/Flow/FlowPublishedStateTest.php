<?php

/**
 * FlowPublishedState: whether a shipped flow update may replace the published version.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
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

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Service\Flow\FlowDefinitionPin;
use OCA\OpenRegister\Service\Flow\FlowPublishedState;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/flow-semantic-versions/spec.md
 */
class FlowPublishedStateTest extends TestCase {

	/**
	 * The pinned-definition store, mocked.
	 *
	 * @var FlowDefinitionPin&MockObject
	 */
	private FlowDefinitionPin&MockObject $pin;

	/**
	 * The logger, mocked.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The class under test.
	 *
	 * @var FlowPublishedState
	 */
	private FlowPublishedState $state;

	protected function setUp(): void {
		$this->pin = $this->createMock(FlowDefinitionPin::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->state = new FlowPublishedState(pin: $this->pin, logger: $this->logger);
	}

	private function flow(string $status): Flow {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setLifecycleStatus($status);
		return $flow;
	}

	private function version(?string $publishedBy = null, ?string $hash = 'hash-a'): FlowVersion {
		$version = new FlowVersion();
		$version->setPublishedBy($publishedBy);
		$version->setDefinitionHash($hash);
		return $version;
	}

	public function testAVersionAPersonPublishedHoldsTheShippedUpdate(): void {
		$this->logger->expects($this->once())->method('info')->with($this->stringContains('published by alice'));

		$this->assertTrue($this->state->shippedUpdateHeld(
			$this->flow(status: FlowVersion::STATUS_PUBLISHED),
			$this->version(publishedBy: 'alice')
		));
	}

	public function testAnOpenDraftHoldsTheShippedUpdate(): void {
		$this->logger->expects($this->once())->method('info')->with($this->stringContains('open draft'));

		$this->assertTrue($this->state->shippedUpdateHeld(
			$this->flow(status: FlowVersion::STATUS_DRAFT),
			$this->version()
		));
	}

	public function testAShippedVersionOnAPublishedFlowIsNotHeld(): void {
		$this->logger->expects($this->never())->method('info');

		$this->assertFalse($this->state->shippedUpdateHeld(
			$this->flow(status: FlowVersion::STATUS_PUBLISHED),
			$this->version(publishedBy: '')
		));
	}

	public function testPublishedGraphOfNoVersionIsNull(): void {
		$this->pin->expects($this->never())->method('graphFor');

		$this->assertNull($this->state->publishedGraphOf(null));
	}

	public function testPublishedGraphIsReadByTheVersionsHash(): void {
		$graph = ['nodes' => [['id' => 'n1']]];
		$this->pin->expects($this->once())->method('graphFor')->with('hash-a')->willReturn($graph);

		$this->assertSame($graph, $this->state->publishedGraphOf($this->version()));
	}

	public function testAMissingPinnedGraphIsNull(): void {
		$this->pin->method('graphFor')->willReturn(null);

		$this->assertNull($this->state->publishedGraphOf($this->version()));
	}

	public function testAFailingPinReadIsLoggedAndNull(): void {
		$this->pin->method('graphFor')->willThrowException(new RuntimeException('store gone'));
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('store gone'));

		$this->assertNull($this->state->publishedGraphOf($this->version()));
	}

	public function testHeadDiffersWhenItsCanonicalHashDiffers(): void {
		$this->pin->method('canonicalise')->willReturn(['hash' => 'hash-b']);

		$this->assertTrue($this->state->headDiffersFrom(['nodes' => []], $this->version(hash: 'hash-a')));
	}

	public function testHeadDoesNotDifferWhenTheHashMatches(): void {
		$this->pin->method('canonicalise')->willReturn(['hash' => 'hash-a']);

		$this->assertFalse($this->state->headDiffersFrom(['nodes' => []], $this->version(hash: 'hash-a')));
	}

	public function testAHeadThatCannotBeCanonicalisedDoesNotDiffer(): void {
		$this->pin->method('canonicalise')->willReturn(null);

		$this->assertFalse($this->state->headDiffersFrom(['nodes' => []], $this->version(hash: 'hash-a')));
	}
}
