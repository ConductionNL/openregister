<?php

/**
 * The published state of a flow: when a shipped update waits for a person, and how the published graph is read.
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
 * @covers \OCA\OpenRegister\Service\Flow\FlowPublishedState
 * @uses   \OCA\OpenRegister\Db\Flow
 * @uses   \OCA\OpenRegister\Db\FlowVersion
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class FlowPublishedStateTest extends TestCase {

	private FlowDefinitionPin&MockObject $pin;

	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		parent::setUp();
		$this->pin = $this->createMock(FlowDefinitionPin::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function state(): FlowPublishedState {
		return new FlowPublishedState($this->pin, $this->logger);
	}

	private static function flow(string $status): Flow {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setLifecycleStatus($status);

		return $flow;
	}

	private static function version(?string $publishedBy, string $hash = 'hash-1'): FlowVersion {
		$version = new FlowVersion();
		$version->setPublishedBy($publishedBy);
		$version->setDefinitionHash($hash);

		return $version;
	}

	public function testAVersionPublishedByAPersonHoldsTheShippedUpdate(): void {
		$this->logger->expects($this->once())->method('info')->with($this->stringContains('published by alice'));

		$this->assertTrue($this->state()->shippedUpdateHeld(self::flow(FlowVersion::STATUS_PUBLISHED), self::version('alice')));
	}

	public function testAnOpenDraftHoldsTheShippedUpdate(): void {
		$this->logger->expects($this->exactly(2))->method('info')->with($this->stringContains('open draft'));

		$this->assertTrue($this->state()->shippedUpdateHeld(self::flow('draft'), self::version(null)));
		$this->assertTrue($this->state()->shippedUpdateHeld(self::flow('draft'), self::version('')));
	}

	public function testAShippedVersionWithNoDraftIsNotHeld(): void {
		$this->logger->expects($this->never())->method('info');

		$this->assertFalse($this->state()->shippedUpdateHeld(self::flow(FlowVersion::STATUS_PUBLISHED), self::version(null)));
	}

	public function testNoVersionMeansNoPublishedGraph(): void {
		$this->pin->expects($this->never())->method('graphFor');

		$this->assertNull($this->state()->publishedGraphOf(null));
	}

	public function testThePublishedGraphIsReadFromThePinByHash(): void {
		$graph = ['nodes' => [['id' => 'start']]];
		$this->pin->expects($this->once())->method('graphFor')->with('hash-9')->willReturn($graph);

		$this->assertSame($graph, $this->state()->publishedGraphOf(self::version(null, 'hash-9')));
	}

	public function testAGraphThePinCannotAnswerIsNull(): void {
		$this->pin->method('graphFor')->willReturn(null);

		$this->assertNull($this->state()->publishedGraphOf(self::version(null)));
	}

	public function testAPinThatThrowsIsLoggedAndGivesNull(): void {
		$this->pin->method('graphFor')->willThrowException(new RuntimeException('blob missing'));
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('blob missing'));

		$this->assertNull($this->state()->publishedGraphOf(self::version(null)));
	}

	public function testTheHeadDiffersWhenItsHashIsNotThePublishedOne(): void {
		$this->pin->method('canonicalise')->willReturn(['hash' => 'hash-2']);

		$this->assertTrue($this->state()->headDiffersFrom(['nodes' => []], self::version(null, 'hash-1')));
	}

	public function testTheHeadDoesNotDifferWhenTheHashMatches(): void {
		$this->pin->method('canonicalise')->willReturn(['hash' => 'hash-1']);

		$this->assertFalse($this->state()->headDiffersFrom(['nodes' => []], self::version(null, 'hash-1')));
	}

	public function testAHeadThatCannotBeCanonicalisedDoesNotDiffer(): void {
		$this->pin->method('canonicalise')->willReturn(null);

		$this->assertFalse($this->state()->headDiffersFrom(['nodes' => []], self::version(null, 'hash-1')));
	}
}
