<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacQueryInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess;
use OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules;
use OCA\OpenRegister\Db\MagicMapper\ReadPosture;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\OrganisationContext;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The organisation boundary decisions MagicSearchHandler, MagicMapper and the aggregation runner share.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ReadPosture::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
final class OrganisationBoundaryRulesTest extends TestCase {

	/**
	 * The RBAC handler the rules ask.
	 *
	 * @var MagicRbacQueryInterface&MockObject
	 */
	private MagicRbacQueryInterface&MockObject $rbac;

	protected function setUp(): void {
		$this->rbac = $this->createMock(MagicRbacQueryInterface::class);
	}

	private function rules(): OrganisationBoundaryRules {
		return new OrganisationBoundaryRules(
			access: new MagicSearchAccess(
				rbacHandler: $this->rbac,
				organizationHandler: $this->createMock(MagicOrganizationHandler::class),
				relatedRows: $this->createMock(RelatedRowQueryApplier::class),
			)
		);
	}

	private function schema(array $authorization = []): Schema {
		$schema = new Schema();
		$schema->setAuthorization($authorization);

		return $schema;
	}

	public function testAPublicReadRuleThatLiftsTheFilterTurnsMultitenancyOff(): void {
		$this->rbac->method('publicReadLiftsOrganisationFilter')->willReturn(true);
		$schema = $this->schema(['read' => ['public']]);

		$this->assertFalse($this->rules()->resolveMultitenancyFlag(_multitenancy: true, multitenancyExplicit: false, schema: $schema));
		$this->assertTrue($this->rules()->resolveMultitenancyFlag(_multitenancy: true, multitenancyExplicit: true, schema: $schema));
	}

	public function testAConditionalPublicRuleCountsAsPublic(): void {
		$this->rbac->method('publicReadLiftsOrganisationFilter')->willReturn(true);

		$this->assertFalse(
			$this->rules()->resolveMultitenancyFlag(
				_multitenancy: true,
				multitenancyExplicit: false,
				schema: $this->schema(['read' => [['group' => 'public']]])
			)
		);
	}

	public function testASchemaWithoutPublicReadKeepsTheFlag(): void {
		$this->rbac->method('publicReadLiftsOrganisationFilter')->willReturn(true);
		$schema = $this->schema(['read' => ['editors']]);

		$this->assertTrue($this->rules()->resolveMultitenancyFlag(_multitenancy: true, multitenancyExplicit: false, schema: $schema));
		$this->assertFalse($this->rules()->resolveMultitenancyFlag(_multitenancy: false, multitenancyExplicit: false, schema: $schema));
	}

	public function testAnActiveOrganisationContextAlwaysBoundsTheRead(): void {
		$rules = $this->rules();
		$schema = $this->schema(['read' => ['public']]);
		$this->rbac->method('publicReadLiftsOrganisationFilter')->willReturn(true);

		$inside = (new OrganisationContext())->run(
			'org-1',
			fn (): array => [
				$rules->resolveMultitenancyFlag(_multitenancy: false, multitenancyExplicit: false, schema: $schema),
				$rules->outsideOrganisationContext(
					read: fn (): bool => $rules->resolveMultitenancyFlag(_multitenancy: false, multitenancyExplicit: false, schema: $schema)
				),
				$rules->resolveMultitenancyFlag(_multitenancy: false, multitenancyExplicit: false, schema: $schema),
			]
		);

		$this->assertSame([true, false, true], $inside);
	}

	public function testMultitenancyAppliesWithoutRbacAndNotWhenOff(): void {
		$schema  = $this->schema();
		$noRbac  = new ReadPosture(rbac: false, multitenancy: true, multitenancyExplicit: false);
		$off     = new ReadPosture(rbac: true, multitenancy: false, multitenancyExplicit: false);

		$this->assertTrue($this->rules()->multitenancyApplies(schema: $schema, posture: $noRbac));
		$this->assertFalse($this->rules()->multitenancyApplies(schema: $schema, posture: $off));
	}

	public function testRbacThatBypassesMultitenancyWaivesTheBoundaryUnlessAGrantIsHeld(): void {
		$this->rbac->method('hasConditionalRulesBypassingMultitenancy')->willReturn(true);
		$this->rbac->method('currentCallerHoldsObjectGrants')->willReturnOnConsecutiveCalls(false, true);
		$schema = $this->schema();

		$this->assertTrue($this->rules()->organisationBoundaryWaivedByRbac(schema: $schema));
		$this->assertFalse($this->rules()->organisationBoundaryWaivedByRbac(schema: $schema));
	}

	public function testOrganisationlessRowsNeedRbacAndNoExplicitMultitenancy(): void {
		$this->rbac->method('admitsOrganisationlessRowsThroughCascade')->willReturn(true);
		$schema = $this->schema();

		$this->assertTrue($this->rules()->organisationlessRowsAdmittedByRbac(schema: $schema));
		$noRbac   = new ReadPosture(rbac: false, multitenancy: true, multitenancyExplicit: false);
		$explicit = new ReadPosture(rbac: true, multitenancy: true, multitenancyExplicit: true);
		$this->assertFalse($this->rules()->organisationlessRowsAdmitted(schema: $schema, posture: $noRbac));
		$this->assertFalse($this->rules()->organisationlessRowsAdmitted(schema: $schema, posture: $explicit));
	}

	public function testTheCrossOrganisationBranchIsTheRbacHandlersAnswer(): void {
		$this->rbac->method('hasCrossOrganisationBranch')->willReturnOnConsecutiveCalls(true, false);

		$this->assertTrue($this->rules()->organisationBoundaryHasCrossOrganisationBranch(schema: $this->schema()));
		$this->assertFalse($this->rules()->organisationBoundaryHasCrossOrganisationBranch(schema: $this->schema()));
	}

	public function testTheContextIsRestoredWhenTheReadThrows(): void {
		$rules = $this->rules();
		$schema = $this->schema();

		$after = (new OrganisationContext())->run(
			'org-1',
			function () use ($rules, $schema): bool {
				try {
					$rules->outsideOrganisationContext(read: fn () => throw new \RuntimeException('boom'));
				} catch (\RuntimeException) {
					// The throw is the point: what matters is the context afterwards.
				}

				return $rules->resolveMultitenancyFlag(_multitenancy: false, multitenancyExplicit: false, schema: $schema);
			}
		);

		$this->assertTrue($after);
	}
}
