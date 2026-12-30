<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of ObjectSlugLog (the warning text and context per outcome:
 * collision per write path, suffixed instead, ignored client slug, register
 * unresolved and lookup failed), TemporalCalculations (materialised specs and
 * expressions that read `now` at any depth) and AnalyticsSeriesDraft copies.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\AnalyticsSeriesDraft;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\TemporalCalculations;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugClash;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugLog;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugScope;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugWant;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugLog::class)]
#[CoversClass(\OCA\OpenRegister\Service\Calculation\TemporalSweep\TemporalCalculations::class)]
#[CoversClass(\OCA\OpenRegister\Service\AnalyticsSeriesDraft::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugClash::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugWant::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class SlugLogTemporalAndSeriesDraftTest extends TestCase {

	/**
	 * Logged warnings as [message, context].
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $logged = [];

	private function log(): ObjectSlugLog {
		$logged = &$this->logged;
		$logger = new class($logged) extends AbstractLogger {

			public function __construct(private array &$logged) {
			}//end __construct()

			public function log($level, string|\Stringable $message, array $context = []): void {
				$this->logged[] = [$level . ': ' . $message, $context];
			}//end log()
		};
		return new ObjectSlugLog($logger);
	}//end log()

	private function want(string $path): ObjectSlugWant {
		$register = new Register();
		$register->setId(2);
		$register->setSlug('people');
		$schema = new Schema();
		$schema->setId(5);
		$schema->setSlug('person');
		return new ObjectSlugWant('anna', new ObjectSlugScope($register, $schema), 'u-1', $path);
	}//end want()

	private function scopeContext(string $path): array {
		return ['app' => 'openregister', 'path' => $path, 'registerId' => 2, 'registerSlug' => 'people', 'schemaId' => 5, 'schemaSlug' => 'person'];
	}//end scopeContext()

	public function testCollisionNamesTheOutcomePerWritePath(): void {
		$log  = $this->log();
		$held = 'warning: [ObjectSlug] Slug "anna" is already held by object u-9 in register people (2) / schema person (5); object u-1 ';
		$outcomes = [
			'backfill' => 'gets no slug from the backfill',
			'restore'  => 'was restored without a slug',
			'seed'     => 'was seeded without a slug',
			'move'     => 'was moved without a slug',
			'single'   => 'was saved without a slug',
		];
		foreach (array_keys($outcomes) as $path) {
			$log->collision(new ObjectSlugClash($this->want($path), 'u-9', null));
		}
		$log->collision(new ObjectSlugClash($this->want('single'), 'u-9', 'anna-2'));

		foreach (array_values($outcomes) as $index => $outcome) {
			$this->assertSame($held . $outcome, $this->logged[$index][0]);
		}
		$this->assertSame($held . 'was saved without a slug (suffixed "anna-2" also taken)', $this->logged[5][0]);
		$this->assertSame(
			$this->scopeContext('seed') + ['slug' => 'anna', 'objectUuid' => 'u-1', 'holderUuid' => 'u-9'],
			$this->logged[2][1]
		);
	}//end testCollisionNamesTheOutcomePerWritePath()

	public function testSuffixedInsteadAndIgnoredClientSlug(): void {
		$log = $this->log();
		$log->suffixedInstead(new ObjectSlugClash($this->want('single'), 'u-9', 'anna-2'));
		$log->ignoredClientSlug($this->want('single'), 'bob');

		$this->assertSame(
			'warning: [ObjectSlug] Slug "anna" is already held by object u-9 in register people (2) / schema person (5); '
			. 'object u-1 got the suffixed slug "anna-2" instead (single)',
			$this->logged[0][0]
		);
		$this->assertSame(
			$this->scopeContext('single') + ['slug' => 'anna', 'objectUuid' => 'u-1', 'holderUuid' => 'u-9', 'suffixedSlug' => 'anna-2'],
			$this->logged[0][1]
		);
		$this->assertSame(
			'warning: [ObjectSlug] Ignored client slug "bob" for object u-1 in register people (2) / schema person (5): slug "anna" is frozen',
			$this->logged[1][0]
		);
		$this->assertSame($this->scopeContext('single') + ['slug' => 'bob', 'objectUuid' => 'u-1', 'frozenSlug' => 'anna'], $this->logged[1][1]);
	}//end testSuffixedInsteadAndIgnoredClientSlug()

	public function testRegisterUnresolvedAndLookupFailed(): void {
		$log = $this->log();
		$log->registerUnresolved($this->want('move'));
		$log->registerLookupFailed('7', 'not found');

		$this->assertSame(
			'warning: [ObjectSlug] Slug "anna" for object u-1 (schema person) was not written: its register did not resolve, '
			. 'so uniqueness could not be checked',
			$this->logged[0][0]
		);
		$this->assertSame(
			['app' => 'openregister', 'path' => 'single', 'registerId' => null, 'registerSlug' => null, 'schemaId' => 5, 'schemaSlug' => 'person',
				'slug' => 'anna', 'objectUuid' => 'u-1'],
			$this->logged[0][1]
		);
		$this->assertSame(
			['warning: [ObjectSlug] Could not resolve register 7 for the slug check: not found', ['app' => 'openregister']],
			$this->logged[1]
		);
	}//end testRegisterUnresolvedAndLookupFailed()

	public function testMaterialisedKeepsOnlyExplicitlyMaterialisedSpecs(): void {
		$calcs  = new TemporalCalculations();
		$schema = new Schema();
		$this->assertSame([], $calcs->materialised($schema));

		$schema->setConfiguration(['x-openregister-calculations' => 'age']);
		$this->assertSame([], $calcs->materialised($schema));

		$schema->setConfiguration(
			[
				'x-openregister-calculations' => [
					'age'   => ['materialise' => true, 'expression' => 'now'],
					'total' => ['materialise' => 'true'],
					'sum'   => ['expression' => 'x'],
					7       => ['materialise' => true],
					'bad'   => 'materialise',
				],
			]
		);
		$this->assertSame(['age' => ['materialise' => true, 'expression' => 'now'], '7' => ['materialise' => true]], $calcs->materialised($schema));
	}//end testMaterialisedKeepsOnlyExplicitlyMaterialisedSpecs()

	public function testAnyTemporalFindsNowAtAnyDepth(): void {
		$calcs = new TemporalCalculations();

		$this->assertFalse($calcs->anyTemporal([]));
		$this->assertTrue($calcs->anyTemporal([['expression' => 'now']]));
		$this->assertFalse($calcs->anyTemporal([['expression' => 'NOW'], ['expression' => 'nowhere'], 'now', ['other' => 'now']]));
		$this->assertTrue($calcs->anyTemporal([['expression' => ['now' => []]]]));
		$this->assertTrue($calcs->anyTemporal([['expression' => 'x'], ['expression' => ['-' => [['var' => 'born'], ['now' => null]]]]]));
		$this->assertTrue($calcs->anyTemporal([['expression' => ['diff' => ['a', ['b', 'now']]]]]));
		$this->assertFalse($calcs->anyTemporal([['expression' => ['diff' => ['a', 3, null, ['var' => 'today']]]]]));
	}//end testAnyTemporalFindsNowAtAnyDepth()

	public function testSeriesDraftCopiesLeaveTheOriginal(): void {
		$draft = new AnalyticsSeriesDraft('cases-per-month', null);
		$this->assertSame([[], [], 'line', 'private'], [$draft->labels(), $draft->datasets(), $draft->chartType(), $draft->visibility()]);
		$this->assertSame([null, null], [$draft->registerId(), $draft->schemaId()]);

		$full = $draft->withData(['jan'], [['data' => [3]]])->shownAs('bar', 'public')->inScope(2, 5);
		$this->assertSame(
			[['jan'], [['data' => [3]]], 'bar', 'public', 2, 5],
			[$full->labels(), $full->datasets(), $full->chartType(), $full->visibility(), $full->registerId(), $full->schemaId()]
		);
		$this->assertSame([[], 'line', null], [$draft->labels(), $draft->chartType(), $draft->registerId()]);
		$this->assertSame(['cases-per-month', null], [$full->seriesKey, $full->title]);
	}//end testSeriesDraftCopiesLeaveTheOriginal()
}//end class
