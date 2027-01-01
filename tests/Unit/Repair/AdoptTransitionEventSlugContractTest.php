<?php

/**
 * Tests for the repair step that records the transition-event slug contract.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Repair\AdoptTransitionEventSlugContract;
use OCA\OpenRegister\Service\Lifecycle\TransitionEventScope;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * An instance that never chose gets `yes` written down; a chosen value is kept.
 */
class AdoptTransitionEventSlugContractTest extends TestCase {

	/**
	 * Never set: the step writes `yes` and tells the admin how to opt out.
	 *
	 * @return void
	 */
	public function testUnsetFlagIsWrittenAsYes(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('hasKey')->with('openregister', TransitionEventScope::SLUG_CONTRACT_FLAG)->willReturn(false);
		$config->expects($this->once())->method('setValueString')
			->with('openregister', TransitionEventScope::SLUG_CONTRACT_FLAG, 'yes');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with($this->stringContains('--value=no'));

		(new AdoptTransitionEventSlugContract($config))->run($output);
	}//end testUnsetFlagIsWrittenAsYes()

	/**
	 * Opted out before the upgrade: the step keeps `no` and writes nothing.
	 *
	 * @return void
	 */
	public function testAChosenValueIsKept(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('hasKey')->willReturn(true);
		$config->method('getValueString')->willReturn('no');
		$config->expects($this->never())->method('setValueString');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with($this->stringContains('left unchanged'));

		(new AdoptTransitionEventSlugContract($config))->run($output);
	}//end testAChosenValueIsKept()

	/**
	 * The step is named for the `occ upgrade` output.
	 *
	 * @return void
	 */
	public function testTheStepIsNamedForTheUpgradeOutput(): void {
		$this->assertSame(
			'Record the slug contract of ObjectTransitionedEvent',
			(new AdoptTransitionEventSlugContract($this->createMock(IAppConfig::class)))->getName()
		);
	}//end testTheStepIsNamedForTheUpgradeOutput()
}//end class
