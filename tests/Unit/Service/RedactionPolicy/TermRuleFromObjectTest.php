<?php

/**
 * Direct tests for TermRule::fromObject(), appliesTo() and covers().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Service\RedactionPolicy\TermRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\RedactionPolicy\TermRule::class)]
final class TermRuleFromObjectTest extends TestCase {

	/**
	 * The moment the rules are read at.
	 *
	 * @return DateTimeImmutable
	 */
	private static function now(): DateTimeImmutable {
		return new DateTimeImmutable('2026-06-15T12:00:00Z');
	}//end now()

	/**
	 * A well-formed, active, organisation-wide rule.
	 *
	 * @param array<string, mixed> $override Fields to replace.
	 *
	 * @return array<string, mixed>
	 */
	private static function rule(array $override = []): array {
		return array_merge(
			[
				'uuid'       => 'r-1',
				'list'       => TermRule::LIST_ALWAYS,
				'matchRules' => [['type' => 'exact', 'value' => 'Jan Jansen']],
			],
			$override
		);
	}//end rule()

	/**
	 * A minimal rule reads with its defaults.
	 *
	 * @return void
	 */
	public function testAMinimalRuleReadsWithDefaults(): void {
		$rule = TermRule::fromObject(self::rule(), self::now());

		$this->assertNotNull($rule);
		$this->assertSame('r-1', $rule->uuid);
		$this->assertSame(TermRule::LIST_ALWAYS, $rule->list);
		$this->assertNull($rule->entityType);
		$this->assertSame([['type' => 'exact', 'value' => 'Jan Jansen']], $rule->matchRules);
		$this->assertSame([], $rule->bases);
		$this->assertNull($rule->requestRef);
		$this->assertNull($rule->slug);
		$this->assertSame('local', $rule->layer);
	}//end testAMinimalRuleReadsWithDefaults()

	/**
	 * The identity comes from @self first, then the object; id stands in for uuid.
	 *
	 * @return void
	 */
	public function testIdentityPrefersSelf(): void {
		$rule = TermRule::fromObject(
			self::rule(['@self' => ['id' => 'self-id', 'slug' => 'self-slug'], 'uuid' => 'top', 'slug' => 'top-slug']),
			self::now()
		);
		$this->assertSame('self-id', $rule?->uuid);
		$this->assertSame('self-slug', $rule?->slug);

		$this->assertSame('top-id', TermRule::fromObject(array_merge(self::rule(), ['uuid' => null, 'id' => 'top-id']), self::now())?->uuid);
		$this->assertSame('42', TermRule::fromObject(self::rule(['uuid' => 42]), self::now())?->uuid);
	}//end testIdentityPrefersSelf()

	/**
	 * Only well-formed match rules are kept, values as text.
	 *
	 * @return void
	 */
	public function testOnlyWellFormedMatchRulesAreKept(): void {
		$rule = TermRule::fromObject(
			self::rule(
				[
					'matchRules' => [
						['type' => 'bsn', 'value' => 123456782],
						['type' => 'regex', 'value' => '.*'],
						['type' => 'kvk', 'value' => ''],
						['type' => 'normalized', 'value' => ['x']],
						'not a rule',
						['value' => 'no type'],
						['type' => 'normalized', 'value' => 'jansen'],
					],
				]
			),
			self::now()
		);

		$this->assertSame([['type' => 'bsn', 'value' => '123456782'], ['type' => 'normalized', 'value' => 'jansen']], $rule?->matchRules);
	}//end testOnlyWellFormedMatchRulesAreKept()

	/**
	 * Objects that are not a usable rule.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function unusable(): array {
		return [
			'no identity'            => [array_merge(self::rule(), ['uuid' => ''])],
			'non-scalar identity'    => [self::rule(['uuid' => ['r-1']])],
			'unknown list'           => [self::rule(['list' => 'sometimes'])],
			'no match rules'         => [self::rule(['matchRules' => []])],
			'only bad match rules'   => [self::rule(['matchRules' => [['type' => 'regex', 'value' => 'x']]])],
			'inactive'               => [self::rule(['active' => false])],
			'active as text'         => [self::rule(['active' => 'true'])],
			'not yet valid'          => [self::rule(['validFrom' => '2026-07-01'])],
			'expired'                => [self::rule(['validUntil' => '2026-06-01'])],
			'unreadable date'        => [self::rule(['validFrom' => 'next blue moon'])],
			'unreadable end date'    => [self::rule(['validUntil' => 'next blue moon'])],
			'request scope, no ref'  => [self::rule(['scope' => 'request'])],
			'request scope, blank'   => [self::rule(['scope' => 'request', 'requestRef' => ''])],
		];
	}//end unusable()

	/**
	 * Such an object reads as no rule.
	 *
	 * @param array<string, mixed> $object The stored object.
	 *
	 * @return void
	 */
	#[DataProvider('unusable')]
	public function testAnUnusableObjectIsNoRule(array $object): void {
		$this->assertNull(TermRule::fromObject($object, self::now()));
	}//end testAnUnusableObjectIsNoRule()

	/**
	 * A window that contains now, a request-scoped rule, an entity type and bases.
	 *
	 * @return void
	 */
	public function testAFullRule(): void {
		$rule = TermRule::fromObject(
			self::rule(
				[
					'list'       => TermRule::LIST_NEVER,
					'validFrom'  => '2026-06-15T12:00:00Z',
					'validUntil' => '2026-06-15T12:00:00Z',
					'scope'      => 'request',
					'requestRef' => 'woo-12',
					'entityType' => ' PERSON ',
					'bases'      => ['5.1.2e', 2, ['x'], null],
					'layer'      => 'shipped',
				]
			),
			self::now()
		);

		$this->assertNotNull($rule);
		$this->assertSame(TermRule::LIST_NEVER, $rule->list);
		$this->assertSame('woo-12', $rule->requestRef);
		$this->assertSame('PERSON', $rule->entityType);
		$this->assertSame(['5.1.2e', '2'], $rule->bases);
		$this->assertSame('shipped', $rule->layer);
	}//end testAFullRule()

	/**
	 * The OTHER entity type and a blank one both mean every type.
	 *
	 * @return void
	 */
	public function testOtherAndBlankEntityTypesCoverEverything(): void {
		$this->assertNull(TermRule::fromObject(self::rule(['entityType' => 'OTHER']), self::now())?->entityType);
		$this->assertNull(TermRule::fromObject(self::rule(['entityType' => '  ']), self::now())?->entityType);
	}//end testOtherAndBlankEntityTypesCoverEverything()

	/**
	 * appliesTo: an organisation rule applies to every call, a request rule only to its own.
	 *
	 * @return void
	 */
	public function testAppliesTo(): void {
		$organisation = new TermRule(['uuid' => 'r', 'list' => TermRule::LIST_ALWAYS]);
		$request      = new TermRule(['uuid' => 'r', 'list' => TermRule::LIST_ALWAYS, 'requestRef' => 'woo-12']);

		$this->assertTrue($organisation->appliesTo(null));
		$this->assertTrue($organisation->appliesTo('woo-1'));
		$this->assertTrue($request->appliesTo('woo-12'));
		$this->assertFalse($request->appliesTo('woo-1'));
		$this->assertFalse($request->appliesTo(null));
	}//end testAppliesTo()

	/**
	 * covers: no entity type covers all; otherwise the type matches case-insensitively.
	 *
	 * @return void
	 */
	public function testCovers(): void {
		$this->assertTrue((new TermRule(['uuid' => 'r', 'list' => TermRule::LIST_ALWAYS]))->covers('ORGANISATION'));
		$person = new TermRule(['uuid' => 'r', 'list' => TermRule::LIST_ALWAYS, 'entityType' => 'PERSON']);
		$this->assertTrue($person->covers('person'));
		$this->assertFalse($person->covers('ORGANISATION'));
	}//end testCovers()
}//end class
