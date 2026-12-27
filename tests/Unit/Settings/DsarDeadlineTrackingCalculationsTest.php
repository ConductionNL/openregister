<?php

/**
 * The DSAR register's deadline calculations, evaluated as shipped against the seeded default policy pack.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/dsar-deadline-tracking/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Settings;

use DateTimeImmutable;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * daysRemaining, isOverdue and escalationTier, in the order the save materialises them.
 */
final class DsarDeadlineTrackingCalculationsTest extends TestCase {

	/**
	 * The evaluator the save pipeline uses for x-openregister-calculations.
	 *
	 * @var CalculationEvaluator
	 */
	private CalculationEvaluator $evaluator;

	/**
	 * The register's calculations, by name.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $calculations;

	/**
	 * The seeded default pack, as @ref.pack resolves it.
	 *
	 * @var array<string, mixed>
	 */
	private array $pack;

	protected function setUp(): void {
		$this->evaluator = new CalculationEvaluator(
			placeholders: new PlaceholderResolver($this->createMock(IUserSession::class))
		);

		$settings           = __DIR__ . '/../../../lib/Settings/';
		$register           = json_decode((string)file_get_contents($settings . 'data_subject_request_register.json'), true);
		$this->calculations = $register['components']['schemas']['dataSubjectRequest']['x-openregister-calculations'];

		$packs      = json_decode((string)file_get_contents($settings . 'dsar_policy_pack_register.json'), true);
		$this->pack = $packs['x-openregister']['seedData']['objects']['dsarPolicyPack'][0];
		$this->assertSame('pack-default', $this->pack['slug']);
	}//end setUp()

	/**
	 * Materialise the three deadline fields on a case, each one reading the ones before it.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return array<string, mixed> The case with daysRemaining, isOverdue and escalationTier.
	 */
	private function materialise(array $case): array {
		$case['@ref'] = ['pack' => $this->pack];
		foreach (['daysRemaining', 'isOverdue', 'escalationTier'] as $field) {
			$this->assertTrue($this->calculations[$field]['materialise'], "{$field} is materialised");
			$case[$field] = $this->evaluator->evaluate($case, $this->calculations[$field]['expression']);
		}

		return $case;
	}//end materialise()

	/**
	 * A moment relative to now, in the format the register stores.
	 *
	 * @param string $modifier A relative date, such as '+10 days'.
	 *
	 * @return string The ISO date-time.
	 */
	private static function at(string $modifier): string {
		return (new DateTimeImmutable($modifier))->format(DATE_ATOM);
	}//end at()

	/**
	 * @spec openspec/specs/dsar-deadline-tracking/spec.md#scenario-days-remaining-and-overdue-reflect-the-effective-deadline
	 */
	public function testDaysRemainingAndOverdueReflectTheEffectiveDeadline(): void {
		$case = $this->materialise(['dueAt' => self::at('+10 days 12:00')]);

		$this->assertGreaterThan(0, $case['daysRemaining']);
		$this->assertFalse($case['isOverdue']);
		$this->assertSame('on-track', $case['escalationTier']);
	}

	/**
	 * @spec openspec/specs/dsar-deadline-tracking/spec.md#scenario-extension-moves-the-effective-deadline
	 */
	public function testExtensionMovesTheEffectiveDeadline(): void {
		$base     = $this->materialise(['dueAt' => self::at('-5 days 12:00')]);
		$extended = $this->materialise(['dueAt' => self::at('-5 days 12:00'), 'extendedUntil' => self::at('+20 days 12:00')]);

		$this->assertTrue($base['isOverdue'], 'past dueAt alone is overdue');
		$this->assertGreaterThan(0, $extended['daysRemaining'], 'counted against extendedUntil');
		$this->assertFalse($extended['isOverdue'], 'not overdue while the extension runs');
		$this->assertGreaterThan($base['daysRemaining'] + 20, $extended['daysRemaining']);
	}

	/**
	 * @spec openspec/specs/dsar-deadline-tracking/spec.md#scenario-escalation-tier-is-derived-from-days-remaining
	 */
	public function testEscalationTierIsDerivedFromDaysRemaining(): void {
		$case = $this->materialise(['dueAt' => self::at('-3 days 12:00')]);

		$this->assertLessThan(0, $case['daysRemaining']);
		$this->assertTrue($case['isOverdue']);
		$this->assertSame('breached', $case['escalationTier']);
	}

	/**
	 * @spec openspec/specs/dsar-deadline-tracking/spec.md#scenario-open-and-overdue-counts-are-available-declaratively
	 */
	public function testOpenAndOverdueCountsAreAvailableDeclaratively(): void {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/data_subject_request_register.json'), true);
		$schema   = $register['components']['schemas']['dataSubjectRequest'];
		$lifecycle    = $schema['x-openregister-lifecycle'];
		$aggregations = $schema['x-openregister-aggregations'];

		$open = array_values(array_diff($schema['properties']['status']['enum'], $lifecycle['final']));

		$this->assertSame('count', $aggregations['openCaseCount']['metric']);
		$this->assertEqualsCanonicalizing($open, $aggregations['openCaseCount']['filter']['status'], 'open = every status that is not final');

		$this->assertSame('count', $aggregations['overdueCaseCount']['metric']);
		$this->assertEqualsCanonicalizing($open, $aggregations['overdueCaseCount']['filter']['status']);
		$this->assertTrue($aggregations['overdueCaseCount']['filter']['isOverdue'], 'overdue is the materialised effective-deadline flag');
		$this->assertTrue($this->calculations['isOverdue']['materialise'], 'so the count can filter on it in the query');
	}

	/**
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md#scenario-a-new-data-subject-request-starts-in-the-received-state
	 */
	public function testANewDataSubjectRequestStartsInTheReceivedState(): void {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/data_subject_request_register.json'), true);
		$schema   = $register['components']['schemas']['dataSubjectRequest'];

		$this->assertSame('received', $schema['x-openregister-lifecycle']['initial'], 'the lifecycle starts a request in received');
		$this->assertSame('received', $schema['properties']['status']['default'], 'and a create without a status stores it');
		$this->assertSame('status', $schema['x-openregister-lifecycle']['field']);
	}
}//end class
