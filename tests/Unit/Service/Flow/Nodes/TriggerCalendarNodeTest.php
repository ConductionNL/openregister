<?php

/**
 * Unit tests for TriggerCalendarNode's declaration and config refusals
 * (flow-calendar-and-webhook-triggers task 1.1).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerCalendarNode;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerCalendarNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerNodeBase::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\NodeFormField::class)]
class TriggerCalendarNodeTest extends TestCase {

	/**
	 * The node over a `contracten` schema with a date, a date-time and a text property,
	 * and one known user `beheer`.
	 *
	 * @return TriggerCalendarNode
	 */
	private function node(): TriggerCalendarNode {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(fn (string $uid): ?IUser => ($uid === 'beheer' ? $this->createMock(IUser::class) : null));
		$schema = new Schema();
		$schema->setProperties(
			[
				'einddatum' => ['type' => 'string', 'format' => 'date'],
				'ondertekend' => ['type' => 'string', 'format' => 'date-time'],
				'omschrijving' => ['type' => 'string'],
			]
		);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			static function (string|int $id) use ($schema): Schema {
				if ($id !== 'contracten') {
					throw new DoesNotExistException('no schema ' . $id);
				}

				return $schema;
			}
		);

		return new TriggerCalendarNode(new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class)), $users, $schemas);
	}//end node()

	/**
	 * A config that fires thirty days before a contract ends.
	 *
	 * @param array<string, mixed> $overrides Changes.
	 *
	 * @return array<string, mixed>
	 */
	private static function config(array $overrides = []): array {
		return array_merge(
			['register' => 'contracts', 'schema' => 'contracten', 'dateProperty' => 'einddatum', 'offset' => '-P30D', 'runAs' => 'beheer'],
			$overrides
		);
	}//end config()

	/**
	 * The node declares its id and the keys it reads.
	 *
	 * @return void
	 */
	public function testTheDeclaration(): void {
		$node = $this->node();

		$this->assertSame('openregister.trigger-calendar', $node->getId());
		$this->assertSame(['register', 'schema', 'dateProperty', 'offset', 'workingCalendar', 'runAs'], $node->configKeys());
		$this->assertSame($node->configKeys(), array_column($node->configForm(), 'key'));
	}//end testTheDeclaration()

	/**
	 * The form, field for field: the editor receives exactly these keys, labels and help texts.
	 *
	 * @return void
	 */
	public function testTheFormFieldForField(): void {
		$this->assertSame(
			[
				['key' => 'register', 'label' => 'Register', 'type' => 'text', 'required' => true],
				['key' => 'schema', 'label' => 'Schema', 'type' => 'text', 'required' => true],
				[
					'key' => 'dateProperty',
					'label' => 'Date property',
					'type' => 'text',
					'help' => 'A property of the schema with the format date or date-time.',
					'required' => true,
				],
				[
					'key' => 'offset',
					'label' => 'Offset',
					'type' => 'text',
					'help' => 'An ISO 8601 duration from the date: "-P30D" is thirty days before, "P1W" a week after, "P0D" the date itself.',
					'required' => true,
				],
				[
					'key' => 'workingCalendar',
					'label' => 'Working calendar',
					'type' => 'text',
					'help' => 'Optional: count the offset in this calendar\'s working time.',
				],
				[
					'key' => 'runAs',
					'label' => 'Run as user',
					'type' => 'text',
					'help' => 'The account the runs act as. Nobody is present when a date comes due, and the flow\'s author is never used in its place.',
					'required' => true,
				],
			],
			$this->node()->configForm()
		);
	}//end testTheFormFieldForField()

	/**
	 * Valid configs pass: a date, a date-time, a positive offset, a working calendar.
	 *
	 * @return void
	 */
	public function testAValidConfigPasses(): void {
		$node = $this->node();

		$node->validateConfig(self::config());
		$node->validateConfig(self::config(['dateProperty' => 'ondertekend', 'offset' => 'P1W', 'workingCalendar' => 'gemeente-standaard']));
		$node->validateConfig(self::config(['offset' => 'P0D', 'workingCalendar' => null]));
		$this->addToAssertionCount(3);
	}//end testAValidConfigPasses()

	/**
	 * Every refused config, with the words its message must carry.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function refusals(): array {
		return [
			'no register' => [['register' => ''], '"register" and the "schema"'],
			'no schema' => [['schema' => ' '], '"register" and the "schema"'],
			'unknown schema' => [['schema' => 'gone'], 'schema "gone" cannot be found'],
			'no date property' => [['dateProperty' => ''], '"dateProperty"'],
			'unknown property' => [['dateProperty' => 'looptijd'], 'has no property "looptijd"'],
			'a text property' => [['dateProperty' => 'omschrijving'], '"omschrijving", which is not a date. It accepts a property with the format date or date-time'],
			'no offset' => [['offset' => ''], 'ISO 8601 duration'],
			'a number as offset' => [['offset' => '30'], '"30" is not'],
			'a bare minus' => [['offset' => '-'], 'ISO 8601 duration'],
			'a calendar that is not text' => [['workingCalendar' => ['x']], '"workingCalendar"'],
			'no runAs' => [['runAs' => ''], '"runAs"'],
			'unknown runAs' => [['runAs' => 'niemand'], '"niemand", which is not an existing user'],
		];
	}//end refusals()

	/**
	 * Each refusal is an InvalidArgumentException naming what is wrong.
	 *
	 * @param array<string, mixed> $overrides The config changes.
	 * @param string               $message   Words the message carries.
	 *
	 * @return void
	 */
	#[DataProvider('refusals')]
	public function testEachRefusedConfig(array $overrides, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		$this->node()->validateConfig(self::config($overrides));
	}//end testEachRefusedConfig()
}//end class
