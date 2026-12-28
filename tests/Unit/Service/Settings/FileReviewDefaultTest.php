<?php

/**
 * FileReviewDefault: the instance review default a file settings save submits.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Processes\ReviewPolicySettingsInterface;
use OCA\OpenRegister\Service\Settings\FileReviewDefault;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * @covers \OCA\OpenRegister\Service\Settings\FileReviewDefault
 */
final class FileReviewDefaultTest extends TestCase {

	/**
	 * An explicit null clears the default, without asking the review policy.
	 *
	 * @return void
	 */
	public function testNullClearsTheDefault(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$this->assertNull((new FileReviewDefault(container: $container))->submitted(declaration: null));
		$this->assertNull((new FileReviewDefault(container: null))->submitted(declaration: null));
	}//end testNullClearsTheDefault()

	/**
	 * A declaration is stored as the review policy normalises it.
	 *
	 * @return void
	 */
	public function testADeclarationIsNormalisedByTheReviewPolicy(): void {
		$policy = $this->createMock(ReviewPolicySettingsInterface::class);
		$policy->expects($this->once())->method('normalise')->with(['owner' => 'Clerks'])->willReturn(['owner' => 'clerks']);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ReviewPolicySettingsInterface::class)->willReturn($policy);

		$this->assertSame(['owner' => 'clerks'], (new FileReviewDefault(container: $container))->submitted(declaration: ['owner' => 'Clerks']));
	}//end testADeclarationIsNormalisedByTheReviewPolicy()

	/**
	 * Without a container a declaration cannot be checked, so it is refused.
	 *
	 * @return void
	 */
	public function testADeclarationWithoutAReviewPolicyIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		(new FileReviewDefault(container: null))->submitted(declaration: ['owner' => 'clerks']);
	}//end testADeclarationWithoutAReviewPolicyIsRefused()

	/**
	 * A refusal of the review policy is passed on.
	 *
	 * @return void
	 */
	public function testARefusalOfTheReviewPolicyIsPassedOn(): void {
		$policy = $this->createMock(ReviewPolicySettingsInterface::class);
		$policy->method('normalise')->willThrowException(new InvalidArgumentException('nobody can honour this'));
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($policy);

		$this->expectExceptionMessage('nobody can honour this');
		(new FileReviewDefault(container: $container))->submitted(declaration: ['owner' => 'nobody']);
	}//end testARefusalOfTheReviewPolicyIsPassedOn()
}//end class
