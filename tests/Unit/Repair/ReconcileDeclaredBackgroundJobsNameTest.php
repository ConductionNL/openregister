<?php

/**
 * ReconcileDeclaredBackgroundJobs names itself for occ.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Repair\ReconcileDeclaredBackgroundJobs;
use OCA\OpenRegister\Repair\Support\DeclaredJobSources;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\BackgroundJob\IJobList;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The step name; the reconciliation itself is covered by the golden test.
 */
class ReconcileDeclaredBackgroundJobsNameTest extends TestCase {

	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}

	/**
	 * Every way info.xml can declare nothing, as the shadow overrides that produce it.
	 *
	 * @return array<string, array{0: array<string, callable>}>
	 */
	public static function infoXmlDeclaringNothing(): array {
		$isInfoXml = static fn (array $args): bool => str_ends_with((string)$args[0], '/appinfo/info.xml');

		return [
			'info.xml is absent' => [[
				'file_exists' => static fn (array $args, callable $real): mixed => $isInfoXml($args) ? false : $real(...$args),
			]],
			'info.xml cannot be read' => [[
				'file_get_contents' => static fn (array $args, callable $real): mixed => $isInfoXml($args) ? false : $real(...$args),
			]],
			'info.xml has no background-jobs element' => [[
				'file_get_contents' => static fn (array $args, callable $real): mixed => $isInfoXml($args) ? '<info><id>openregister</id></info>' : $real(...$args),
			]],
		];
	}

	/**
	 * With no job declared, the step says so and never touches the job list.
	 *
	 * @param array<string, callable> $overrides Function name => override.
	 *
	 */
	#[DataProvider('infoXmlDeclaringNothing')]
	public function testNoDeclaredJobIsReportedAndNothingReconciled(array $overrides): void {
		foreach ($overrides as $function => $override) {
			FunctionShadow::override($function, $override);
		}

		$jobList = $this->createMock(IJobList::class);
		$jobList->expects($this->never())->method('has');
		$jobList->expects($this->never())->method('add');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')
			->with('[OpenRegister] No <job> declarations found — nothing to reconcile.');

		(new ReconcileDeclaredBackgroundJobs(
			new DeclaredJobSources($jobList, $this->createMock(ContainerInterface::class)),
			$this->createMock(LoggerInterface::class)
		))->run($output);
	}

	public function testTheStepNameIsWhatOccPrints(): void {
		$step = new ReconcileDeclaredBackgroundJobs(
			new DeclaredJobSources($this->createMock(IJobList::class), $this->createMock(ContainerInterface::class)),
			$this->createMock(LoggerInterface::class)
		);

		$this->assertSame(
			'Register OpenRegister background jobs declared in info.xml but missing from the job list',
			$step->getName()
		);
	}

	/**
	 * An info.xml that cannot be read yields false, not a parse of an empty string.
	 */
	public function testAnUnreadableInfoXmlParsesToFalse(): void {
		$parse = new \ReflectionMethod(ReconcileDeclaredBackgroundJobs::class, 'parsedInfoXml');

		set_error_handler(static fn (): bool => true);
		try {
			$result = $parse->invoke(null, sys_get_temp_dir() . '/cov5-no-such-dir/info.xml');
		} finally {
			restore_error_handler();
		}

		$this->assertFalse($result);
	}

	/**
	 * A readable but malformed info.xml also yields false.
	 */
	public function testAMalformedInfoXmlParsesToFalse(): void {
		$path = tempnam(sys_get_temp_dir(), 'cov5');
		file_put_contents($path, '<info><background-jobs>');
		$parse = new \ReflectionMethod(ReconcileDeclaredBackgroundJobs::class, 'parsedInfoXml');

		try {
			$this->assertFalse($parse->invoke(null, $path));
		} finally {
			unlink($path);
		}
	}
}
