<?php

/**
 * Unit tests for RelatedRowFieldCheck: the fields a related-row filter may match on.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ExplicitRevealQueryException;
use OCA\OpenRegister\Service\Query\PropertyReadGuard;
use OCA\OpenRegister\Service\Query\RelatedRowFieldCheck;
use OCA\OpenRegister\Service\Query\RelatedRowFilter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A condition field or `_related` foreign key the caller may not read, that is
 * reveal-only, or that is not a property of the related schema is refused.
 */
#[CoversClass(\OCA\OpenRegister\Service\Query\RelatedRowFieldCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\PropertyReadGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
final class RelatedRowFieldCheckTest extends TestCase {

	/**
	 * The check, with a guard without a container (fails closed on a governed schema).
	 *
	 * @return RelatedRowFieldCheck
	 */
	private function check(): RelatedRowFieldCheck {
		return new RelatedRowFieldCheck(guard: new PropertyReadGuard(container: null, logger: new NullLogger()));
	}//end check()

	/**
	 * A schema with these properties.
	 *
	 * @param array<string, array<string, mixed>> $properties The properties.
	 *
	 * @return Schema
	 */
	private static function schema(array $properties): Schema {
		$schema = new Schema();
		$schema->setProperties($properties);
		return $schema;
	}//end schema()

	/**
	 * A condition on a reveal-only property is refused with its own exception,
	 * before the property read rule is consulted.
	 *
	 * @return void
	 */
	public function testAConditionOnARevealOnlyPropertyIsRefused(): void {
		$schema = self::schema(properties: [
			'case' => ['type' => 'string'],
			'bsn' => ['type' => 'string', 'authorization' => ['reveal' => 'explicit']],
		]);
		$filter = new RelatedRowFilter(
			schema: 'person',
			foreignKey: 'case',
			conditions: [['field' => 'bsn', 'operator' => 'eq', 'value' => '123']]
		);

		$this->expectException(exception: ExplicitRevealQueryException::class);
		$this->expectExceptionMessage(message: '\'bsn\' is shown only on request, so a related-row filter cannot match on it.');
		$this->check()->assertReadable(filter: $filter, schema: $schema);
	}//end testAConditionOnARevealOnlyPropertyIsRefused()

	/**
	 * An inverse filter also reads its foreign key, so a reveal-only foreign key is refused too.
	 *
	 * @return void
	 */
	public function testARevealOnlyForeignKeyIsRefusedOnAnInverseFilter(): void {
		$schema = self::schema(properties: [
			'kind' => ['type' => 'string'],
			'owner' => ['type' => 'string', 'authorization' => ['reveal' => 'explicit']],
		]);
		$filter = new RelatedRowFilter(
			schema: 'person',
			foreignKey: 'owner',
			conditions: []
		);

		$this->expectException(exception: ExplicitRevealQueryException::class);
		$this->expectExceptionMessage(message: '\'owner\' is shown only on request');
		$this->check()->assertReadable(filter: $filter, schema: $schema);
	}//end testARevealOnlyForeignKeyIsRefusedOnAnInverseFilter()

	/**
	 * On a schema with property-level rules and no container to check them, a
	 * plain property is refused as unreadable rather than matched unchecked.
	 *
	 * @return void
	 */
	public function testAnUncheckablePropertyIsRefused(): void {
		$schema = self::schema(properties: [
			'kind' => ['type' => 'string'],
			'owner' => ['type' => 'string', 'authorization' => ['reveal' => 'explicit']],
		]);
		$filter = new RelatedRowFilter(
			schema: 'person',
			foreignKey: 'case',
			conditions: [['field' => 'kind', 'operator' => 'eq', 'value' => 'a']],
			direction: RelatedRowFilter::DIRECTION_FORWARD
		);

		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: '\'kind\' is not a property of schema \'person\' that a related-row filter can match on.');
		$this->check()->assertReadable(filter: $filter, schema: $schema);
	}//end testAnUncheckablePropertyIsRefused()

	/**
	 * A forward filter does not read its foreign key on the related schema; plain
	 * readable properties pass.
	 *
	 * @return void
	 */
	public function testAForwardFilterOnReadablePropertiesPasses(): void {
		$schema = self::schema(properties: ['case' => ['type' => 'string'], 'status' => ['type' => 'string']]);
		$filter = new RelatedRowFilter(
			schema: 'aanvraag',
			foreignKey: 'notOnThisSchema',
			conditions: [['field' => 'status', 'operator' => 'eq', 'value' => 'open'], ['field' => 'case', 'operator' => 'eq', 'value' => 'c-1']],
			direction: RelatedRowFilter::DIRECTION_FORWARD
		);

		$this->check()->assertReadable(filter: $filter, schema: $schema);
		self::addToAssertionCount(count: 1);
	}//end testAForwardFilterOnReadablePropertiesPasses()

	/**
	 * An inverse filter whose foreign key is not a property of the related schema is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownForeignKeyIsRefused(): void {
		$schema = self::schema(properties: ['status' => ['type' => 'string']]);
		$filter = new RelatedRowFilter(
			schema: 'aanvraag',
			foreignKey: 'case',
			conditions: [['field' => 'status', 'operator' => 'eq', 'value' => 'open']]
		);

		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: '\'case\' is not a property of schema \'aanvraag\' that a related-row filter can match on.');
		$this->check()->assertReadable(filter: $filter, schema: $schema);
	}//end testAnUnknownForeignKeyIsRefused()
}//end class
