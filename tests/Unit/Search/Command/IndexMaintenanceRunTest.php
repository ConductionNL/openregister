<?php

/**
 * IndexMaintenanceRunTest: the options of an index maintenance command, read once.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Command;

use OCA\OpenRegister\Search\Command\IndexMaintenanceRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\NullOutput;

#[CoversClass(\OCA\OpenRegister\Search\Command\IndexMaintenanceRun::class)]
class IndexMaintenanceRunTest extends TestCase {

	/**
	 * A run over the given options.
	 *
	 * @param array<string, mixed> $options The options.
	 *
	 * @return IndexMaintenanceRun
	 */
	private static function runWith(array $options): IndexMaintenanceRun {
		$definition = new InputDefinition(
			[
				new InputOption('apply', null, InputOption::VALUE_NONE),
				new InputOption('register', null, InputOption::VALUE_REQUIRED),
				new InputOption('file', null, InputOption::VALUE_REQUIRED),
			]
		);

		return new IndexMaintenanceRun(input: new ArrayInput($options, $definition), output: new NullOutput());
	}//end runWith()

	/**
	 * Without options the run is a dry run over every register, with no file.
	 *
	 * @return void
	 */
	public function testDefaults(): void {
		$run = self::runWith([]);

		$this->assertFalse($run->apply());
		$this->assertNull($run->registerId());
		$this->assertNull($run->file());
	}//end testDefaults()

	/**
	 * The options are read typed: apply as a boolean, the register as an id, the file as a path.
	 *
	 * @return void
	 */
	public function testOptionsAreReadTyped(): void {
		$run = self::runWith(['--apply' => true, '--register' => '12', '--file' => '/tmp/report.json']);

		$this->assertTrue($run->apply());
		$this->assertSame(12, $run->registerId());
		$this->assertSame('/tmp/report.json', $run->file());
	}//end testOptionsAreReadTyped()
}//end class
