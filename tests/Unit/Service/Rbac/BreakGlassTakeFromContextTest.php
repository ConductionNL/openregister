<?php

/**
 * Characterisation of reading a break-glass take back from its trail row.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
 */
declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\BreakGlassMoments;
use OCA\OpenRegister\Service\Rbac\BreakGlassTake;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Which trail contexts read back as a take, and which do not.
 */
#[CoversClass(BreakGlassTake::class)]
#[UsesClass(BreakGlassMoments::class)]
final class BreakGlassTakeFromContextTest extends TestCase {

	/**
	 * A valid context, with some keys changed or (when null) removed.
	 *
	 * @param array<string, mixed> $changes The changes.
	 *
	 * @return array<string, mixed> The context.
	 */
	private static function context(array $changes=[]): array {
		$context = $changes + [
			'grantee' => 'kees',
			'verbs' => ['read', 7, 'update'],
			'takenAt' => '2026-01-01T10:00:00+00:00',
			'until' => '2026-01-01T11:00:00+00:00',
			'chainStart' => '2026-01-01T09:00:00+00:00',
		];
		foreach ($changes as $key => $value) {
			if ($value === null) {
				unset($context[$key]);
			}
		}

		return $context;
	}

	/**
	 * A valid context reads back with only its string verbs.
	 *
	 * @return void
	 */
	public function testAValidContextReadsBackWithOnlyItsStringVerbs(): void {
		$take = BreakGlassTake::fromContext(context: self::context());
		self::assertNotNull(actual: $take);
		self::assertSame(expected: 'kees', actual: $take->grantee);
		self::assertSame(expected: ['read', 'update'], actual: $take->verbs);
		self::assertSame(expected: strtotime(datetime: '2026-01-01T10:00:00+00:00'), actual: $take->takenAt);
		self::assertSame(expected: strtotime(datetime: '2026-01-01T11:00:00+00:00'), actual: $take->until);
		self::assertSame(expected: strtotime(datetime: '2026-01-01T09:00:00+00:00'), actual: $take->chainStart);
	}

	/**
	 * Contexts that are not a take.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function invalidContexts(): array {
		return [
			'not an array' => ['kees'],
			'no grantee' => [self::context(changes: ['grantee' => null])],
			'empty grantee' => [self::context(changes: ['grantee' => ''])],
			'grantee not a string' => [self::context(changes: ['grantee' => 5])],
			'no verbs' => [self::context(changes: ['verbs' => null])],
			'empty verbs' => [self::context(changes: ['verbs' => []])],
			'verbs not a list' => [self::context(changes: ['verbs' => 'read'])],
			'no takenAt' => [self::context(changes: ['takenAt' => null])],
			'until not a moment' => [self::context(changes: ['until' => 'soon'])],
			'until equals takenAt' => [self::context(changes: ['until' => '2026-01-01T10:00:00+00:00'])],
			'until before takenAt' => [self::context(changes: ['until' => '2026-01-01T09:30:00+00:00'])],
		];
	}

	/**
	 * An invalid context reads back as nothing.
	 *
	 * @param mixed $context The context.
	 *
	 * @return void
	 */
	#[DataProvider('invalidContexts')]
	public function testAnInvalidContextReadsBackAsNothing(mixed $context): void {
		self::assertNull(actual: BreakGlassTake::fromContext(context: $context));
	}

	/**
	 * Verbs without any string still read back, as an empty list.
	 *
	 * @return void
	 */
	public function testVerbsWithoutAnyStringStillReadBackAsAnEmptyList(): void {
		$take = BreakGlassTake::fromContext(context: self::context(changes: ['verbs' => [1, 2]]));
		self::assertNotNull(actual: $take);
		self::assertSame(expected: [], actual: $take->verbs);
	}
}
