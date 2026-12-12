<?php

/**
 * A held change whose object was removed and replaced by another one with the same `where`:
 * following it makes the change on the new object and never writes the removed one again.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetValues;
use OCA\OpenRegister\Tests\Unit\Service\ExampleSet\Fake\FakeExampleSetStore;
use PHPUnit\Framework\TestCase;

class ExampleSetChangesReplacedTargetTest extends TestCase {
	private const TYPE = 'site portal';

	/** @var FakeExampleSetStore The store under test. */
	private FakeExampleSetStore $store;

	/** @var ExampleSetChanges The changes under test. */
	private ExampleSetChanges $changes;

	/** @var array<string, mixed> The declared change. */
	private array $change = [
		'register' => 'site',
		'schema'   => 'portal',
		'where'    => ['slug' => 'p'],
		'set'      => ['label' => 'Met je account'],
		'append'   => ['modes' => 'nextcloud'],
	];

	protected function setUp(): void {
		$this->store   = new FakeExampleSetStore();
		$this->changes = new ExampleSetChanges($this->store, new ExampleSetValues());
		$this->store->offer('site', 'portal');
	}

	private function context(): array {
		return ['cast' => [], 'objects' => [], 'today' => new DateTimeImmutable('2026-12-03', new DateTimeZone('Europe/Amsterdam'))];
	}

	/**
	 * The entry the first install held, after its object was removed and a fresh one installed in its place.
	 *
	 * @return array{0: array<string, mixed>, 1: string, 2: string} The held entry, the removed id, the new id.
	 */
	private function replacedAfterInstall(): array {
		$old      = $this->store->seed('site', 'portal', ['slug' => 'p', 'label' => '', 'modes' => ['public']]);
		$resolved = $this->changes->resolve($this->change, $this->context());
		$entry    = (array) $this->changes->apply($this->change, $resolved)['entry'];

		unset($this->store->rows[self::TYPE][$old]);
		$new = $this->store->seed('site', 'portal', ['slug' => 'p', 'label' => '', 'modes' => ['public']]);

		return [$entry, $old, $new];
	}

	public function testRefreshMakesTheChangeOnTheObjectThatTookTheRemovedOnesPlace(): void {
		[$entry, $old, $new] = $this->replacedAfterInstall();

		$made = $this->changes->follow($this->change, $entry, $this->context(), true);

		$this->assertSame('', $made['error']);
		$this->assertTrue($made['wrote']);
		$this->assertSame($new, $made['entry']['id']);
		$this->assertArrayNotHasKey($old, $this->store->rows[self::TYPE], 'the removed object is not written again');
		$this->assertSame('Met je account', $this->store->rows[self::TYPE][$new]['label']);
		$this->assertSame(['public', 'nextcloud'], $this->store->rows[self::TYPE][$new]['modes']);
	}

	public function testAnInstallWithoutRefreshAlsoMovesTheHeldEntry(): void {
		[$entry, $old, $new] = $this->replacedAfterInstall();

		$made = $this->changes->follow($this->change, $entry, $this->context(), false);

		$this->assertSame($new, $made['entry']['id']);
		$this->assertArrayNotHasKey($old, $this->store->rows[self::TYPE]);
		$this->assertSame(['public', 'nextcloud'], $this->store->rows[self::TYPE][$new]['modes']);
	}

	public function testANewObjectThatAlreadyCarriesTheChangeIsHeldWithoutAWrite(): void {
		[$entry, , $new] = $this->replacedAfterInstall();
		$this->store->rows[self::TYPE][$new]['label'] = 'Met je account';
		$this->store->rows[self::TYPE][$new]['modes'] = ['public', 'nextcloud'];
		$updates = $this->store->updates;

		$made = $this->changes->follow($this->change, $entry, $this->context(), true);

		$this->assertFalse($made['wrote']);
		$this->assertSame($new, $made['entry']['id']);
		$this->assertSame($updates, $this->store->updates);
	}

	public function testAWriteRefusedOnTheReplacingObjectKeepsTheHeldEntry(): void {
		[$entry, , $new] = $this->replacedAfterInstall();
		$this->store->appendOnly[self::TYPE] = true;

		$made = $this->changes->follow($this->change, $entry, $this->context(), true);

		$this->assertStringStartsWith('SCHEMA_APPEND_ONLY', $made['error']);
		$this->assertFalse($made['wrote']);
		$this->assertSame($entry, $made['entry'], 'the held entry stays as it was');
		$this->assertSame('', $this->store->rows[self::TYPE][$new]['label']);
	}

	public function testARemovedObjectNothingReplacedStaysHeldAsItWas(): void {
		[$entry, , $new] = $this->replacedAfterInstall();
		unset($this->store->rows[self::TYPE][$new]);

		$made = $this->changes->follow($this->change, $entry, $this->context(), false);

		$this->assertSame(['error' => '', 'entry' => $entry, 'wrote' => false], $made);
		$this->assertSame([], $this->store->rows[self::TYPE]);
	}

	public function testTheSameObjectStillFollowsAsBefore(): void {
		$id       = $this->store->seed('site', 'portal', ['slug' => 'p', 'label' => '', 'modes' => ['public']]);
		$resolved = $this->changes->resolve($this->change, $this->context());
		$entry    = (array) $this->changes->apply($this->change, $resolved)['entry'];

		$made = $this->changes->follow($this->change, $entry, $this->context(), true);

		$this->assertFalse($made['wrote']);
		$this->assertSame($id, $made['entry']['id']);
	}
}
