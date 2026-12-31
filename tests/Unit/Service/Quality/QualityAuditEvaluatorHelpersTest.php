<?php

/**
 * QualityAuditEvaluator helpers: a rule that is no array is not scored, a member that is no object has no data.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Quality;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Quality\QualityAuditEvaluator;
use OCA\OpenRegister\Service\Quality\QualityAuditPass;
use OCA\OpenRegister\Kernel\Contracts\Core\QualityScorerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Quality\QualityAuditEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Quality\QualityAuditPass::class)]
final class QualityAuditEvaluatorHelpersTest extends TestCase {

	/**
	 * Only array rules are scored; a junk rule is skipped.
	 *
	 * @return void
	 */
	public function testAJunkRuleIsNotScored(): void {
		$rule   = ['type' => 'required', 'field' => 'title'];
		$scorer = $this->createMock(QualityScorerInterface::class);
		$scorer->expects($this->once())->method('score')->with(['a' => 1], [$rule], $this->isInstanceOf(DateTimeImmutable::class))->willReturn(0.0);

		$failed = (new \ReflectionMethod(QualityAuditEvaluator::class, 'failedRules'))
			->invoke(
				new QualityAuditEvaluator($scorer),
				['a' => 1],
				new QualityAuditPass(audit: ['rules' => ['junk', $rule]], now: new DateTimeImmutable(), startedBy: 'admin')
			);

		$this->assertSame([QualityAuditEvaluator::ruleLabel($rule)], $failed);
	}//end testAJunkRuleIsNotScored()

	/**
	 * A population member that is neither an entity nor an array has no data.
	 *
	 * @return void
	 */
	public function testAScalarMemberHasNoData(): void {
		$data = (new \ReflectionMethod(QualityAuditEvaluator::class, 'dataOf'))
			->invoke(new QualityAuditEvaluator($this->createMock(QualityScorerInterface::class)), 'member');

		$this->assertSame([], $data);
	}//end testAScalarMemberHasNoData()
}//end class
