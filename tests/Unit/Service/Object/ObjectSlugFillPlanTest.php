<?php

/**
 * Unit tests for the slug plan one backfill run builds.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\ObjectSlugBackfillRequest;
use OCA\OpenRegister\Service\Object\ObjectSlugFillPlan;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugDecision;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugScope;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugWant;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObjectSlugFillPlan::class)]
#[UsesClass(ObjectSlugBackfillRequest::class)]
#[UsesClass(ObjectSlugDecision::class)]
#[UsesClass(ObjectSlugScope::class)]
#[UsesClass(ObjectSlugWant::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
final class ObjectSlugFillPlanTest extends TestCase {

	/** @var ObjectSlugHandler&MockObject */
	private ObjectSlugHandler $handler;

	/** @var list<bool> The log flag of every decision the plan asked for. */
	private array $logged = [];

	protected function setUp(): void {
		parent::setUp();
		$this->handler = $this->createMock(ObjectSlugHandler::class);
		$this->handler->method('foldKey')->willReturnCallback(static fn (string $slug): string => strtolower($slug));
		// The real rule without the suffix: the wanted slug when nobody else holds it, else null.
		$this->handler->method('decide')->willReturnCallback(
			function (ObjectSlugDecision $decision): ?string {
				$this->logged[] = $decision->log;
				if (($decision->holderOf)($decision->want->slug) === null) {
					return $decision->want->slug;
				}

				return null;
			}
		);
	}

	private function plan(bool $dryRun = false): ObjectSlugFillPlan {
		$request = new ObjectSlugBackfillRequest(register: new Register(), schema: new Schema(), dryRun: $dryRun);
		return new ObjectSlugFillPlan(slugHandler: $this->handler, request: $request);
	}

	/**
	 * @param string      $uuid      The object.
	 * @param string|null $candidate Its candidate slug.
	 *
	 * @return array<string, mixed>
	 */
	private static function row(string $uuid, ?string $candidate): array {
		return ['id' => 1, 'uuid' => $uuid, 'slug' => null, 'created' => '2026-01-01', 'candidate' => $candidate];
	}

	public function testAFreeCandidateIsAssignedAndCounted(): void {
		$result = $this->plan()->over([self::row('u1', 'alpha')], []);

		$this->assertSame([['uuid' => 'u1', 'old' => null, 'new' => 'alpha']], $result['plan']);
		$this->assertSame(1, $result['assigned']);
		$this->assertSame(0, $result['collisions']);
		$this->assertSame(0, $result['unchanged']);
	}

	public function testARowWithoutACandidateStaysUnchanged(): void {
		$result = $this->plan()->over([self::row('u1', null)], []);

		$this->assertSame([], $result['plan']);
		$this->assertSame(1, $result['unchanged']);
		$this->assertSame(0, $result['assigned']);
		$this->assertSame([], $this->logged);
	}

	public function testASlugHeldByAnotherObjectIsACollisionAndNotPlanned(): void {
		$result = $this->plan()->over([self::row('u1', 'alpha')], ['alpha' => ['other']]);

		$this->assertSame([], $result['plan']);
		$this->assertSame(1, $result['collisions']);
		$this->assertSame(0, $result['assigned']);
	}

	public function testTheObjectHoldingTheSlugItselfIsNotACollision(): void {
		$result = $this->plan()->over([self::row('u1', 'alpha')], ['alpha' => ['u1']]);

		$this->assertSame(1, $result['assigned']);
		$this->assertSame(0, $result['collisions']);
	}

	public function testASlugPlannedEarlierInTheRunCountsAsTaken(): void {
		$result = $this->plan()->over([self::row('u1', 'alpha'), self::row('u2', 'alpha')], []);

		$this->assertSame([['uuid' => 'u1', 'old' => null, 'new' => 'alpha']], $result['plan']);
		$this->assertSame(1, $result['assigned']);
		$this->assertSame(1, $result['collisions']);
	}

	public function testSlugsAreComparedCaseFolded(): void {
		$result = $this->plan()->over([self::row('u1', 'Alpha'), self::row('u2', 'ALPHA')], ['beta' => ['x']]);

		$this->assertSame(1, $result['assigned']);
		$this->assertSame(1, $result['collisions']);
		$this->assertSame('Alpha', $result['plan'][0]['new']);
	}

	public function testCollisionsAreLoggedUnlessTheRunIsADryRun(): void {
		$this->plan(dryRun: false)->over([self::row('u1', 'alpha')], []);
		$this->plan(dryRun: true)->over([self::row('u2', 'beta')], []);

		$this->assertSame([true, false], $this->logged);
	}
}
