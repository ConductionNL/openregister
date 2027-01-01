<?php

/**
 * Schema-save validation of a transition's `firesAt`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\SchemaMapper\LifecycleAnnotationCheck;
use OCA\OpenRegister\Service\Lifecycle\LifecycleAnnotationValidator;
use OCA\OpenRegister\Service\Lifecycle\LifecycleFiresAtValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;

/**
 * A `firesAt` must name a date property of the schema.
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
 */
class LifecycleFiresAtValidationTest extends TestCase {

	private LifecycleAnnotationValidator $validator;

	protected function setUp(): void {
		parent::setUp();
		$this->validator = new LifecycleAnnotationValidator();
	}//end setUp()

	/**
	 * A conference-round schema with one transition carrying the given extra keys.
	 *
	 * @param array<string, mixed> $transition Keys merged into `close-booking`.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(array $transition): array {
		return [
			'x-openregister-lifecycle' => [
				'field' => 'status',
				'initial' => 'booking-open',
				'transitions' => [
					'close-booking' => array_merge(['from' => ['booking-open'], 'to' => 'booking-closed'], $transition),
				],
			],
			'properties' => [
				'status' => ['type' => 'string', 'enum' => ['booking-open', 'booking-closed']],
				'bookingClosesAt' => ['type' => 'string', 'format' => 'date-time'],
				'bookingClosesOn' => ['type' => 'string', 'format' => 'date'],
				'title' => ['type' => 'string'],
				'seats' => ['type' => 'integer'],
			],
		];
	}//end schema()

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function dateProperties(): array {
		return [
			'date-time' => ['bookingClosesAt'],
			'date' => ['bookingClosesOn'],
		];
	}//end dateProperties()

	#[DataProvider('dateProperties')]
	public function testAFiresAtNamingADatePropertyIsAccepted(string $property): void {
		self::assertSame(expected: [], actual: $this->validator->validate($this->schema(transition: ['firesAt' => $property])));
	}//end testAFiresAtNamingADatePropertyIsAccepted()

	/**
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function refusals(): array {
		return [
			'unknown property' => ['closesAt', 'lifecycle-firesat-property-missing'],
			'string without date format' => ['title', 'lifecycle-firesat-not-a-date'],
			'integer' => ['seats', 'lifecycle-firesat-not-a-date'],
			'empty name' => ['  ', 'lifecycle-firesat-malformed'],
			'not a string' => [['bookingClosesAt'], 'lifecycle-firesat-malformed'],
		];
	}//end refusals()

	#[DataProvider('refusals')]
	public function testAFiresAtThatNamesNoDateIsRefused(mixed $firesAt, string $code): void {
		$codes = array_column($this->validator->validate($this->schema(transition: ['firesAt' => $firesAt])), 'code');

		self::assertSame(expected: [$code], actual: $codes);
	}//end testAFiresAtThatNamesNoDateIsRefused()

	public function testFiresAtBesideAutoWhenIsRefused(): void {
		$schema = $this->schema(transition: ['firesAt' => 'bookingClosesAt', 'autoWhen' => ['!!' => ['var' => 'object.title']]]);

		self::assertContains(needle: 'lifecycle-firesat-with-autowhen', haystack: array_column($this->validator->validate($schema), 'code'));
	}//end testFiresAtBesideAutoWhenIsRefused()

	public function testFiresAtOnAGraphBlockIsRefused(): void {
		$errors = $this->validator->validate(
			[
				'x-openregister-lifecycle' => [
					'field' => 'fase',
					'graph' => [
						'schema' => 'fase',
						'parentField' => 'zaaktype',
						'parentFrom' => 'zaaktype',
						'orderField' => 'volgorde',
						'finalField' => 'eindfase',
						'allowedMoves' => 'forward',
						'firesAt' => 'deadline',
					],
				],
				'properties' => ['fase' => ['type' => 'string'], 'deadline' => ['type' => 'string', 'format' => 'date']],
			]
		);

		self::assertContains(needle: 'lifecycle-firesat-graph-unsupported', haystack: array_column($errors, 'code'));
	}//end testFiresAtOnAGraphBlockIsRefused()

	/**
	 * Every `firesAt` refusal blocks the save rather than being stored as advisory.
	 */
	public function testEveryFiresAtCodeRefusesTheSave(): void {
		$blocking = (new ReflectionClassConstant(LifecycleAnnotationCheck::class, 'BLOCKING_CODES'))->getValue();

		foreach (array_merge(LifecycleFiresAtValidator::CODES, ['lifecycle-firesat-graph-unsupported']) as $code) {
			self::assertContains(needle: $code, haystack: $blocking, message: $code);
		}
	}//end testEveryFiresAtCodeRefusesTheSave()
}//end class
