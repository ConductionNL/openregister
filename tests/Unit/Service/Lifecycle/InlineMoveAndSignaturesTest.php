<?php

/**
 * Whether a lifecycle auto-transition runs inline after a write, and the
 * text signatures duplicate detection reads for a set of objects.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\TextSignature;
use OCA\OpenRegister\Db\TextSignatureMapper;
use OCA\OpenRegister\Kernel\Contracts\Search\FileScopeInterface;
use OCA\OpenRegister\Search\Service\Quality\ObjectTextSimilarity;
use OCA\OpenRegister\Kernel\Contracts\Core\ListenerDeferralInterface;
use OCA\OpenRegister\Service\Lifecycle\AutoTransitionCandidate;
use OCA\OpenRegister\Service\Lifecycle\AutoTransitionQueue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * AutoTransitionQueue::appliesInline and ObjectTextSimilarity::signaturesOf.
 */
#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\AutoTransitionQueue::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Quality\ObjectTextSimilarity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\AutoTransitionCandidate::class)]
#[UsesClass(\OCA\OpenRegister\Db\TextSignature::class)]
#[UsesClass(\OCA\OpenRegister\Service\Quality\TextSignature::class)]
class InlineMoveAndSignaturesTest extends TestCase {

	private function queue(bool $deferralEnabled): AutoTransitionQueue {
		$deferral = $this->createMock(ListenerDeferralInterface::class);
		$deferral->method('isDeferralEnabled')->willReturn($deferralEnabled);

		return new AutoTransitionQueue($deferral, $this->createMock(LoggerInterface::class));
	}//end queue()

	private static function move(string $mode): AutoTransitionCandidate {
		return new AutoTransitionCandidate('close', 'open', 'closed', $mode);
	}//end move()

	public function testASyncMoveRunsInline(): void {
		$this->assertTrue($this->queue(true)->appliesInline(self::move(Flow::MODE_SYNC), false));
	}//end testASyncMoveRunsInline()

	public function testAnAsyncMoveIsDeferredWhileDeferralIsOn(): void {
		$this->assertFalse($this->queue(true)->appliesInline(self::move(Flow::MODE_ASYNC), false));
	}//end testAnAsyncMoveIsDeferredWhileDeferralIsOn()

	public function testTheDeferralKillSwitchRunsAnAsyncMoveInline(): void {
		$this->assertTrue($this->queue(false)->appliesInline(self::move(Flow::MODE_ASYNC), false));
	}//end testTheDeferralKillSwitchRunsAnAsyncMoveInline()

	public function testAQueueOnlyWriteNeverRunsAMoveInline(): void {
		$this->assertFalse($this->queue(false)->appliesInline(self::move(Flow::MODE_SYNC), true));
		$this->assertFalse($this->queue(false)->appliesInline(self::move(Flow::MODE_ASYNC), true));
	}//end testAQueueOnlyWriteNeverRunsAMoveInline()

	private static function signature(?string $json): TextSignature {
		$row = new TextSignature();
		$row->setSignature($json);

		return $row;
	}//end signature()

	public function testEachObjectGetsTheSignaturesOfItsSignedFiles(): void {
		$files = $this->createMock(FileScopeInterface::class);
		$files->expects($this->once())->method('fileIdsOfObjects')->with(['a', 'b', 'c'])
			->willReturn(['a' => [11, '12'], 'b' => [13]]);
		$mapper = $this->createMock(TextSignatureMapper::class);
		$mapper->expects($this->once())->method('findByFileIds')->with($this->identicalTo([11, 12, 13]))
			->willReturn([11 => self::signature('[1,2,3]'), 12 => self::signature('[4,5]'), 13 => self::signature('not json')]);

		$signatures = (new ObjectTextSimilarity($files, $mapper))->signaturesOf(['a', 'b', '', 'a', 'c']);

		$this->assertSame(['a' => [[1, 2, 3], [4, 5]], 'b' => [], 'c' => []], $signatures);
	}//end testEachObjectGetsTheSignaturesOfItsSignedFiles()

	public function testObjectsWithoutFilesDoNotQueryTheSignatures(): void {
		$files = $this->createMock(FileScopeInterface::class);
		$files->method('fileIdsOfObjects')->willReturn([]);
		$mapper = $this->createMock(TextSignatureMapper::class);
		$mapper->expects($this->never())->method('findByFileIds');

		$this->assertSame(['a' => []], (new ObjectTextSimilarity($files, $mapper))->signaturesOf(['a']));
	}//end testObjectsWithoutFilesDoNotQueryTheSignatures()

	public function testNoUuidsAsksNothing(): void {
		$files = $this->createMock(FileScopeInterface::class);
		$files->expects($this->never())->method('fileIdsOfObjects');

		$this->assertSame([], (new ObjectTextSimilarity($files, $this->createMock(TextSignatureMapper::class)))->signaturesOf(['', '']));
	}//end testNoUuidsAsksNothing()
}//end class
