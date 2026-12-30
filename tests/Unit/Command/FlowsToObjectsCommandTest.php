<?php

/**
 * Unit tests for FlowsToObjectsCommand.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

use OCA\OpenRegister\Command\FlowsToObjectsCommand;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\FlowCopyRun;
use OCA\OpenRegister\Service\Flow\FlowObjectCopy;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Dry run by default with the counts, --apply writes, a failed flow or read fails the run.
 */
class FlowsToObjectsCommandTest extends TestCase {
	/** @var FlowObjectCopy&MockObject */
	private FlowObjectCopy $copy;

	private CommandTester $tester;

	protected function setUp(): void {
		$this->copy = $this->createMock(originalClassName: FlowObjectCopy::class);
		$one        = new Flow();
		$one->setUuid('f1');
		$two = new Flow();
		$two->setUuid('f2');
		$this->copy->method('flows')->willReturn([$one, $two]);
		$this->copy->method('startRun')->willReturnCallback(static fn (bool $apply): FlowCopyRun => new FlowCopyRun(apply: $apply, copied: ['f2']));
		$this->tester = new CommandTester(new FlowsToObjectsCommand(copy: $this->copy));
	}

	public function testADryRunReportsWhatItWouldCopy(): void {
		$this->copy->expects($this->exactly(count: 2))->method('copy')
			->with($this->anything(), $this->callback(callback: static fn (FlowCopyRun $run): bool => $run->apply === false))
			->willReturnOnConsecutiveCalls(FlowObjectCopy::WOULD_COPY, FlowObjectCopy::EXISTS);

		$this->assertSame(expected: Command::SUCCESS, actual: $this->tester->execute([]));
		$display = $this->tester->getDisplay();
		$this->assertStringContainsString(needle: 'DRY RUN', haystack: $display);
		$this->assertStringContainsString(needle: 'f1  would copy', haystack: $display);
		$this->assertStringContainsString(needle: '2 flows. copied: 0, would copy: 1, already an object: 1, skipped: no uuid: 0, failed: 0.', haystack: $display);
	}

	public function testApplyCopies(): void {
		$this->copy->expects($this->exactly(count: 2))->method('copy')
			->with($this->anything(), $this->callback(callback: static fn (FlowCopyRun $run): bool => $run->apply === true))
			->willReturnOnConsecutiveCalls(FlowObjectCopy::COPIED, FlowObjectCopy::EXISTS);

		$this->assertSame(expected: Command::SUCCESS, actual: $this->tester->execute(['--apply' => true]));
		$this->assertStringNotContainsString(needle: 'DRY RUN', haystack: $this->tester->getDisplay());
		$this->assertStringContainsString(needle: 'copied: 1,', haystack: $this->tester->getDisplay());
	}

	public function testAFlowThatFailsFailsTheRunAndTheOthersStillRun(): void {
		$this->copy->expects($this->exactly(count: 2))->method('copy')
			->willReturnCallback(static function (Flow $flow): string {
				if ($flow->getUuid() === 'f1') {
					throw new RuntimeException('schema refused');
				}

				return FlowObjectCopy::EXISTS;
			});

		$this->assertSame(expected: Command::FAILURE, actual: $this->tester->execute(['--apply' => true]));
		$this->assertStringContainsString(needle: 'f1  failed: schema refused', haystack: $this->tester->getDisplay());
		$this->assertStringContainsString(needle: 'failed: 1.', haystack: $this->tester->getDisplay());
	}

	public function testAFailedReadStopsTheRun(): void {
		$copy = $this->createMock(originalClassName: FlowObjectCopy::class);
		$copy->method('flows')->willThrowException(new RuntimeException('no table'));
		$copy->expects($this->never())->method('copy');
		$tester = new CommandTester(new FlowsToObjectsCommand(copy: $copy));

		$this->assertSame(expected: Command::FAILURE, actual: $tester->execute([]));
		$this->assertStringContainsString(needle: 'Could not read the flows: no table', haystack: $tester->getDisplay());
	}
}
