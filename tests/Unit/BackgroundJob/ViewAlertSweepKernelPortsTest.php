<?php

/**
 * ViewAlertSweepJob reaches view alerts through Kernel contracts only.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\Support\ViewAlertSweepSources;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewAlertsInterface;
use OCA\OpenRegister\Kernel\Contracts\ViewAlertInterface;
use OCA\OpenRegister\Service\View\ViewAlert;
use OCA\OpenRegister\Service\View\ViewAlertDeclarations;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The sweep job lives in Search and the alert rule in Core. The job reads a
 * declaration through ViewAlertsInterface and judges it through
 * ViewAlertInterface, so it never names the Core value class.
 */
class ViewAlertSweepKernelPortsTest extends TestCase {

	/**
	 * Neither the job nor its sources bundle names the Core ViewAlert class.
	 *
	 * @return void
	 */
	public function testTheSweepNamesNoCoreAlertClass(): void {
		$root = dirname(__DIR__, 3).'/lib/BackgroundJob/';
		foreach (['ViewAlertSweepJob.php', 'Support/ViewAlertSweepSources.php'] as $file) {
			$code = (string)file_get_contents($root.$file);
			self::assertStringNotContainsString(needle: 'Service\\View\\ViewAlert;', haystack: $code, message: $file);
			self::assertStringNotContainsString(needle: 'ViewAlert::', haystack: $code, message: $file);
		}
	}//end testTheSweepNamesNoCoreAlertClass()

	/**
	 * The sources bundle carries the alert reader as its Kernel contract.
	 *
	 * @return void
	 */
	public function testTheSourcesCarryTheAlertReaderContract(): void {
		$params = (new ReflectionClass(ViewAlertSweepSources::class))->getConstructor()->getParameters();
		$types  = [];
		foreach ($params as $param) {
			$types[$param->getName()] = (string)$param->getType();
		}

		self::assertSame(expected: ViewAlertsInterface::class, actual: $types['alerts']);
	}//end testTheSourcesCarryTheAlertReaderContract()

	/**
	 * The contract's ARMED literal is ViewAlert's, so the job's default state is unchanged.
	 *
	 * @return void
	 */
	public function testTheArmedLiteralMatchesTheCoreClass(): void {
		self::assertSame(expected: ViewAlert::ARMED, actual: ViewAlertsInterface::ARMED);
	}//end testTheArmedLiteralMatchesTheCoreClass()

	/**
	 * A parsed alert is due through the Kernel read interface exactly as the Core class decides.
	 *
	 * @return void
	 */
	public function testAParsedAlertIsDueThroughTheReadInterface(): void {
		$alert = (new ViewAlertDeclarations())->parse(raw: ['operator' => 'gte', 'threshold' => 20, 'recipients' => ['teamlead'], 'every' => 900]);

		self::assertInstanceOf(expected: ViewAlertInterface::class, actual: $alert);
		self::assertTrue(condition: $alert->isDue(lastEvaluated: null, now: 10000));
		self::assertFalse(condition: $alert->isDue(lastEvaluated: 9500, now: 10000));
		self::assertTrue(condition: $alert->isDue(lastEvaluated: 9100, now: 10000));
	}//end testAParsedAlertIsDueThroughTheReadInterface()
}//end class
