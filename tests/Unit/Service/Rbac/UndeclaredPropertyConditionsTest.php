<?php

/**
 * A rule on a property the schema does not declare matches no record, on a single read as on a list.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\ConditionUserResolvers;
use OCA\OpenRegister\Service\OperatorEvaluator;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\UndeclaredPropertyConditions::class)]
#[CoversClass(\OCA\OpenRegister\Service\ConditionMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NestedMatchPath::class)]
#[UsesClass(\OCA\OpenRegister\Service\OperatorEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RecordMetadataConditions::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConditionUserResolvers::class)]
class UndeclaredPropertyConditionsTest extends TestCase {

	/**
	 * A matcher whose container finds schema 7 declaring `status` and `owner`.
	 *
	 * @param bool $schemaReadFails Whether reading the schema throws.
	 *
	 * @return ConditionMatcher The matcher.
	 */
	private function matcher(bool $schemaReadFails = false): ConditionMatcher {
		$schema = new Schema();
		$schema->setProperties(['status' => ['type' => 'string'], 'owner' => ['type' => 'object']]);

		$schemas = $this->createMock(SchemaMapperInterface::class);
		if ($schemaReadFails === true) {
			$schemas->method('find')->willThrowException(new RuntimeException('gone'));
		} else {
			$schemas->method('find')->willReturn($schema);
		}

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): mixed => ($id === SchemaMapperInterface::class ? $schemas : null)
		);

		return new ConditionMatcher(
			new ConditionUserResolvers($this->createMock(IUserSession::class)),
			$container,
			new \OCA\OpenRegister\Service\ConditionComparison(new OperatorEvaluator(logger: new NullLogger())),
			new NullLogger()
		);
	}//end matcher()

	/**
	 * A record of schema 7 with only a title.
	 *
	 * @return array<string, mixed> The envelope.
	 */
	private function record(): array {
		return ['title' => 'x', '@self' => ['schema' => '7']];
	}//end record()

	public function testAnUndeclaredPropertyGrantsNothing(): void {
		$this->assertFalse($this->matcher()->objectMatchesConditions(object: $this->record(), match: ['bogus' => null]));
		$this->assertFalse($this->matcher()->objectMatchesConditions(object: $this->record(), match: ['bogus' => ['$exists' => false]]));
		$this->assertFalse($this->matcher()->objectMatchesConditions(object: $this->record(), match: ['bogus.deep' => null]));
	}

	public function testAnUndeclaredPropertySelectsTheRowForADenial(): void {
		$this->assertTrue($this->matcher()->namesUnknownMetadata(match: ['bogus' => 'x'], object: $this->record()));
	}

	public function testADeclaredPropertyTheRecordLacksStillReadsAsNull(): void {
		$this->assertTrue($this->matcher()->objectMatchesConditions(object: $this->record(), match: ['status' => null]));
		$this->assertTrue($this->matcher()->objectMatchesConditions(object: $this->record(), match: ['owner.id' => null]));
	}

	public function testAKeyTheRecordCarriesIsNotJudgedByTheSchema(): void {
		$this->assertTrue($this->matcher()->objectMatchesConditions(object: $this->record(), match: ['title' => 'x']));
	}

	public function testWithoutAReadableSchemaNothingIsRefusedHere(): void {
		$this->assertTrue($this->matcher(schemaReadFails: true)->objectMatchesConditions(object: $this->record(), match: ['bogus' => null]));
		$this->assertTrue($this->matcher()->objectMatchesConditions(object: ['title' => 'x'], match: ['bogus' => null]));
	}

	public function testTheListPathIsUnchanged(): void {
		$this->assertFalse($this->matcher()->namesUnknownMetadata(match: ['bogus' => 'x']));
	}

	/**
	 * On find a dotted key reads inside an object property, with the list query's limits (openregister#1472).
	 *
	 * @return void
	 */
	public function testANestedKeyReadsInsideAnObjectProperty(): void {
		$record = ['owner' => ['viewers' => ['g1', 'g2'], 'name' => 'alice', 'gone' => null], 'status' => 'open', '@self' => ['schema' => '7']];
		$matcher = $this->matcher();

		$this->assertTrue($matcher->objectMatchesConditions(object: $record, match: ['owner.viewers' => ['$contains' => 'g2']]));
		$this->assertFalse($matcher->objectMatchesConditions(object: $record, match: ['owner.viewers' => ['$contains' => 'g3']]));
		$this->assertTrue($matcher->objectMatchesConditions(object: $record, match: ['owner.name' => 'alice']));
		$this->assertTrue($matcher->objectMatchesConditions(object: $record, match: ['owner.name' => ['$in' => ['bob', 'alice']]]));
		$this->assertFalse($matcher->objectMatchesConditions(object: $record, match: ['owner.name' => ['$ne' => 'alice']]));
		$this->assertTrue($matcher->objectMatchesConditions(object: $record, match: ['owner.gone' => null, 'owner.none' => ['$exists' => false]]));
		$this->assertFalse($matcher->objectMatchesConditions(object: $record, match: ['owner.none' => ['$ne' => 'x']]));

		// A nested value is the stored JSON, not an unwrapped relation, as on the list.
		$related = ['owner' => ['manager' => ['id' => 'alice']], '@self' => ['schema' => '7']];
		$this->assertFalse($matcher->objectMatchesConditions(object: $related, match: ['owner.manager' => 'alice']));
		$this->assertTrue($matcher->objectMatchesConditions(object: $related, match: ['owner.manager.id' => 'alice']));

		// What the list query cannot compile denies on find too.
		$this->assertFalse($matcher->objectMatchesConditions(object: $record, match: ['owner.name' => ['$gte' => 'a']]));
		$this->assertFalse($matcher->objectMatchesConditions(object: $record, match: ['status.x' => null]));
		$this->assertFalse($matcher->objectMatchesConditions(object: $record, match: ['owner..name' => 'alice']));
		$this->assertTrue($matcher->namesUnknownMetadata(match: ['owner.name' => ['$gte' => 'a']]));
		$this->assertFalse($matcher->namesUnknownMetadata(match: ['owner.name' => 'alice']));
	}
}
