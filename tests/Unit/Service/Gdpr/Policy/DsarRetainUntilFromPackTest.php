<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Policy;

use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A case's retainUntil is closedAt plus its retention window's duration, read from the pack.
 *
 * Evaluates the `retainUntil` calculation exactly as the DSAR case register ships it,
 * against a resolved `@ref.pack`, so a window's duration lives in the policy pack and
 * not in code or in the case register (dsar-policy-pack, 'A retention window resolves
 * its duration from the pack').
 *
 * @package OCA\OpenRegister\Tests\Unit\Service\Gdpr\Policy
 *
 * @spec openspec/specs/dsar-policy-pack/spec.md
 */
#[CoversClass(CalculationEvaluator::class)]
#[UsesClass(PlaceholderResolver::class)]
final class DsarRetainUntilFromPackTest extends TestCase {

	private CalculationEvaluator $evaluator;

	/**
	 * The shipped retainUntil expression.
	 *
	 * @var mixed
	 */
	private mixed $expression;

	protected function setUp(): void {
		$this->evaluator = new CalculationEvaluator(
			placeholders: new PlaceholderResolver($this->createMock(IUserSession::class))
		);

		$register = json_decode(
			(string) file_get_contents(__DIR__.'/../../../../../lib/Settings/data_subject_request_register.json'),
			true
		);
		$calculation      = $register['components']['schemas']['dataSubjectRequest']['x-openregister-calculations']['retainUntil'];
		$this->expression = $calculation['expression'];
		$this->assertTrue($calculation['materialise']);
	}

	/**
	 * The window's duration comes from the pack and is added to closedAt.
	 *
	 * @return void
	 */
	public function testTheWindowDurationIsReadFromThePack(): void {
		$case = $this->closedCase(window: 'standard', pack: [['key' => 'standard', 'durationMonths' => 12], ['key' => 'extended', 'durationMonths' => 24]]);
		$this->assertSame('2027-05-08T16:00:00+00:00', $this->evaluator->evaluate($case, $this->expression));

		$case['retentionWindow'] = 'extended';
		$this->assertSame('2028-05-08T16:00:00+00:00', $this->evaluator->evaluate($case, $this->expression));
	}

	/**
	 * Changing the duration in the pack changes the date, with no code change.
	 *
	 * @return void
	 */
	public function testChangingThePackChangesTheDate(): void {
		$case = $this->closedCase(window: 'boekhoudplicht', pack: [['key' => 'boekhoudplicht', 'durationMonths' => 84]]);
		$this->assertSame('2033-05-08T16:00:00+00:00', $this->evaluator->evaluate($case, $this->expression));

		$case['@ref']['pack']['retentionWindows'][0]['durationMonths'] = 6;
		$this->assertSame('2026-11-08T16:00:00+00:00', $this->evaluator->evaluate($case, $this->expression));
	}

	/**
	 * Nothing to retain until while open, for an unknown window, or without a pack: empty, never a guess.
	 *
	 * @return void
	 */
	public function testEmptyWhenOpenUnknownOrUnresolved(): void {
		$open = $this->closedCase(window: 'standard', pack: [['key' => 'standard', 'durationMonths' => 12]]);
		$open['closedAt'] = null;
		$this->assertNull($this->evaluator->evaluate($open, $this->expression));

		$unknown = $this->closedCase(window: 'forever', pack: [['key' => 'standard', 'durationMonths' => 12]]);
		$this->assertNull($this->evaluator->evaluate($unknown, $this->expression));

		$noPack = $this->closedCase(window: 'standard', pack: []);
		$noPack['@ref'] = ['pack' => null];
		$this->assertNull($this->evaluator->evaluate($noPack, $this->expression));
	}

	/**
	 * A closed case with a window and a resolved pack.
	 *
	 * @param string                    $window The case's retentionWindow key.
	 * @param list<array<string,mixed>> $pack   The pack's retentionWindows.
	 *
	 * @return array<string, mixed>
	 */
	private function closedCase(string $window, array $pack): array {
		return [
			'status'          => 'refused',
			'closedAt'        => '2026-05-08T16:00:00+00:00',
			'retentionWindow' => $window,
			'@ref'            => ['pack' => ['retentionWindows' => $pack]],
		];
	}
}
