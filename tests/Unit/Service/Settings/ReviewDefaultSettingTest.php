<?php

/**
 * The review default a file settings save stores.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Processes\ReviewPolicySettingsInterface;
use OCA\OpenRegister\Service\Settings\ReviewDefaultSetting;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Settings\ReviewDefaultSetting::class)]
final class ReviewDefaultSettingTest extends TestCase {

	/**
	 * A save without the key keeps a stored declaration, and nothing when none is stored.
	 *
	 * @return void
	 */
	public function testASaveWithoutTheKeyKeepsTheStoredDeclaration(): void {
		$setting = new ReviewDefaultSetting(container: null);

		$this->assertSame(['owner' => 'reviewer'], $setting->toStore(fileData: [], stored: [ReviewDefaultSetting::KEY => ['owner' => 'reviewer']]));
		$this->assertNull($setting->toStore(fileData: [], stored: [ReviewDefaultSetting::KEY => 'not a declaration']));
		$this->assertNull($setting->toStore(fileData: [], stored: []));
	}//end testASaveWithoutTheKeyKeepsTheStoredDeclaration()

	/**
	 * An explicit null clears the declaration.
	 *
	 * @return void
	 */
	public function testAnExplicitNullClearsIt(): void {
		$setting = new ReviewDefaultSetting(container: null);

		$this->assertNull($setting->toStore(fileData: [ReviewDefaultSetting::KEY => null], stored: [ReviewDefaultSetting::KEY => ['owner' => 'reviewer']]));
	}//end testAnExplicitNullClearsIt()

	/**
	 * A declaration cannot be checked without the review policy.
	 *
	 * @return void
	 */
	public function testADeclarationNeedsTheReviewPolicy(): void {
		$this->expectException(InvalidArgumentException::class);

		(new ReviewDefaultSetting(container: null))->toStore(fileData: [ReviewDefaultSetting::KEY => ['owner' => 'reviewer']], stored: []);
	}//end testADeclarationNeedsTheReviewPolicy()

	/**
	 * A declaration is stored as the review policy normalises it.
	 *
	 * @return void
	 */
	public function testADeclarationIsNormalisedByTheReviewPolicy(): void {
		$policy = $this->createMock(ReviewPolicySettingsInterface::class);
		$policy->expects($this->once())->method('normalise')->with(['owner' => 'reviewer'])->willReturn(['owner' => 'reviewer', 'n' => 1]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ReviewPolicySettingsInterface::class)->willReturn($policy);

		$this->assertSame(
			['owner' => 'reviewer', 'n' => 1],
			(new ReviewDefaultSetting(container: $container))->toStore(fileData: [ReviewDefaultSetting::KEY => ['owner' => 'reviewer']], stored: [])
		);
	}//end testADeclarationIsNormalisedByTheReviewPolicy()
}//end class
