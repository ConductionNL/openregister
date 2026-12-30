<?php

/**
 * The search handler reads the organisation boundary rules its caller gives it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchCore;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules;
use OCA\OpenRegister\Db\MagicMapper\ReadPosture;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\OrganisationContext;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealInterface;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * MagicMapper creates the organisation boundary rules and gives them to the
 * search handler, so a read the mapper runs outside the organisation context
 * is also outside it for the handler's own SQL.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchCore::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ReadPosture::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\DateTimeNormalizer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
class MagicSearchHandlerSharedBoundaryTest extends TestCase {

	/**
	 * The handler answers with the very rules object it was given.
	 *
	 * @return void
	 */
	public function testTheGivenRulesAreTheHandlersRules(): void {
		$access  = $this->access();
		$rules   = new OrganisationBoundaryRules(access: $access);
		$handler = $this->handler(access: $access, rules: $rules);

		self::assertSame(expected: $rules, actual: $handler->getOrganisationBoundary());
	}//end testTheGivenRulesAreTheHandlersRules()

	/**
	 * A read the caller runs outside the organisation context through the
	 * shared rules is outside it for the handler too.
	 *
	 * @return void
	 */
	public function testAReadOutsideTheContextIsSharedWithTheHandler(): void {
		$access  = $this->access();
		$rules   = new OrganisationBoundaryRules(access: $access);
		$handler = $this->handler(access: $access, rules: $rules);
		$schema  = new Schema();
		$posture = new ReadPosture(rbac: false, multitenancy: false, multitenancyExplicit: false);

		(new OrganisationContext())->run(
			organisationUuid: 'org-a',
			operation: function () use ($rules, $handler, $schema, $posture): void {
				self::assertTrue(condition: $handler->getOrganisationBoundary()->multitenancyApplies(schema: $schema, posture: $posture));

				$inside = $rules->outsideOrganisationContext(
					read: fn (): bool => $handler->getOrganisationBoundary()->multitenancyApplies(schema: $schema, posture: $posture)
				);

				self::assertFalse(condition: $inside);
				self::assertTrue(condition: $handler->getOrganisationBoundary()->multitenancyApplies(schema: $schema, posture: $posture));
			}
		);
	}//end testAReadOutsideTheContextIsSharedWithTheHandler()

	/**
	 * Without given rules the handler creates its own once and keeps them.
	 *
	 * @return void
	 */
	public function testWithoutGivenRulesTheHandlerCreatesThemOnce(): void {
		$handler = $this->handler(access: $this->access(), rules: null);

		$first = $handler->getOrganisationBoundary();

		self::assertInstanceOf(expected: OrganisationBoundaryRules::class, actual: $first);
		self::assertSame(expected: $first, actual: $handler->getOrganisationBoundary());
	}//end testWithoutGivenRulesTheHandlerCreatesThemOnce()

	/**
	 * The access collaborators, all mocked.
	 *
	 * @return MagicSearchAccess The bundle.
	 */
	private function access(): MagicSearchAccess {
		return new MagicSearchAccess(
			rbacHandler: $this->createMock(originalClassName: MagicRbacHandler::class),
			organizationHandler: $this->createMock(originalClassName: MagicOrganizationHandler::class),
			relatedRows: $this->createMock(originalClassName: RelatedRowQueryApplier::class),
			explicitReveal: $this->createMock(originalClassName: ExplicitRevealInterface::class)
		);
	}//end access()

	/**
	 * A search handler on a mocked connection.
	 *
	 * @param MagicSearchAccess              $access The access collaborators.
	 * @param OrganisationBoundaryRules|null $rules  The rules to give it, or none.
	 *
	 * @return MagicSearchHandler The handler.
	 */
	private function handler(MagicSearchAccess $access, ?OrganisationBoundaryRules $rules): MagicSearchHandler {
		$logger = new NullLogger();

		return new MagicSearchHandler(
			core: new MagicSearchCore(
				db: $this->createMock(originalClassName: IDBConnection::class),
				logger: $logger,
				schemaTypeConverter: new SchemaTypeConverter(),
				dateTimeNormalizer: new DateTimeNormalizer(logger: $logger)
			),
			access: $access,
			organisationBoundary: $rules
		);
	}//end handler()
}//end class
