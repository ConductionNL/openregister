<?php

/**
 * A filter on one exact value the read rule would show the caller.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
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

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableHandler;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\ExplicitRevealQueryException;
use OCA\OpenRegister\Service\PropertyAccessRequest;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\PropertyRbacHandlerInterface;
use OCA\OpenRegister\Service\Query\PropertyReadGuard;
use OCA\OpenRegister\Service\Query\RelatedRowAccess;
use OCA\OpenRegister\Service\Query\RelatedRowLookups;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCA\OpenRegister\Service\SchemaProperty;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * `PropertyReadGuard::mayFilterOnValue()` and the applier that asks it.
 */
#[CoversClass(\OCA\OpenRegister\Service\Query\PropertyReadGuard::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaProperty::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyAccessRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowQueryApplier::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrderParameter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowExistsClause::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterApplication::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterReading::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowNames::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowReadRefusal::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowReferenceFollowing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowReferenceJoins::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSqlParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSubqueries::class)]
class PropertyReadGuardFilterValueTest extends TestCase {

	/**
	 * A character schema whose ownerUid is shown to game masters, and to a player on their own rows.
	 *
	 * @param array<mixed> $match The player rule's match.
	 *
	 * @return Schema The schema.
	 */
	private function schema(array $match = ['ownerUid' => '$userId']): Schema {
		$schema = new Schema();
		$schema->setProperties(
			[
				'name'     => ['type' => 'string'],
				'ownerUid' => [
					'type'          => 'string',
					'authorization' => ['read' => ['gamemasters', ['group' => 'larpers', 'match' => $match]]],
				],
			]
		);

		return $schema;
	}//end schema()

	/**
	 * A guard whose read rule admits `ownerUid` only on a row holding 'anna' (the caller).
	 *
	 * @param int|null $asked How many times the handler is expected to be asked; null when it does not matter.
	 *
	 * @return PropertyReadGuard The guard.
	 */
	private function guard(?int $asked): PropertyReadGuard {
		$rbac = $this->createMock(PropertyRbacHandler::class);
		$rbac->expects($asked === null ? $this->any() : $this->exactly($asked))->method('canReadProperty')->willReturnCallback(
			static fn (SchemaProperty $read, PropertyAccessRequest $request): bool => ($request->object[$read->name] ?? null) === 'anna'
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(PropertyRbacHandlerInterface::class)->willReturn($rbac);

		return new PropertyReadGuard(container: $container, logger: new NullLogger());
	}//end guard()

	/**
	 * The caller's own value is admitted; another value is not.
	 *
	 * @return void
	 */
	public function testTheCallersOwnValueIsAdmitted(): void {
		$guard = $this->guard(asked: 2);

		$this->assertTrue($guard->mayFilterOnValue(property: new SchemaProperty(schema: $this->schema(), name: 'ownerUid'), value: 'anna'));
		$this->assertFalse($guard->mayFilterOnValue(property: new SchemaProperty(schema: $this->schema(), name: 'ownerUid'), value: 'bob'));
	}//end testTheCallersOwnValueIsAdmitted()

	/**
	 * A rule that also looks at another field, a list or operator value, or plain group rules, are refused unasked.
	 *
	 * @return void
	 */
	public function testWhatTheValueCannotDecideIsRefusedUnasked(): void {
		$guard = $this->guard(asked: 0);

		$this->assertFalse(
			$guard->mayFilterOnValue(property: new SchemaProperty(schema: $this->schema(match: ['ownerUid' => '$userId', 'approved' => 'approved']), name: 'ownerUid'), value: 'anna')
		);
		$this->assertFalse($guard->mayFilterOnValue(property: new SchemaProperty(schema: $this->schema(), name: 'ownerUid'), value: ['anna', 'bob']));
		$this->assertFalse($guard->mayFilterOnValue(property: new SchemaProperty(schema: $this->schema(), name: 'ownerUid'), value: ['like' => '%a%']));

		$plain = new Schema();
		$plain->setProperties(['ownerUid' => ['type' => 'string', 'authorization' => ['read' => ['gamemasters']]]]);
		$this->assertFalse($guard->mayFilterOnValue(property: new SchemaProperty(schema: $plain, name: 'ownerUid'), value: 'anna'));
	}//end testWhatTheValueCannotDecideIsRefusedUnasked()

	/**
	 * A read rule written as one string, not a list, has no conditional rule: refused unasked.
	 *
	 * @return void
	 */
	public function testAReadRuleThatIsNotAListIsRefusedUnasked(): void {
		$single = new Schema();
		$single->setProperties(['ownerUid' => ['type' => 'string', 'authorization' => ['read' => 'gamemasters']]]);

		$this->assertFalse($this->guard(asked: 0)->mayFilterOnValue(property: new SchemaProperty(schema: $single, name: 'ownerUid'), value: 'anna'));
	}//end testAReadRuleThatIsNotAListIsRefusedUnasked()

	/**
	 * Fails closed without a container or with a handler that throws.
	 *
	 * @return void
	 */
	public function testItFailsClosed(): void {
		$this->assertFalse(
			(new PropertyReadGuard(container: null, logger: new NullLogger()))->mayFilterOnValue(property: new SchemaProperty(schema: $this->schema(), name: 'ownerUid'), value: 'anna')
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no handler'));

		$this->assertFalse(
			(new PropertyReadGuard(container: $container, logger: new NullLogger()))->mayFilterOnValue(property: new SchemaProperty(schema: $this->schema(), name: 'ownerUid'), value: 'anna')
		);
	}//end testItFailsClosed()

	/**
	 * The applier admits the caller's own value as a filter, and still refuses a sort or another value.
	 *
	 * @return void
	 */
	public function testTheApplierAdmitsTheOwnValueFilterOnly(): void {
		$guard   = $this->guard(asked: null);
		$applier = new RelatedRowQueryApplier(
			lookups: new RelatedRowLookups(schemaMapper: $this->createMock(SchemaMapper::class), tableHandler: $this->createMock(MagicTableHandler::class)),
			db: $this->createMock(IDBConnection::class),
			logger: new NullLogger(),
			access: new RelatedRowAccess(rbac: $this->createMock(MagicRbacHandler::class), logger: new NullLogger(), guard: $guard)
		);

		$applier->refuseUnreadableFilterOrSort(query: ['ownerUid' => 'anna'], schema: $this->schema());

		foreach ([['ownerUid' => 'bob'], ['ownerUid' => 'anna', '_order' => ['ownerUid' => 'ASC']]] as $query) {
			try {
				$applier->refuseUnreadableFilterOrSort(query: $query, schema: $this->schema());
				$this->fail('refused expected for '.json_encode($query));
			} catch (ExplicitRevealQueryException $e) {
				$this->assertStringContainsString('ownerUid', $e->getMessage());
			}
		}
	}//end testTheApplierAdmitsTheOwnValueFilterOnly()
}//end class
