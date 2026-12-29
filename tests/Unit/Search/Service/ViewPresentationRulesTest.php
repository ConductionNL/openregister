<?php

/**
 * ViewPresentationRulesTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Search\Service\ViewPresentationRules;
use OCA\OpenRegister\Tests\Unit\Service\Support\HierarchyOnlyAccess;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Whether a presentation config can render on the view's schema.
 *
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\ViewPresentationRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ViewPresentationRulesTest extends TestCase {

	/**
	 * The query of a view over the `zaken` schema.
	 */
	private const QUERY = ['schemas' => ['zaken']];

	/**
	 * The rules over a `zaken` schema with a status and two dates.
	 *
	 * @return ViewPresentationRules
	 */
	private function rules(): ViewPresentationRules {
		$schema = new Schema();
		$schema->setProperties(
			[
				'status' => ['type' => 'string'],
				'start' => ['type' => 'string', 'format' => 'date'],
				'end' => ['type' => 'string', 'format' => 'date'],
			]
		);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);

		return new ViewPresentationRules(schemaMapper: $schemas, objectAccess: new HierarchyOnlyAccess());
	}//end rules()

	/**
	 * Presentations that render.
	 *
	 * @return array<string, array{0: array|null}>
	 */
	public static function valid(): array {
		return [
			'none' => [null],
			'table' => [['viewType' => 'table']],
			'no viewType is a table' => [[]],
			'kanban on a property' => [['viewType' => 'kanban', 'kanban' => ['groupByField' => 'status']]],
			'calendar with an end' => [['viewType' => 'calendar', 'calendar' => ['dateField' => 'start', 'endDateField' => 'end']]],
			'calendar without an end' => [['viewType' => 'calendar', 'calendar' => ['dateField' => 'start']]],
		];
	}//end valid()

	/**
	 * A presentation that renders passes without an error.
	 *
	 * @param array|null $presentation The presentation.
	 *
	 * @return void
	 */
	#[DataProvider('valid')]
	public function testAPresentationThatRendersPasses(?array $presentation): void {
		$this->rules()->validatePresentationConfig(presentation: $presentation, query: self::QUERY);
		$this->addToAssertionCount(1);
	}//end testAPresentationThatRendersPasses()

	/**
	 * Presentations that cannot render, with the message that says why.
	 *
	 * @return array<string, array{0: array, 1: string}>
	 */
	public static function invalid(): array {
		return [
			'unknown type' => [['viewType' => 'mosaic'], 'Unknown presentation viewType: mosaic'],
			'kanban without a field' => [['viewType' => 'kanban'], 'A kanban presentation requires a non-empty kanban.groupByField'],
			'kanban on no property' => [
				['viewType' => 'kanban', 'kanban' => ['groupByField' => 'colour']],
				'Presentation kanban.groupByField "colour" is not a property of the view\'s schema',
			],
			'calendar without a date' => [['viewType' => 'calendar', 'calendar' => []], 'A calendar presentation requires a non-empty calendar.dateField'],
			'calendar with an empty end' => [
				['viewType' => 'calendar', 'calendar' => ['dateField' => 'start', 'endDateField' => '']],
				'calendar.endDateField must be a non-empty string when provided',
			],
		];
	}//end invalid()

	/**
	 * A presentation that cannot render is refused, naming the reason.
	 *
	 * @param array  $presentation The presentation.
	 * @param string $message      The refusal.
	 *
	 * @return void
	 */
	#[DataProvider('invalid')]
	public function testAPresentationThatCannotRenderIsRefused(array $presentation, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		$this->rules()->validatePresentationConfig(presentation: $presentation, query: self::QUERY);
	}//end testAPresentationThatCannotRenderIsRefused()

	/**
	 * A field check on a view without a schema is refused: there is nothing to check against.
	 *
	 * @return void
	 */
	public function testAFieldCheckNeedsASchema(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Cannot validate kanban.groupByField: the view has no schema configured to validate against');

		$this->rules()->validatePresentationConfig(presentation: ['viewType' => 'kanban', 'kanban' => ['groupByField' => 'status']], query: []);
	}//end testAFieldCheckNeedsASchema()
}//end class
