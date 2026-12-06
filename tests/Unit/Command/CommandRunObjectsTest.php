<?php

/**
 * The run objects console commands and the destruction check build for one pass
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

use Error;
use OCA\OpenRegister\BackgroundJob\Support\DestructionCheckRun;
use OCA\OpenRegister\Command\AdoptionRun;
use OCA\OpenRegister\Command\PlannedSchemaSplit;
use OCA\OpenRegister\Command\PurgeRun;
use OCA\OpenRegister\Command\RetiredSlugRows;
use OCA\OpenRegister\Command\SharedSchemaSplitRun;
use OCA\OpenRegister\Command\Support\PurgeSwitches;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\RetentionServiceInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * A command's run object keeps what the command was started with, cannot have
 * that changed halfway, and starts its counts at zero.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class CommandRunObjectsTest extends TestCase {

	/**
	 * Every run object without a direct test, built with sample values, the
	 * fields the constructor sets and the counters it starts at.
	 *
	 * @return array<string, array{0: callable(): object, 1: list<string>, 2: array<string, mixed>}>
	 */
	public static function runObjects(): array {
		return [
			'purge switches'       => [
				static fn (): object => new PurgeSwitches(force: true, apply: false),
				['force', 'apply'],
				[],
			],
			'purge run'            => [
				static fn (): object => new PurgeRun(new PurgeSwitches(force: false, apply: true), new BufferedOutput()),
				['switches', 'output'],
				[],
			],
			'planned schema split' => [
				static fn (): object => new PlannedSchemaSplit(['schema' => 12, 'registers' => [3, 4]], 4),
				['entry', 'registerId'],
				[],
			],
			'shared schema split'  => [
				static fn (): object => new SharedSchemaSplitRun(new BufferedOutput(), true),
				['output', 'strict'],
				['split' => 0, 'failed' => 0],
			],
			'retired slug rows'    => [
				static fn (): object => new RetiredSlugRows('zaaktype', [new Schema(), new Schema()]),
				['slug', 'schemas'],
				[],
			],
			'adoption'             => [
				static fn (): object => new AdoptionRun(new BufferedOutput(), true),
				['output', 'dryRun'],
				['existing' => [], 'tally' => ['adopted' => 0, 'merged' => 0, 'skipped' => 0, 'failed' => 0]],
			],
		];
	}//end runObjects()

	/**
	 * What the command was started with cannot be changed halfway: every
	 * constructor field is read-only.
	 *
	 * @param callable(): object   $build    Builds the run.
	 * @param list<string>         $readOnly The constructor fields.
	 * @param array<string, mixed> $counters The counters and their start.
	 *
	 * @return void
	 */
	#[DataProvider('runObjects')]
	public function testTheStartingValuesAreReadOnly(callable $build, array $readOnly, array $counters): void {
		$reflection = new ReflectionClass($build());

		$this->assertTrue($reflection->isFinal());
		foreach ($readOnly as $field) {
			$this->assertTrue($reflection->getProperty($field)->isReadOnly(), $field.' is read-only');
		}

		foreach (array_keys($counters) as $field) {
			$this->assertFalse($reflection->getProperty($field)->isReadOnly(), $field.' can be counted');
		}
	}//end testTheStartingValuesAreReadOnly()

	/**
	 * A fresh run holds exactly its constructor fields and its counters, the
	 * counters at zero.
	 *
	 * @param callable(): object   $build    Builds the run.
	 * @param list<string>         $readOnly The constructor fields.
	 * @param array<string, mixed> $counters The counters and their start.
	 *
	 * @return void
	 */
	#[DataProvider('runObjects')]
	public function testAFreshRunStartsItsCountsAtZero(callable $build, array $readOnly, array $counters): void {
		$fields = get_object_vars($build());

		$this->assertEqualsCanonicalizing(array_merge($readOnly, array_keys($counters)), array_keys($fields));
		foreach ($counters as $field => $start) {
			$this->assertSame($start, $fields[$field]);
		}
	}//end testAFreshRunStartsItsCountsAtZero()

	/**
	 * The purge run keeps the operator's two switches apart and the output
	 * it reports to.
	 *
	 * @return void
	 */
	public function testAPurgeRunKeepsTheOperatorsSwitches(): void {
		$output = new BufferedOutput();
		$run    = new PurgeRun(new PurgeSwitches(force: true, apply: false), $output);

		$this->assertTrue($run->switches->force);
		$this->assertFalse($run->switches->apply);
		$this->assertSame($output, $run->output);

		$this->expectException(Error::class);
		$run->switches->apply = true;
	}//end testAPurgeRunKeepsTheOperatorsSwitches()

	/**
	 * A plan entry keeps the dedupe service's entry and the register split
	 * off; a retired slug keeps the slug as named and every row under it.
	 *
	 * @return void
	 */
	public function testAPlanEntryAndARetiredSlugKeepWhatTheyWereGiven(): void {
		$entry = ['schema' => 12, 'registers' => [3, 4]];
		$plan  = new PlannedSchemaSplit($entry, 4);

		$this->assertSame($entry, $plan->entry);
		$this->assertSame(4, $plan->registerId);

		$first   = new Schema();
		$second  = new Schema();
		$retired = new RetiredSlugRows('Zaaktype', [$first, $second]);

		$this->assertSame('Zaaktype', $retired->slug);
		$this->assertSame([$first, $second], $retired->schemas);
		$this->assertSame([], (new RetiredSlugRows('gone', []))->schemas);
	}//end testAPlanEntryAndARetiredSlugKeepWhatTheyWereGiven()

	/**
	 * The split and adoption runs count as they go while their console and
	 * mode stay as started.
	 *
	 * @return void
	 */
	public function testSplitAndAdoptionRunsCountAsTheyGo(): void {
		$output = new BufferedOutput();
		$split  = new SharedSchemaSplitRun($output, false);
		$split->split++;
		$split->split++;
		$split->failed++;

		$this->assertSame(2, $split->split);
		$this->assertSame(1, $split->failed);
		$this->assertFalse($split->strict);
		$this->assertSame($output, $split->output);

		$adoption = new AdoptionRun($output, false);
		$adoption->tally['adopted']++;
		$adoption->existing['uuid-1'] = ['name' => 'Gemeente Zuiddrecht'];

		$this->assertFalse($adoption->dryRun);
		$this->assertSame(['adopted' => 1, 'merged' => 0, 'skipped' => 0, 'failed' => 0], $adoption->tally);
		$this->assertSame(['uuid-1' => ['name' => 'Gemeente Zuiddrecht']], $adoption->existing);
	}//end testSplitAndAdoptionRunsCountAsTheyGo()

	/**
	 * The destruction check keeps its logger and retention service read-only
	 * and starts with no archival settings until the run reads them.
	 *
	 * @return void
	 */
	public function testADestructionCheckStartsWithoutSettings(): void {
		$logger    = $this->createMock(LoggerInterface::class);
		$retention = $this->createMock(RetentionServiceInterface::class);
		$run       = new DestructionCheckRun($logger, $retention);

		$this->assertSame([], $run->settings);
		$this->assertSame($logger, $run->logger);
		$this->assertSame($retention, $run->retention);

		$run->settings = ['destructionCheckEnabled' => true];
		$this->assertSame(['destructionCheckEnabled' => true], $run->settings);

		$this->expectException(Error::class);
		$run->logger = $this->createMock(LoggerInterface::class);
	}//end testADestructionCheckStartsWithoutSettings()
}//end class
