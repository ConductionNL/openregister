<?php

/**
 * Unit tests for StateFieldRequired: the first required property a save
 * leaves unanswered earns a refusal; a value (0 and false included) or a
 * not-supplied record with a reason answers it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener\Support
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Listener\StateFieldRuleListener;
use OCA\OpenRegister\Listener\Support\StateFieldRequired;
use OCA\OpenRegister\Listener\Support\StateFieldVersion;
use OCA\OpenRegister\Listener\Support\StateFieldWrite;
use OCA\OpenRegister\Kernel\Contracts\Core\StateFieldRulesInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StateFieldRequiredTest extends TestCase {
	/**
	 * The refusal for a save of this data into `besluit`, which requires these properties.
	 *
	 * @param array<int, string>   $required The required properties.
	 * @param array<string, mixed> $data     The object as it would be saved.
	 * @param string|null          $message  The rule's own message, if any.
	 *
	 * @return array<string, mixed>|null The refusal.
	 */
	private function refusal(array $required, array $data, ?string $message = null): ?array {
		$rules = $this->createMock(StateFieldRulesInterface::class);
		$rules->method('getRequired')->willReturn($required);
		$rules->method('messageFor')->willReturn($message);

		$write = new StateFieldWrite([], new StateFieldVersion(data: $data, state: 'besluit'), null);

		return (new StateFieldRequired())->refusal($rules, $write);
	}//end refusal()

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function answers(): array {
		return [
			'text'         => ['toegekend'],
			'zero'         => [0],
			'false'        => [false],
			'a list'       => [['a']],
			'padded text'  => ['  x '],
		];
	}//end answers()

	#[DataProvider('answers')]
	public function testAValueAnswersTheRequiredProperty(mixed $value): void {
		$this->assertNull($this->refusal(['besluit'], ['besluit' => $value]));
	}//end testAValueAnswersTheRequiredProperty()

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function empties(): array {
		return [
			'absent'                 => [[]],
			'null'                   => [['besluit' => null]],
			'blank text'             => [['besluit' => '   ']],
			'empty list'             => [['besluit' => []]],
			'not-supplied, no reason' => [['besluit' => null, Schema::NOT_SUPPLIED_KEY => ['besluit' => '']]],
			'not-supplied, other'    => [[Schema::NOT_SUPPLIED_KEY => ['toelichting' => 'onbekend']]],
			'not-supplied, not a map' => [[Schema::NOT_SUPPLIED_KEY => 'besluit']],
		];
	}//end empties()

	/**
	 * @param array<string, mixed> $data The object as it would be saved.
	 *
	 * @return void
	 */
	#[DataProvider('empties')]
	public function testAnEmptyRequiredPropertyIsRefused(array $data): void {
		$refusal = $this->refusal(['besluit'], $data);

		$this->assertSame(
			[
				'code' => StateFieldRuleListener::CODE_REQUIRED,
				'field' => 'besluit',
				'state' => 'besluit',
				'message' => 'Field "besluit" is required in state "besluit".',
			],
			$refusal
		);
	}//end testAnEmptyRequiredPropertyIsRefused()

	public function testARecordAsNotSuppliedWithAReasonAnswersIt(): void {
		$this->assertNull($this->refusal(['besluit'], [Schema::NOT_SUPPLIED_KEY => ['besluit' => 'niet-van-toepassing']]));
	}//end testARecordAsNotSuppliedWithAReasonAnswersIt()

	public function testTheFirstUnansweredPropertyIsNamedWithTheRulesMessage(): void {
		$refusal = $this->refusal(['besluit', 'datum', 'toelichting'], ['besluit' => 'ja'], 'Vul de datum in.');

		$this->assertSame('datum', $refusal['field']);
		$this->assertSame('Vul de datum in.', $refusal['message']);
	}//end testTheFirstUnansweredPropertyIsNamedWithTheRulesMessage()

	public function testNothingRequiredIsNeverRefused(): void {
		$this->assertNull($this->refusal([], []));
	}//end testNothingRequiredIsNeverRefused()
}//end class
