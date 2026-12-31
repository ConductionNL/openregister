<?php

/**
 * Direct tests for ConfidentialityRule::isReleased(): an object is released once its release moment is reached,
 * and never when the rule has no release property, fails closed, or the moment cannot be read.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Confidentiality;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Service\Confidentiality\ConfidentialityRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityRule::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityAnnotationValidator::class)]
final class ConfidentialityRuleIsReleasedTest extends TestCase {

	private const PROPERTIES = [
		'confidentialityTier'         => ['type' => 'string'],
		'confidentialityGround'       => ['type' => 'string'],
		'confidentialityReleaseUntil' => ['type' => 'string', 'format' => 'date-time'],
	];

	/**
	 * A rule from a valid block, with entries replaced (null drops an entry).
	 *
	 * @param array<string, mixed> $change Entries to set.
	 *
	 * @return ConfidentialityRule
	 */
	private static function rule(array $change=[]): ConfidentialityRule {
		$block = array_merge(
			[
				'tiers'             => ['public', 'confidential'],
				'tierProperty'      => 'confidentialityTier',
				'releaseAtProperty' => 'confidentialityReleaseUntil',
				'clearance'         => ['confidential' => 'raadsleden'],
			],
			$change
		);
		$block = array_filter($block, static fn (mixed $entry): bool => $entry !== null);

		return ConfidentialityRule::fromBlock($block, self::PROPERTIES);
	}

	/**
	 * The moment the tests are run at.
	 *
	 * @return DateTimeImmutable
	 */
	private static function now(): DateTimeImmutable {
		return new DateTimeImmutable('2026-06-01T12:00:00+00:00');
	}

	/**
	 * A release moment at or before now releases; one after now does not.
	 *
	 * @param string $releaseAt The stored release moment.
	 * @param bool   $released  Whether the object is released.
	 *
	 * @return void
	 */
	#[DataProvider('moments')]
	public function testTheReleaseMomentDecides(string $releaseAt, bool $released): void {
		$this->assertSame($released, self::rule()->isReleased(['confidentialityReleaseUntil' => $releaseAt], self::now()));
	}

	/**
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function moments(): array {
		return [
			'exactly now'             => ['2026-06-01T12:00:00+00:00', true],
			'a second before'         => ['2026-06-01T11:59:59+00:00', true],
			'a second after'          => ['2026-06-01T12:00:01+00:00', false],
			'a date in the past'      => ['2026-05-31', true],
			'other zone, same moment' => ['2026-06-01T14:00:00+02:00', true],
			'other zone, later'       => ['2026-06-01T13:00:00-01:00', false],
			'padded'                  => ['  2026-01-01  ', true],
		];
	}

	/**
	 * A missing, blank, non-string or unreadable moment never releases.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return void
	 */
	#[DataProvider('unreadable')]
	public function testAnUnreadableMomentNeverReleases(mixed $value): void {
		$this->assertFalse(self::rule()->isReleased(['confidentialityReleaseUntil' => $value], self::now()));
		$this->assertFalse(self::rule()->isReleased(['confidentialityReleaseUntil' => $value], new DateTimeImmutable('2999-01-01T00:00:00+00:00')));
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function unreadable(): array {
		return [
			'null'      => [null],
			'blank'     => ['   '],
			'empty'     => [''],
			'number'    => [1700000000],
			'array'     => [['2020-01-01']],
			'not a date' => ['someday'],
		];
	}

	/**
	 * Without the property on the object nothing is released.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutTheMomentIsNotReleased(): void {
		$this->assertFalse(self::rule()->isReleased([], self::now()));
	}

	/**
	 * A rule that declares no release property never releases, whatever the object carries.
	 *
	 * @return void
	 */
	public function testARuleWithoutAReleasePropertyNeverReleases(): void {
		$rule = self::rule(['releaseAtProperty' => null]);

		$this->assertFalse($rule->failsClosed());
		$this->assertFalse($rule->isReleased(['confidentialityReleaseUntil' => '2000-01-01'], self::now()));
	}

	/**
	 * A rule that fails closed never releases, even with a past moment.
	 *
	 * @return void
	 */
	public function testARuleThatFailsClosedNeverReleases(): void {
		$rule = self::rule(['tierProperty' => 'undeclared']);

		$this->assertTrue($rule->failsClosed());
		$this->assertFalse($rule->isReleased(['confidentialityReleaseUntil' => '2000-01-01'], self::now()));
	}
}//end class
