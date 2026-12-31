<?php

/**
 * Promoting a scoped property: what it keeps, what it refuses, what it records.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use DateTimeImmutable;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Schemas\ScopedField;
use OCA\OpenRegister\Service\Schemas\ScopedPropertyException;
use OCA\OpenRegister\Service\Schemas\ScopedPropertyPromoter;
use OCA\OpenRegister\Service\Schemas\ScopedPropertyPromotion;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * `ScopedPropertyPromoter`.
 *
 */
#[CoversClass(\OCA\OpenRegister\Service\Schemas\ScopedPropertyPromoter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ScopedPropertyDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ScopedField::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ScopedPropertyPromotion::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\PropertyVocabularyException::class)]
final class ScopedPropertyPromoterTest extends TestCase {

	/**
	 * A promoter for the given caller.
	 *
	 * @param string|null $userId The caller, or null for no session user.
	 *
	 * @return ScopedPropertyPromoter The promoter.
	 */
	private function promoterFor(?string $userId): ScopedPropertyPromoter {
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($userId !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
		}

		$session->method('getUser')->willReturn($user);

		return new ScopedPropertyPromoter($session);
	}//end promoterFor()

	/**
	 * A schema with the given properties.
	 *
	 * @param array<string, mixed> $properties The properties.
	 *
	 * @return Schema The schema.
	 */
	private function schemaWith(array $properties): Schema {
		$schema = new Schema();
		$schema->setId(11);
		$schema->setProperties($properties);

		return $schema;
	}//end schemaWith()

	/**
	 * A property that is not there at all is refused, not invented.
	 *
	 * @return void
	 */
	public function testPromotingAMissingPropertyIsRefused(): void {
		$this->expectException(ScopedPropertyException::class);
		$this->expectExceptionMessage("There is no property 'salary' to promote.");

		$this->promoterFor('alice')->promote(schema: $this->schemaWith([]), property: 'salary');
	}//end testPromotingAMissingPropertyIsRefused()

	/**
	 * A blank scope is no scope, so it is refused like an unscoped property.
	 *
	 * @return void
	 */
	public function testPromotingABlankScopeIsRefused(): void {
		$this->expectException(ScopedPropertyException::class);

		$this->promoterFor('alice')->promote(
			schema: $this->schemaWith(['salary' => ['type' => 'number', 'scope' => '   ']]),
			property: 'salary'
		);
	}//end testPromotingABlankScopeIsRefused()

	/**
	 * Promotion leaves the other properties untouched.
	 *
	 * @return void
	 */
	public function testPromotionLeavesTheOtherPropertiesAlone(): void {
		$others   = ['name' => ['type' => 'string'], 'pay' => ['type' => 'number', 'scope' => 'team-b']];
		$promoted = $this->promoterFor('alice')->promote(
			schema: $this->schemaWith(['salary' => ['type' => 'number', 'scope' => 'team-a']] + $others),
			property: 'salary'
		);

		$this->assertSame(['salary' => ['type' => 'number']] + $others, $promoted);
	}//end testPromotionLeavesTheOtherPropertiesAlone()

	/**
	 * 🔴 PROMOTION DROPS THE SCOPE AND CHANGES NOTHING ELSE.
	 *
	 * That is what keeps the forty values: they live on the objects keyed by
	 * the property NAME. Renaming the property, or rebuilding it from a
	 * template, would leave forty objects holding a key nothing reads any more,
	 * and the loss would be silent because the objects would still save.
	 *
	 * @return void
	 */
	public function testPromotionKeepsTheNameAndEverythingElse(): void {
		$promoted = $this->promoterFor('alice')->promote(
			schema: $this->schemaWith([
				'salary' => ['type' => 'number', 'title' => 'Salaris', 'scope' => 'team-a', 'facetable' => true],
			]),
			property: 'salary'
		);

		$this->assertArrayHasKey('salary', $promoted, 'The name is the key the stored values are under.');
		$this->assertArrayNotHasKey('scope', $promoted['salary']);
		$this->assertSame('number', $promoted['salary']['type']);
		$this->assertSame('Salaris', $promoted['salary']['title']);
		$this->assertTrue($promoted['salary']['facetable']);
	}//end testPromotionKeepsTheNameAndEverythingElse()

	/**
	 * Promoting something that is not scoped is refused.
	 *
	 * Promoting it anyway would report an act that did not happen.
	 *
	 * @return void
	 */
	public function testPromotingAnUnscopedPropertyIsRefused(): void {
		$this->expectException(ScopedPropertyException::class);

		$this->promoterFor('alice')->promote(
			schema: $this->schemaWith(['name' => ['type' => 'string']]),
			property: 'name'
		);
	}//end testPromotingAnUnscopedPropertyIsRefused()

	/**
	 * The promotion record names its actor.
	 *
	 * "Who promoted this" is the question anyone reading the trail later is
	 * actually asking.
	 *
	 * @return void
	 */
	public function testThePromotionRecordNamesItsActor(): void {
		$record = $this->promoterFor('alice')->promotionRecord(
			promotion: new ScopedPropertyPromotion(
				schema: $this->schemaWith(['salary' => ['scope' => 'team-a']]),
				field: new ScopedField(property: 'salary', scope: 'team-a')
			),
			stampedAt: new DateTimeImmutable('2026-09-18T10:00:00+00:00')
		);

		$this->assertSame('scoped_property_promoted', $record['action']);
		$this->assertSame('alice', $record['actor']);
		$this->assertSame('salary', $record['property']);
		$this->assertSame('team-a', $record['fromScope']);
	}//end testThePromotionRecordNamesItsActor()
}//end class
