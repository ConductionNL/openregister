<?php

/**
 * Reading and checking `x-openregister-relationship-grants` (REQ-GSR-002).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use DateTime;
use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\AccessDeclarationChecks;
use OCA\OpenRegister\Service\Rbac\PartyRelationship;
use OCA\OpenRegister\Service\Rbac\RelationshipGrantDeclaration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The declaration, the relationship record's period and the save-time refusal.
 */
#[CoversClass(\OCA\OpenRegister\Service\Rbac\RelationshipGrantDeclaration::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\PartyRelationship::class)]
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\AccessDeclarationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RelationshipTerms::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\DeclarationNames::class)]
class RelationshipGrantDeclarationTest extends TestCase {

	/**
	 * A valid declaration: a gemachtigde reads, a guardian reads and updates.
	 *
	 * @return array<string, mixed> The block.
	 */
	private static function valid(): array {
		return ['types' => ['gemachtigde' => ['read'], 'guardian' => ['read', 'update']], 'actsAs' => ['self']];
	}//end valid()

	/**
	 * A schema carrying the block.
	 *
	 * @param mixed $block The block.
	 *
	 * @return Schema The schema.
	 */
	private static function schemaWith(mixed $block): Schema {
		$schema = new Schema();
		$schema->setConfiguration([RelationshipGrantDeclaration::ANNOTATION => $block]);

		return $schema;
	}//end schemaWith()

	/**
	 * A valid block reads with pipelinq's field names by default.
	 *
	 * @return void
	 */
	public function testAValidBlockReadsWithTheDefaultFields(): void {
		$declaration = RelationshipGrantDeclaration::fromSchema(schema: self::schemaWith(block: self::valid()));

		$this->assertNotNull($declaration);
		$this->assertSame(['read'], $declaration->verbsFor(type: 'gemachtigde'));
		$this->assertSame(['gemachtigde', 'guardian'], $declaration->typesGranting(verb: 'read'));
		$this->assertSame(['guardian'], $declaration->typesGranting(verb: 'update'));
		$this->assertSame([], $declaration->typesGranting(verb: 'delete'));
		$this->assertSame(RelationshipGrantDeclaration::DEFAULT_FIELDS, $declaration->fields);
		$this->assertSame([], $declaration->recordRoles);
	}//end testAValidBlockReadsWithTheDefaultFields()

	/**
	 * A field may be renamed; the others keep their default.
	 *
	 * @return void
	 */
	public function testAFieldCanBeRenamed(): void {
		$declaration = RelationshipGrantDeclaration::fromBlock(block: self::valid() + ['fields' => ['end' => 'einddatum']]);

		$this->assertSame('einddatum', $declaration?->fields['end']);
		$this->assertSame('fromContact', $declaration?->fields['from']);
	}//end testAFieldCanBeRenamed()

	/**
	 * Every malformed block is refused and reads as no declaration.
	 *
	 * @return void
	 */
	public function testMalformedBlocksAreRefusedAndGrantNothing(): void {
		$cases = [
			'a list' => [['read']],
			'no types' => [['actsAs' => ['self']]],
			'types as a list' => [['types' => ['read'], 'actsAs' => ['self']]],
			'empty verbs' => [['types' => ['gemachtigde' => []], 'actsAs' => ['self']]],
			'manage' => [['types' => ['gemachtigde' => ['read', 'manage']], 'actsAs' => ['self']]],
			'no actsAs' => [['types' => ['gemachtigde' => ['read']]]],
			'empty actsAs' => [['types' => ['gemachtigde' => ['read']], 'actsAs' => []]],
			'recordRoles not a list' => [self::valid() + ['recordRoles' => 'aanvrager']],
			'unknown field' => [self::valid() + ['fields' => ['kind' => 'x']]],
			'blank field' => [self::valid() + ['fields' => ['to' => ' ']]],
			'fields as a list' => [self::valid() + ['fields' => ['einddatum']]],
			'fields as a word' => [self::valid() + ['fields' => 'einddatum']],
			'actsAs as a word' => [['types' => ['gemachtigde' => ['read']], 'actsAs' => 'self']],
			'actsAs as a map' => [['types' => ['gemachtigde' => ['read']], 'actsAs' => ['rol' => 'self']]],
			'actsAs with a blank' => [['types' => ['gemachtigde' => ['read']], 'actsAs' => ['self', ' ']]],
		];

		foreach ($cases as $name => [$block]) {
			$this->assertNotSame([], RelationshipGrantDeclaration::errorsOf(block: $block), $name . ' was accepted');
			$this->assertNull(RelationshipGrantDeclaration::fromBlock(block: $block), $name . ' grants');
		}
	}//end testMalformedBlocksAreRefusedAndGrantNothing()

