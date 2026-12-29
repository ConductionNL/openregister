<?php

/**
 * OpenSpecialRightsToEveryone repair step behaviour.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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

use OCA\OpenRegister\Repair\OpenSpecialRightsToEveryone;
use OCA\OpenRegister\Repair\Support\SpecialRightsStore;
use OCA\OpenRegister\Service\Rbac\OrganisationSpecialRightsInterface;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The step opens every default-open right once, reports it, and never throws.
 *
 *
 * @spec openspec/specs/organisation-special-rights/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Repair\OpenSpecialRightsToEveryone::class)]
#[UsesClass(\OCA\OpenRegister\Repair\Support\SpecialRightsStore::class)]
class OpenSpecialRightsToEveryoneRunTest extends TestCase {

	/**
	 * A finished run sets the done flag and reports the totals.
	 *
	 * @return void
	 */
	public function testFinishedRunSetsFlagAndReportsTotals(): void {
		$rights = $this->createMock(OrganisationSpecialRightsInterface::class);
		$rights->method('openToEveryoneInEveryOrganisation')->willReturn(['changed' => 2, 'organisations' => 3]);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueBool')->willReturn(false);
		$config->expects($this->once())->method('setValueBool')->with('openregister', OpenSpecialRightsToEveryone::DONE_KEY, true);
		$output = $this->createMock(IOutput::class);
		$count  = count(OrganisationSpecialRightsInterface::OPEN_BY_DEFAULT);
		$output->expects($this->once())->method('info')->with($this->stringContains(sprintf('under %d special right list(s) across 3 organisation(s)', 2 * $count)));

		(new OpenSpecialRightsToEveryone(new SpecialRightsStore($rights, $config), $this->createMock(LoggerInterface::class)))->run($output);
	}

	/**
	 * A failure warns, logs, and leaves the flag unset so the next upgrade finishes it.
	 *
	 * @return void
	 */
	public function testFailureWarnsAndLeavesFlagUnset(): void {
		$rights = $this->createMock(OrganisationSpecialRightsInterface::class);
		$rights->method('openToEveryoneInEveryOrganisation')->willThrowException(new RuntimeException('boom'));
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueBool')->willReturn(false);
		$config->expects($this->never())->method('setValueBool');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with($this->stringContains('boom'));
		$output->expects($this->never())->method('info');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		(new OpenSpecialRightsToEveryone(new SpecialRightsStore($rights, $config), $logger))->run($output);
	}

	/**
	 * Once the flag is set the step does nothing.
	 *
	 * @return void
	 */
	public function testAlreadyDoneDoesNothing(): void {
		$rights = $this->createMock(OrganisationSpecialRightsInterface::class);
		$rights->expects($this->never())->method('openToEveryoneInEveryOrganisation');
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueBool')->willReturn(true);

		(new OpenSpecialRightsToEveryone(new SpecialRightsStore($rights, $config), $this->createMock(LoggerInterface::class)))->run($this->createMock(IOutput::class));
	}
}
