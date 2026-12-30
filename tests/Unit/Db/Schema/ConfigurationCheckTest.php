<?php

/**
 * ConfigurationCheckTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\ConfigurationCheck;
use OCA\OpenRegister\Exception\CalendarDateKindException;
use OCA\OpenRegister\Exception\ObjectSourceQueryRefusedException;
use OCA\OpenRegister\Kernel\Contracts\Core\CalendarDateDeclarationCheckInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The entity stores a configuration unchecked; the Core check settles it the way
 * the entity's setter and hydrate() did when they validated themselves.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\AnnotationVocabulary::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\TopLevelAnnotationFold::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\WriteOnlyPathsDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dbal\ReadOnlyQueryGuard::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Exception\CalendarDateKindException::class)]
class ConfigurationCheckTest extends TestCase {
	private const REFUSED_PATH = ['x-openregister-writeonly-paths' => ['secrt.key']];

	private const REFUSED_QUERY = ['x-openregister-object-source' => ['provider' => 'dbal-source', 'config' => ['query' => 'DELETE FROM x']]];

	/**
	 * A schema with a `secret` property and a checked configuration.
	 *
	 * @return Schema The schema.
	 */
	private static function stored(): Schema {
		$schema = new Schema();
		$schema->setProperties(['secret' => ['type' => 'object']]);
		$schema->setConfiguration(['objectNameField' => 'title']);
		(new ConfigurationCheck())->settle(schema: $schema);

		return $schema;
	}

	public function testTheSetterOnlyStoresUntilTheCheckRuns(): void {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-typo' => true, 'allowedTags' => ['a']]);

		$this->assertSame(['x-openregister-typo' => true, 'allowedTags' => ['a']], $schema->getConfiguration());
		$this->assertSame('strict', $schema->uncheckedConfiguration()['check']);

		(new ConfigurationCheck())->settle(schema: $schema);

		$this->assertSame(['allowedTags' => ['a']], $schema->getConfiguration());
		$this->assertSame(['x-openregister-typo'], $schema->consumeDroppedAnnotationKeys());
		$this->assertNull($schema->uncheckedConfiguration());
	}

	public function testASettledSchemaIsLeftAlone(): void {
		$schema = self::stored();
		$schema->resetUpdatedFields();

		(new ConfigurationCheck())->settle(schema: $schema);

		$this->assertSame(['objectNameField' => 'title'], $schema->getConfiguration());
		$this->assertSame([], $schema->getUpdatedFields());
	}

	public function testNothingKeptIsStoredAsNull(): void {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-typo' => true]);

		(new ConfigurationCheck())->settle(schema: $schema);

		$this->assertNull($schema->getConfiguration());
	}

	public function testARefusedDirectSetThrowsAndKeepsTheEarlierConfiguration(): void {
		$schema = self::stored();
		$schema->setConfiguration(self::REFUSED_PATH);

		$refused = null;
		try {
			(new ConfigurationCheck())->settle(schema: $schema);
		} catch (InvalidArgumentException $e) {
			$refused = $e;
		}

		$this->assertNotNull($refused);
		$this->assertSame(['objectNameField' => 'title'], $schema->getConfiguration());
		$this->assertNull($schema->uncheckedConfiguration());
	}

	public function testARefusedHydratedConfigurationBecomesNull(): void {
		$schema = self::stored();
		$schema->hydrate(['configuration' => self::REFUSED_PATH]);

		(new ConfigurationCheck())->settle(schema: $schema);

		$this->assertNull($schema->getConfiguration());
	}

	public function testARefusedObjectSourceQueryThrowsAndKeepsTheEarlierConfigurationInBothModes(): void {
		foreach (['set', 'hydrate'] as $mode) {
			$schema = self::stored();
			if ($mode === 'set') {
				$schema->setConfiguration(self::REFUSED_QUERY);
			} else {
				$schema->hydrate(['configuration' => self::REFUSED_QUERY]);
			}

			$refused = null;
			try {
				(new ConfigurationCheck())->settle(schema: $schema);
			} catch (ObjectSourceQueryRefusedException $e) {
				$refused = $e;
			}

			$this->assertNotNull($refused, $mode);
			$this->assertSame(['objectNameField' => 'title'], $schema->getConfiguration(), $mode);
		}
	}

	public function testTwoWritesBeforeACheckRestoreTheConfigurationFromBeforeBoth(): void {
		$schema = self::stored();
		$schema->setConfiguration(['allowedTags' => ['a']]);
		$schema->setConfiguration(self::REFUSED_PATH);

		try {
			(new ConfigurationCheck())->settle(schema: $schema);
		} catch (InvalidArgumentException) {
		}

		$this->assertSame(['objectNameField' => 'title'], $schema->getConfiguration());
	}

	public function testTheCheckReadsThePropertiesTheWriteLeaves(): void {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-writeonly-paths' => ['secret.key']]);
		$schema->setProperties(['secret' => ['type' => 'object']]);

		(new ConfigurationCheck())->settle(schema: $schema);

		$this->assertSame(['x-openregister-writeonly-paths' => ['secret.key']], $schema->getConfiguration());
	}

	public function testCheckedAnswersWhatAWriteWouldStoreWithoutASchema(): void {
		$check = new ConfigurationCheck();

		$this->assertNull($check->checked(configuration: [], properties: null));
		$this->assertNull($check->checked(configuration: ['x-openregister-typo' => true], properties: null));
		$this->assertSame(['allowedTags' => ['a']], $check->checked(configuration: ['allowedTags' => ['a'], 'allowFiles' => 'yes'], properties: null));

		$this->expectException(InvalidArgumentException::class);
		$check->checked(configuration: self::REFUSED_PATH, properties: ['secret' => ['type' => 'object']]);
	}

	/**
	 * A calendar date check that records each block it is asked about and refuses a block declaring dates.
	 *
	 * @param array<int, array<string, mixed>> $asked The blocks asked about, filled by reference.
	 *
	 * @return CalendarDateDeclarationCheckInterface The check.
	 */
	private static function datesCheck(array &$asked): CalendarDateDeclarationCheckInterface {
		return new class($asked) implements CalendarDateDeclarationCheckInterface {
			/**
			 * @param array<int, array<string, mixed>> $asked The blocks asked about.
			 */
			public function __construct(private array &$asked) {
			}

			public function refuseUnusable(array $calendarConfig): void {
				$this->asked[] = $calendarConfig;
				if (isset($calendarConfig['dates']) === true) {
					throw new CalendarDateKindException('calendarProvider.dates refused by the contributed check');
				}
			}
		};
	}

	public function testTheContributedDateCheckIsAskedAboutTheCalendarBlock(): void {
		$asked = [];
		$check = new ConfigurationCheck(calendarDates: self::datesCheck(asked: $asked));

		$block = ['calendarProvider' => ['enabled' => false]];
		$this->assertSame($block, $check->checked(configuration: $block, properties: null));
		$this->assertSame([['enabled' => false]], $asked);

		$this->expectException(CalendarDateKindException::class);
		$check->checked(configuration: ['calendarProvider' => ['dates' => ['due' => ['kind' => 'x']]]], properties: null);
	}

	public function testARefusalOfTheContributedDateCheckKeepsTheEarlierConfiguration(): void {
		$asked  = [];
		$schema = self::stored();
		$schema->setConfiguration(['calendarProvider' => ['dates' => ['due' => ['kind' => 'x']]]]);

		try {
			(new ConfigurationCheck(calendarDates: self::datesCheck(asked: $asked)))->settle(schema: $schema);
			$this->fail('The contributed check refuses the block.');
		} catch (CalendarDateKindException $refusal) {
			$this->assertSame('calendarProvider.dates refused by the contributed check', $refusal->getMessage());
		}

		$this->assertSame(['objectNameField' => 'title'], $schema->getConfiguration());
		$this->assertCount(1, $asked);
	}

	public function testWithoutAContributedDateCheckTheDatesAreNotChecked(): void {
		$this->assertSame(
			['calendarProvider' => ['dates' => 'x']],
			(new ConfigurationCheck())->checked(configuration: ['calendarProvider' => ['dates' => 'x']], properties: null)
		);
	}
}
