<?php

/**
 * The shipped `closedAt` calculation of `dataSubjectRequest`: a write-once stamp on the first final state.
 *
 * Runs the declared expression through the real CalculationEvaluator, so a declaration that reads
 * right but never stamps fails here.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Settings;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Evaluates the `closedAt` calculation against open, closed and already-stamped cases.
 */
final class DsarClosedAtCalculationTest extends TestCase {

	/**
	 * The calculations of `dataSubjectRequest`, in declaration order.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function calculations(): array {
		$decoded = json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/data_subject_request_register.json'), true);

		return ($decoded['components']['schemas']['dataSubjectRequest']['x-openregister-calculations'] ?? []);
	}//end calculations()

	/**
	 * The `closedAt` value the calculation gives for a case.
	 *
	 * @param array<string, mixed> $case The case data.
	 *
	 * @return mixed
	 */
	private function closedAt(array $case): mixed {
		$evaluator = new CalculationEvaluator(placeholders: new PlaceholderResolver($this->createMock(IUserSession::class)));

		return $evaluator->evaluate($case, self::calculations()['closedAt']['expression']);
	}//end closedAt()

	/**
	 * A case is stamped when it first reaches a final state, keeps that stamp, and an open case stays empty.
	 *
	 * @spec openspec/specs/dsar-case-entity/spec.md#scenario-case-carries-handler-assignment-and-case-timestamps
	 *
	 * @return void
	 */
	public function testAFinalStateStampsClosedAtOnce(): void {
		$open = ['status' => 'in-progress', 'handler' => 'sanne', 'closedAt' => null];
		$this->assertNull($this->closedAt(case: $open), 'an open case has no closedAt');

		foreach (['fulfilled', 'refused', 'closed'] as $final) {
			$stamp = $this->closedAt(case: ['status' => $final, 'handler' => 'sanne', 'closedAt' => null]);
			$this->assertIsString($stamp, $final.' must stamp closedAt');
			$this->assertNotFalse(\DateTimeImmutable::createFromFormat(DATE_ATOM, $stamp), $final.' must stamp an ISO 8601 instant: '.$stamp);
		}

		$kept = $this->closedAt(case: ['status' => 'closed', 'closedAt' => '2026-05-08T16:00:00+00:00']);
		$this->assertSame('2026-05-08T16:00:00+00:00', $kept, 'a later write keeps the first stamp');
	}//end testAFinalStateStampsClosedAtOnce()

	/**
	 * `closedAt` is computed before `retainUntil`, which reads it, and is materialised on the case.
	 *
	 * @spec openspec/specs/dsar-case-entity/spec.md#scenario-case-carries-handler-assignment-and-case-timestamps
	 *
	 * @return void
	 */
	public function testClosedAtIsComputedBeforeTheRetentionDate(): void {
		$names = array_keys(self::calculations());
		$this->assertContains('closedAt', $names);
		$this->assertContains('retainUntil', $names);
		$retainAt = array_search('retainUntil', $names, true);
		$this->assertLessThan($retainAt, array_search('closedAt', $names, true), 'retainUntil reads closedAt, so closedAt comes first');
		$this->assertTrue(self::calculations()['closedAt']['materialise'] ?? false, 'closedAt must be stored on the case');
	}//end testClosedAtIsComputedBeforeTheRetentionDate()
}//end class