	/**
	 * A field map given as a list names the fault in words a schema author can act on.
	 *
	 * @return void
	 */
	public function testAFieldListIsRefusedNamingTheMap(): void {
		$this->assertSame(
			['`fields` must map from, to, type, start and end to property names'],
			RelationshipGrantDeclaration::errorsOf(block: self::valid() + ['fields' => ['einddatum']])
		);
	}//end testAFieldListIsRefusedNamingTheMap()

	/**
	 * A schema without the key declares nothing.
	 *
	 * @return void
	 */
	public function testAnAbsentDeclarationIsNull(): void {
		$this->assertNull(RelationshipGrantDeclaration::fromSchema(schema: new Schema()));
		$this->assertNull(RelationshipGrantDeclaration::fromSchema(schema: null));
	}//end testAnAbsentDeclarationIsNull()

	/**
	 * The save path refuses a malformed declaration and accepts a valid one.
	 *
	 * @return void
	 */
	public function testTheSavePathRefusesAMalformedDeclaration(): void {
		$checks = new AccessDeclarationChecks(logger: new NullLogger());
		$checks->checkRelationshipGrants(schema: self::schemaWith(block: self::valid()));

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('may not include manage');
		$checks->checkRelationshipGrants(schema: self::schemaWith(block: ['types' => ['x' => ['manage']], 'actsAs' => ['self']]));
	}//end testTheSavePathRefusesAMalformedDeclaration()

	/**
	 * The period is inclusive at both ends and open where a bound is missing.
	 *
	 * @return void
	 */
	public function testTheRelationshipPeriodWithAClockFixture(): void {
		$declaration = RelationshipGrantDeclaration::fromBlock(block: self::valid());
		$data = ['fromContact' => 'a', 'toContact' => 'b', 'type' => 'gemachtigde', 'startDate' => '2026-03-01', 'endDate' => '2026-03-31'];
		$relationship = PartyRelationship::fromData(record: ['uuid' => 'r1', 'data' => $data], declaration: $declaration);

		$this->assertNotNull($relationship);
		$this->assertFalse($relationship->isCurrentOn(now: new DateTime('2026-02-28 23:59:59')));
		$this->assertTrue($relationship->isCurrentOn(now: new DateTime('2026-03-01 00:00:00')));
		$this->assertTrue($relationship->isCurrentOn(now: new DateTime('2026-03-31 23:59:59')));
		$this->assertFalse($relationship->isCurrentOn(now: new DateTime('2026-04-01 00:00:00')));

		$open = PartyRelationship::fromData(record: ['uuid' => 'r2', 'data' => ['startDate' => null, 'endDate' => ''] + $data], declaration: $declaration);
		$this->assertTrue($open?->isCurrentOn(now: new DateTime('1999-01-01')));
		$this->assertTrue($open?->isCurrentOn(now: new DateTime('2099-01-01')));
	}//end testTheRelationshipPeriodWithAClockFixture()

	/**
	 * A record missing an end, a type, or with an unreadable date is no relationship.
	 *
	 * @return void
	 */
	public function testAnIncompleteRecordIsNoRelationship(): void {
		$declaration = RelationshipGrantDeclaration::fromBlock(block: self::valid());
		$data = ['fromContact' => 'a', 'toContact' => 'b', 'type' => 'gemachtigde'];

		$this->assertNotNull(PartyRelationship::fromData(record: ['uuid' => 'r', 'data' => $data], declaration: $declaration));
		$this->assertSame('a', PartyRelationship::fromData(record: ['uuid' => 'r', 'data' => ['fromContact' => ['uuid' => 'a']] + $data], declaration: $declaration)?->from);
		$this->assertNull(PartyRelationship::fromData(record: ['uuid' => 'r', 'data' => ['fromContact' => null] + $data], declaration: $declaration));
		$this->assertNull(PartyRelationship::fromData(record: ['uuid' => 'r', 'data' => ['type' => ''] + $data], declaration: $declaration));
		$this->assertNull(PartyRelationship::fromData(record: ['uuid' => 'r', 'data' => ['endDate' => 'morgen misschien'] + $data], declaration: $declaration));
		$this->assertNull(PartyRelationship::fromData(record: ['uuid' => 'r', 'data' => ['startDate' => 20260101] + $data], declaration: $declaration));
	}//end testAnIncompleteRecordIsNoRelationship()
}//end class
