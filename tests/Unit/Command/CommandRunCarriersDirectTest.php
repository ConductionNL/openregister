<?php

/**
 * Direct tests for the rematerialise and schema-dedup run carriers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Command;

use OCA\OpenRegister\Command\RematerialiseRun;
use OCA\OpenRegister\Command\SchemaDedupRun;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * A rematerialise run reads its calculations from the schema and fails with a non-zero exit; a dedup run says what it would do.
 */
#[CoversClass(\OCA\OpenRegister\Command\RematerialiseRun::class)]
#[CoversClass(\OCA\OpenRegister\Command\SchemaDedupRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
class CommandRunCarriersDirectTest extends TestCase {
	private function rematerialise(array $configuration, ?BufferedOutput $output = null): RematerialiseRun {
		$schema = new Schema();
		$schema->setConfiguration($configuration);
		return new RematerialiseRun(new RegisterSchema(new Register(), $schema), $output ?? new BufferedOutput());
	}

	public function testTheCalculationsAreSplitIntoMaterialisedAndFallbacks(): void {
		$run = $this->rematerialise(
			[
				'x-openregister-calculations' => [
					'total' => ['materialise' => true],
					'age'   => ['fallback' => true],
					'both'  => ['materialise' => true, 'fallback' => true],
					'loose' => ['materialise' => 'yes', 'fallback' => 1],
					'bad'   => 'not a spec',
				],
				'x-openregister-references'     => [['property' => 'owner']],
				'x-openregister-aggregate-refs' => [],
			]
		);

		$this->assertSame(['total', 'both'], array_keys($run->materialised));
		$this->assertSame(['age', 'both'], array_keys($run->fallbacks()));
		$this->assertCount(5, $run->calculations);
		$this->assertSame([['property' => 'owner']], $run->referenceSpecs);
		$this->assertNull($run->aggregateSpecs);
	}

	public function testASchemaWithoutCalculationsHasNone(): void {
		$run = $this->rematerialise(['x-openregister-calculations' => 'nope']);
		$this->assertSame([], $run->calculations);
		$this->assertSame([], $run->fallbacks());
		$this->assertNull($run->referenceSpecs);
	}

	public function testAFailureIsCountedRecordedAndOptionallyPrinted(): void {
		$output = new BufferedOutput();
		$run    = $this->rematerialise([], $output);
		$this->assertSame(Command::SUCCESS, $run->exitCode());

		$run->fail('u-1', 'invalid');
		$this->assertSame(Command::FAILURE, $run->exitCode());
		$run->fail('u-2', 'locked', 'Object u-2 is locked');

		$this->assertSame(2, $run->failed);
		$this->assertSame([['id' => 'u-1', 'reason' => 'invalid'], ['id' => 'u-2', 'reason' => 'locked']], $run->failures);
		$this->assertSame("Object u-2 is locked\n", $output->fetch());
		$this->assertSame(Command::FAILURE, $run->exitCode());
	}

	public function testTheDedupSummarySaysWhetherItSplitOrWould(): void {
		$tally = ['split' => 3, 'failed' => 1];
		$this->assertSame("\nWould split 3 register/schema pair(s); 1 failure(s).", (new SchemaDedupRun(new BufferedOutput(), false))->summaryLine($tally));
		$this->assertSame("\nSplit 3 register/schema pair(s); 1 failure(s).", (new SchemaDedupRun(new BufferedOutput(), true))->summaryLine($tally));
	}
}
