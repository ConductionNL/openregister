<?php

/**
 * A replay-safe sliced step whose process died resumes from its last finished slice, three times at most.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-iteration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob\Support;

use OCA\OpenRegister\BackgroundJob\Support\CrashedSliceResume;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\BackgroundJob\Support\CrashedSliceResume::class)]
#[CoversMethod(\OCA\OpenRegister\Service\Flow\Nodes\IterationSliceConfig::class, 'replaySafe')]

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\IterationSliceConfig::class)]
class CrashedSliceResumeTest extends TestCase {

	/**
	 * A run context whose `pages` slot finished twelve slices at pass 240.
	 *
	 * @param array $extra More slot keys.
	 *
	 * @return array The context.
	 */
	private static function context(array $extra = []): array {
		return [
			'runUuid' => 'run-1',
			'resumeState' => [
				'pages' => array_merge(
					['index' => 240, 'cursor' => 'c-240', 'progress' => ['passesDone' => 240, 'cursor' => 'c-240', 'slices' => 12]],
					$extra
				),
			],
		];
	}//end context()

	private static function step(bool $replaySafe): array {
		$config = ['passesPerRun' => 20, 'collect' => false];
		if ($replaySafe === true) {
			$config['replaySafe'] = true;
		}

		return ['id' => 'pages', 'type' => 'openregister.iterate', 'config' => $config];
	}//end step()

	public function testACrashCostsOneSlice(): void {
		$decision = new CrashedSliceResume(step: self::step(replaySafe: true), context: self::context(), node: 'pages');

		$this->assertTrue($decision->applies());
		$this->assertTrue($decision->resumes());
		$this->assertSame(13, $decision->slice());
		$this->assertSame(1, $decision->crashes());

		$stored = $decision->contextWithCrash();
		$slot = $stored['resumeState']['pages'];
		$this->assertSame(240, $slot['index']);
		$this->assertSame('c-240', $slot['cursor']);
		$this->assertSame(['index' => 240, 'count' => 1], $slot['crashes']);
		$this->assertSame('run-1', $stored['runUuid']);
	}//end testACrashCostsOneSlice()

	public function testAStepThatIsNotReplaySafeIsNotReplayed(): void {
		$decision = new CrashedSliceResume(step: self::step(replaySafe: false), context: self::context(), node: 'pages');

		$this->assertFalse($decision->applies());
		$this->assertFalse($decision->resumes());
	}//end testAStepThatIsNotReplaySafeIsNotReplayed()

	public function testAReplaySafeFlagWithoutSlicingDoesNotApply(): void {
		$step = ['id' => 'pages', 'config' => ['replaySafe' => true]];
		$decision = new CrashedSliceResume(step: $step, context: self::context(), node: 'pages');

		$this->assertFalse($decision->applies());
	}//end testAReplaySafeFlagWithoutSlicingDoesNotApply()

	public function testARunThatNeverFinishedASliceIsNotResumed(): void {
		$decision = new CrashedSliceResume(step: self::step(replaySafe: true), context: ['resumeState' => []], node: 'pages');

		$this->assertFalse($decision->applies());
	}//end testARunThatNeverFinishedASliceIsNotResumed()

	public function testRepeatedCrashesStop(): void {
		$second = new CrashedSliceResume(
			step: self::step(replaySafe: true),
			context: self::context(['crashes' => ['index' => 240, 'count' => 1]]),
			node: 'pages'
		);
		$this->assertSame(2, $second->crashes());
		$this->assertTrue($second->resumes());

		$third = new CrashedSliceResume(
			step: self::step(replaySafe: true),
			context: $second->contextWithCrash(),
			node: 'pages'
		);
		$this->assertSame(3, $third->crashes());
		$this->assertTrue($third->applies());
		$this->assertFalse($third->resumes());
		$this->assertStringContainsString('slice 13 of step "pages" (from pass 240) died 3 times', $third->error());
	}//end testRepeatedCrashesStop()

	public function testACrashAtALaterPassStartsTheCountAgain(): void {
		$decision = new CrashedSliceResume(
			step: self::step(replaySafe: true),
			context: self::context(['crashes' => ['index' => 220, 'count' => 2]]),
			node: 'pages'
		);

		$this->assertSame(1, $decision->crashes());
		$this->assertTrue($decision->resumes());
	}//end testACrashAtALaterPassStartsTheCountAgain()
}//end class
