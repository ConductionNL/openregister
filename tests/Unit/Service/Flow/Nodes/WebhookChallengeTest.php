<?php

/**
 * WebhookChallenge: a webhook trigger echoes a verification challenge only when it is configured, present,
 * bounded and matches the pattern in full.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit helpers use positional args.

use InvalidArgumentException;
use OCA\OpenRegister\Service\Flow\Nodes\WebhookChallenge;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/flow-engine/spec.md
 */
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\WebhookTriggerOptions::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\WebhookChallenge::class)]
class WebhookChallengeTest extends TestCase {

	public function testAValidChallengeIsEchoed(): void {
		$config = ['challenge' => ['queryParam' => 'hub.challenge']];

		$this->assertSame('abc-123_~.', WebhookChallenge::answer(config: $config, query: ['hub.challenge' => 'abc-123_~.']));
	}

	public function testAConfigurationGivenAsJsonIsRead(): void {
		$config = ['challenge' => '{"queryParam":"token"}'];

		$this->assertSame('t0k3n', WebhookChallenge::answer(config: $config, query: ['token' => 't0k3n']));
	}

	public function testNoChallengeConfiguredAnswersNothing(): void {
		$this->assertNull(WebhookChallenge::answer(config: [], query: ['hub.challenge' => 'abc']));
	}

	/**
	 * A query value that is missing, empty, not a string or too long is never echoed.
	 *
	 * @param array<string, mixed> $query The request's query.
	 *
	 * @return void
	 */
	#[DataProvider('unusableValues')]
	public function testAnUnusableValueIsNotEchoed(array $query): void {
		$config = ['challenge' => ['queryParam' => 'c', 'pattern' => '.*']];

		$this->assertNull(WebhookChallenge::answer(config: $config, query: $query));
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function unusableValues(): array {
		return [
			'missing' => [['other' => 'x']],
			'empty' => [['c' => '']],
			'an array' => [['c' => ['x']]],
			'too long' => [['c' => str_repeat('a', WebhookChallenge::MAX_LENGTH + 1)]],
		];
	}

	public function testAValueOfTheMaximumLengthPassesALoosePattern(): void {
		$config = ['challenge' => ['queryParam' => 'c', 'pattern' => 'a+']];
		$value  = str_repeat('a', WebhookChallenge::MAX_LENGTH);

		$this->assertSame($value, WebhookChallenge::answer(config: $config, query: ['c' => $value]));
	}

	public function testTheDefaultPatternRefusesMarkupAndOverlongValues(): void {
		$config = ['challenge' => ['queryParam' => 'c']];

		$this->assertNull(WebhookChallenge::answer(config: $config, query: ['c' => '<script>alert(1)</script>']));
		$this->assertNull(WebhookChallenge::answer(config: $config, query: ['c' => 'two words']));
		$this->assertNull(WebhookChallenge::answer(config: $config, query: ['c' => str_repeat('a', 257)]));
		$this->assertSame(str_repeat('a', 256), WebhookChallenge::answer(config: $config, query: ['c' => str_repeat('a', 256)]));
	}

	public function testThePatternMustMatchTheWholeValue(): void {
		$config = ['challenge' => ['queryParam' => 'c', 'pattern' => '[0-9]+']];

		$this->assertSame('12345', WebhookChallenge::answer(config: $config, query: ['c' => '12345']));
		$this->assertNull(WebhookChallenge::answer(config: $config, query: ['c' => '123abc']));
		$this->assertNull(WebhookChallenge::answer(config: $config, query: ['c' => "123\n"]));
	}

	public function testAnAlternationIsAnchoredAsAWhole(): void {
		$config = ['challenge' => ['queryParam' => 'c', 'pattern' => 'yes|no']];

		$this->assertSame('no', WebhookChallenge::answer(config: $config, query: ['c' => 'no']));
		$this->assertNull(WebhookChallenge::answer(config: $config, query: ['c' => 'yesno']));
		$this->assertNull(WebhookChallenge::answer(config: $config, query: ['c' => 'nope']));
	}

	public function testAHashInThePatternIsTakenLiterally(): void {
		$config = ['challenge' => ['queryParam' => 'c', 'pattern' => '#[0-9]+']];

		$this->assertSame('#42', WebhookChallenge::answer(config: $config, query: ['c' => '#42']));
	}

	public function testABrokenPatternAtAnswerTimeEchoesNothing(): void {
		$config = ['challenge' => ['queryParam' => 'c', 'pattern' => '([a-z']];

		$this->assertNull(WebhookChallenge::answer(config: $config, query: ['c' => 'abc']));
	}

	public function testCheckAcceptsNoChallengeAndAValidOne(): void {
		WebhookChallenge::check(challenge: null);
		WebhookChallenge::check(challenge: ['queryParam' => 'c']);
		WebhookChallenge::check(challenge: ['queryParam' => 'c', 'pattern' => '[a-f0-9]{32}']);

		$this->addToAssertionCount(3);
	}

	public function testCheckRefusesAChallengeWithoutAQueryParam(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('must name its "queryParam"');

		WebhookChallenge::check(challenge: ['queryParam' => '   ']);
	}

	public function testCheckRefusesAnInvalidPattern(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('is not a valid regular expression');

		WebhookChallenge::check(challenge: ['queryParam' => 'c', 'pattern' => '([a-z']);
	}
}
