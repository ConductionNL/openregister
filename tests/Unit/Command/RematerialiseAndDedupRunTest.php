<?php

/**
 * The per-run state of the rematerialise and schema-dedup commands: which
 * calculations a run materialises or lets an app keep, how failures are
 * counted and kept, the exit code they lead to, and the dedup summary line.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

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
 * RematerialiseRun and SchemaDedupRun.
 */
#[CoversClass(\OCA\OpenRegister\Command\RematerialiseRun::class)]
#[CoversClass(\OCA\OpenRegister\Command\SchemaDedupRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
class RematerialiseAndDedupRunTest extends TestCase {

	private function remat(?array $configuration, ?BufferedOutput $output=null): RematerialiseRun {
		$schema = new Schema();
		$schema->setConfiguration($configuration);

		return new RematerialiseRun(new RegisterSchema(new Register(), $schema), $output ?? new BufferedOutput());
	}//end remat()

	public function testOnlyMaterialisedCalculationsAreMaterialised(): void {
		$run = $this->remat([
			'x-openregister-calculations' => [
				'total'   => ['expression' => 'a + b', 'materialise' => true],
				'label'   => ['expression' => 'name', 'materialise' => false],
				'loose'   => ['expression' => 'x', 'materialise' => 'yes'],
				'plain'   => ['expression' => 'y'],
				'scalar'  => 'not a spec',
			],
		]);

		$this->assertCount(5, $run->calculations);
		$this->assertSame(['total'], array_keys($run->materialised));
	}//end testOnlyMaterialisedCalculationsAreMaterialised()

	public function testOnlyFallbackTrueCalculationsAreFallbacks(): void {
		$run = $this->remat([
			'x-openregister-calculations' => [
				'keep'   => ['expression' => 'a', 'fallback' => true],
				'strict' => ['expression' => 'b', 'fallback' => false],
				'truthy' => ['expression' => 'c', 'fallback' => 1],
				'none'   => ['expression' => 'd'],
				'scalar' => 'e',
			],
		]);

		$this->assertSame(['keep'], array_keys($run->fallbacks()));
	}//end testOnlyFallbackTrueCalculationsAreFallbacks()

	public function testANonArrayCalculationsBlockReadsAsNone(): void {
		$run = $this->remat(['x-openregister-calculations' => 'total']);

		$this->assertSame([], $run->calculations);
		$this->assertSame([], $run->materialised);
		$this->assertSame([], $run->fallbacks());
	}//end testANonArrayCalculationsBlockReadsAsNone()

	public function testASchemaWithoutConfigurationHasNothingToDo(): void {
		$run = $this->remat(null);

		$this->assertSame([], $run->calculations);
		$this->assertNull($run->referenceSpecs);
		$this->assertNull($run->aggregateSpecs);
	}//end testASchemaWithoutConfigurationHasNothingToDo()

	public function testReferenceAndAggregateBlocksAreKeptWhenNonEmpty(): void {
		$references = ['owner' => ['schema' => 'person']];
		$aggregates = ['total' => ['ref' => 'lines', 'sum' => 'amount']];
		$run        = $this->remat([
			'x-openregister-references'     => $references,
			'x-openregister-aggregate-refs' => $aggregates,
		]);

		$this->assertSame($references, $run->referenceSpecs);
		$this->assertSame($aggregates, $run->aggregateSpecs);
	}//end testReferenceAndAggregateBlocksAreKeptWhenNonEmpty()

	public function testEmptyOrScalarReferenceAndAggregateBlocksReadAsNull(): void {
		$run = $this->remat([
			'x-openregister-references'     => [],
			'x-openregister-aggregate-refs' => 'lines',
		]);

		$this->assertNull($run->referenceSpecs);
		$this->assertNull($run->aggregateSpecs);
	}//end testEmptyOrScalarReferenceAndAggregateBlocksReadAsNull()

	public function testTheRunKeepsTheRegisterAndSchemaItWasGiven(): void {
		$register = new Register();
		$schema   = new Schema();
		$run      = new RematerialiseRun(new RegisterSchema($register, $schema), new BufferedOutput());

		$this->assertSame($register, $run->register);
		$this->assertSame($schema, $run->schema);
	}//end testTheRunKeepsTheRegisterAndSchemaItWasGiven()

	public function testARunWithoutFailuresSucceeds(): void {
		$run = $this->remat([]);
		$run->touched = 4;

		$this->assertSame(Command::SUCCESS, $run->exitCode());
	}//end testARunWithoutFailuresSucceeds()

	public function testOneFailureFailsTheRun(): void {
		$run = $this->remat([]);
		$run->fail('u-1', 'save');

		$this->assertSame(1, $run->failed);
		$this->assertSame(Command::FAILURE, $run->exitCode());
	}//end testOneFailureFailsTheRun()

	public function testEachFailureKeepsItsRowAndReasonInOrder(): void {
		$output = new BufferedOutput();
		$run    = $this->remat([], $output);
		$run->fail('u-1', 'forbidden');
		$run->fail('u-2', 'not_found', 'u-2 is gone');

		$this->assertSame(2, $run->failed);
		$this->assertSame(
			[['id' => 'u-1', 'reason' => 'forbidden'], ['id' => 'u-2', 'reason' => 'not_found']],
			$run->failures
		);
		$this->assertSame("u-2 is gone\n", $output->fetch());
	}//end testEachFailureKeepsItsRowAndReasonInOrder()

	public function testAFailureWithoutAMessageWritesNothing(): void {
		$output = new BufferedOutput();
		$run    = $this->remat([], $output);
		$run->fail('u-1', 'calculation');

		$this->assertSame('', $output->fetch());
	}//end testAFailureWithoutAMessageWritesNothing()

	public function testTheDedupSummarySaysWouldSplitOnADryRun(): void {
		$run = new SchemaDedupRun(new BufferedOutput(), false);

		$this->assertSame(
			"\nWould split 3 register/schema pair(s); 1 failure(s).",
			$run->summaryLine(['split' => 3, 'failed' => 1])
		);
	}//end testTheDedupSummarySaysWouldSplitOnADryRun()

	public function testTheDedupSummarySaysSplitWhenApplied(): void {
		$output = new BufferedOutput();
		$run    = new SchemaDedupRun($output, true);

		$this->assertSame(
			"\nSplit 0 register/schema pair(s); 0 failure(s).",
			$run->summaryLine(['split' => 0, 'failed' => 0])
		);
		$this->assertTrue($run->apply);
		$this->assertSame($output, $run->output);
	}//end testTheDedupSummarySaysSplitWhenApplied()
}//end class
