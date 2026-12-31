<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgesOptionsCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The optional `pin` and `defaults` of an edges-mode lifecycle block.
 *
 * Every finding carries code `lifecycle-edges-malformed`; findings about the pin and about
 * the defaults are reported together, never one hiding the other.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleEdgesOptionsCheck::class)]
class LifecycleEdgesOptionsCheckTest extends TestCase {

	private const PIN   = 'x-openregister-lifecycle.edges.pin must name the object property that holds the definition id.';
	private const SHAPE = 'x-openregister-lifecycle.edges.defaults must map edge keys to values.';

	public function testNoPinAndNoDefaultsIsClean(): void {
		$this->assertSame([], (new LifecycleEdgesOptionsCheck())->errors(['transitions' => []]));
	}

	public function testAWellFormedPinAndDefaultsAreClean(): void {
		$edges = [
			'pin'      => 'workflowTemplate',
			'defaults' => ['label' => 'Next', 'requires' => 'app.guard', 'actions' => [['action' => 'notify']], 'authorization' => ['staff']],
		];

		$this->assertSame([], (new LifecycleEdgesOptionsCheck())->errors($edges));
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function badPinProvider(): array {
		return [
			'empty'  => [''],
			'number' => [3],
			'null'   => [null],
			'list'   => [['a']],
		];
	}

	/**
	 * A pin that is not a non-empty string is refused, even null.
	 *
	 * @param mixed $pin The pin value.
	 *
	 * @return void
	 */
	#[DataProvider('badPinProvider')]
	public function testABadPinIsRefused(mixed $pin): void {
		$this->assertSame([$this->error(self::PIN)], (new LifecycleEdgesOptionsCheck())->errors(['pin' => $pin]));
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function badShapeProvider(): array {
		return [
			'list'   => [['dossiq.guard']],
			'string' => ['dossiq.guard'],
			'number' => [1],
		];
	}

	/**
	 * Defaults that are not a map are refused with one finding and not inspected further.
	 *
	 * @param mixed $defaults The defaults value.
	 *
	 * @return void
	 */
	#[DataProvider('badShapeProvider')]
	public function testDefaultsThatAreNotAMapAreRefused(mixed $defaults): void {
		$this->assertSame([$this->error(self::SHAPE)], (new LifecycleEdgesOptionsCheck())->errors(['defaults' => $defaults]));
	}

	public function testUnknownKeysAreNamedWithWhatCanBeFilled(): void {
		$errors = (new LifecycleEdgesOptionsCheck())->errors(['defaults' => ['from' => 'a', 'label' => 'Go', 'to' => 'b']]);

		$this->assertSame(
			[
				$this->error(
					'x-openregister-lifecycle.edges.defaults names edge key(s) from, to it cannot fill; '
					. 'it fills label, authorization, requires, actions, inputs.'
				),
			],
			$errors
		);
	}

	/**
	 * @return array<string, array{0: string, 1: mixed}>
	 */
	public static function wrongKindProvider(): array {
		return [
			'label empty'     => ['label', ''],
			'label number'    => ['label', 5],
			'requires empty'  => ['requires', ''],
			'requires list'   => ['requires', ['a']],
		];
	}

	/**
	 * Label and requires must be non-empty strings.
	 *
	 * @param string $key   The default's key.
	 * @param mixed  $value Its value.
	 *
	 * @return void
	 */
	#[DataProvider('wrongKindProvider')]
	public function testLabelAndRequiresMustBeNonEmptyStrings(string $key, mixed $value): void {
		$this->assertSame(
			[$this->error("x-openregister-lifecycle.edges.defaults.$key must be a non-empty string.")],
			(new LifecycleEdgesOptionsCheck())->errors(['defaults' => [$key => $value]])
		);
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function badActionsProvider(): array {
		return [
			'object' => [['action' => 'notify']],
			'string' => ['notify'],
		];
	}

	/**
	 * Actions must be a list.
	 *
	 * @param mixed $actions The actions value.
	 *
	 * @return void
	 */
	#[DataProvider('badActionsProvider')]
	public function testActionsMustBeAList(mixed $actions): void {
		$this->assertSame(
			[$this->error('x-openregister-lifecycle.edges.defaults.actions must be a list.')],
			(new LifecycleEdgesOptionsCheck())->errors(['defaults' => ['actions' => $actions]])
		);
	}

	public function testAnEmptyActionsListIsFine(): void {
		$this->assertSame([], (new LifecycleEdgesOptionsCheck())->errors(['defaults' => ['actions' => []]]));
	}

	public function testEveryFindingIsReportedTogetherInOrder(): void {
		$errors = (new LifecycleEdgesOptionsCheck())->errors(
			['pin' => '', 'defaults' => ['from' => 'a', 'label' => '', 'requires' => 3, 'actions' => 'x', 'inputs' => ['field' => 'comment']]]
		);

		$this->assertSame(
			[
				self::PIN,
				'x-openregister-lifecycle.edges.defaults names edge key(s) from it cannot fill; it fills label, authorization, requires, actions, inputs.',
				'x-openregister-lifecycle.edges.defaults.label must be a non-empty string.',
				'x-openregister-lifecycle.edges.defaults.requires must be a non-empty string.',
				'x-openregister-lifecycle.edges.defaults.actions must be a list.',
				'x-openregister-lifecycle.edges.defaults.inputs must be a list.',
			],
			array_column($errors, 'message')
		);
		$this->assertSame(['lifecycle-edges-malformed'], array_values(array_unique(array_column($errors, 'code'))));
	}

	public function testTheDefaultableKeysAreTheFiveEdgeKeys(): void {
		$this->assertSame(['label', 'authorization', 'requires', 'actions', 'inputs'], LifecycleEdgesOptionsCheck::DEFAULTABLE_KEYS);
	}

	/**
	 * The finding shape.
	 *
	 * @param string $message The message.
	 *
	 * @return array{code: string, message: string}
	 */
	private function error(string $message): array {
		return ['code' => 'lifecycle-edges-malformed', 'message' => $message];
	}
}
