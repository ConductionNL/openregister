<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Confidentiality;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\ConditionUserResolvers;
use OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadAsk;
use OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate;
use OCA\OpenRegister\Service\OperatorEvaluator;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * The single-object read the confidentiality block admits or refuses.
 *
 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-read-access-to-a-classified-object-must-require-tier-clearance-or-a-met-release-condition
 */
#[CoversClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityRule::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConditionMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConditionUserResolvers::class)]
#[UsesClass(\OCA\OpenRegister\Service\OperatorEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\ComparableInstants::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RecordMetadataConditions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UndeclaredPropertyConditions::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\AnnotationVocabulary::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NestedMatchPath::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadAsk::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ConfidentialityReadGateTest extends TestCase {

	private const PROPERTIES = [
		'confidentialityTier' => ['type' => 'string'],
		'confidentialityGround' => ['type' => 'string'],
		'confidentialityReleaseUntil' => ['type' => 'string', 'format' => 'date-time'],
	];

	private const BESLUIT = [
		'tiers' => ['public', 'confidential'],
		'tierProperty' => 'confidentialityTier',
		'groundProperty' => 'confidentialityGround',
		'releaseAtProperty' => 'confidentialityReleaseUntil',
		'clearance' => ['confidential' => 'raadsleden'],
	];

	/**
	 * The gate over a real matcher, logging to the given logger.
	 *
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return ConfidentialityReadGate
	 */
	private function gate(?LoggerInterface $logger = null): ConfidentialityReadGate {
		$matcher = new ConditionMatcher(
			new ConditionUserResolvers($this->createMock(IUserSession::class)),
			$this->createMock(ContainerInterface::class),
			new OperatorEvaluator(new NullLogger()),
			new NullLogger()
		);

		return new ConfidentialityReadGate(matcher: $matcher, logger: ($logger ?? new NullLogger()));
	}

	/**
	 * A besluit schema carrying the given block, or none.
	 *
	 * @param array<string, mixed>|null $block The block.
	 * @param int                       $id    The schema id.
	 *
	 * @return Schema
	 */
	private static function schema(?array $block = self::BESLUIT, int $id = 4401): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug('besluit');
		$schema->setProperties(self::PROPERTIES);
		$configuration = [];
		if ($block !== null) {
			$configuration['x-openregister-confidentiality'] = $block;
		}

		$schema->setConfiguration($configuration);

		return $schema;
	}

	/**
	 * Whether pieter (no clearance), in the given groups, is refused the object.
	 *
	 * @param array<string, mixed> $object The object data.
	 * @param array<int, string>   $groups The caller's groups.
	 * @param Schema|null          $schema The schema.
	 * @param string|null          $userId The caller.
	 *
	 * @return bool
	 */
	private function refused(array $object, array $groups = ['staff'], ?Schema $schema = null, ?string $userId = 'pieter'): bool {
		return $this->gate()->refuses(ask: (new ConfidentialityReadAsk(schema: ($schema ?? self::schema()), action: 'read'))->about(envelope: $object, owner: 'someone-else')->askedBy(userId: $userId, groups: $groups));
	}

	/**
	 * @spec openspec/specs/confidentiality-classification/spec.md#scenario-read-denied-below-clearance-and-before-release
	 */
	public function testReadIsRefusedBelowClearanceAndBeforeRelease(): void {
		$this->assertTrue($this->refused(['confidentialityTier' => 'confidential']));
	}

	public function testReadIsAdmittedWithClearance(): void {
		$this->assertFalse($this->refused(['confidentialityTier' => 'confidential'], ['raadsleden']));
	}

	public function testAPastReleaseAdmitsRegardlessOfClearance(): void {
		$besluit = ['confidentialityTier' => 'confidential', 'confidentialityReleaseUntil' => '2020-01-01T00:00:00+00:00'];
		$this->assertFalse($this->refused($besluit));
		$this->assertFalse($this->refused($besluit, [], null, null), 'an anonymous caller too');
	}

	public function testAFutureReleaseDoesNotAdmit(): void {
		$besluit = ['confidentialityTier' => 'confidential', 'confidentialityReleaseUntil' => '2099-01-01T00:00:00+00:00'];
		$this->assertTrue($this->refused($besluit));
	}

	/**
	 * @spec openspec/specs/confidentiality-classification/spec.md#scenario-an-unset-or-unknown-tier-reads-as-the-least-restrictive-tier
	 */
	public function testTheLeastRestrictiveTierAnUnsetTierAndAnUnknownTierAreOpen(): void {
		$this->assertFalse($this->refused(['confidentialityTier' => 'public']));
		$this->assertFalse($this->refused([]));
		$this->assertFalse($this->refused(['confidentialityTier' => 'unheard-of']));
	}

	public function testATierWithoutClearanceInheritsTheLessRestrictiveRequirement(): void {
		$schema = self::schema(['tiers' => ['public', 'internal', 'confidential'], 'tierProperty' => 'confidentialityTier', 'clearance' => ['confidential' => 'raadsleden']]);
		$this->assertFalse($this->refused(['confidentialityTier' => 'internal'], ['staff'], $schema));
		$this->assertTrue($this->refused(['confidentialityTier' => 'confidential'], ['staff'], $schema));
	}

	public function testTheOwnerAndAnAdministratorPass(): void {
		$besluit = ['confidentialityTier' => 'confidential'];
		$owner = $this->gate()->refuses(ask: (new ConfidentialityReadAsk(schema: self::schema(), action: 'read'))->about(envelope: $besluit, owner: 'pieter')->askedBy(userId: 'pieter', groups: []));
		$admin = $this->gate()->refuses(ask: (new ConfidentialityReadAsk(schema: self::schema(), action: 'read'))->about(envelope: $besluit, owner: 'someone-else')->askedBy(userId: 'root', groups: ['admin']));

		$this->assertFalse($owner);
		$this->assertFalse($admin);
	}

	/**
	 * Nextcloud's verdict wins over the group list: an `admin` member outside the allowed range is narrowed.
	 *
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
	 */
	public function testNextcloudsAdministratorVerdictWinsOverTheGroupList(): void {
		$besluit = ['confidentialityTier' => 'confidential'];
		$outsideRange = $this->gate()->refuses(ask: (new ConfidentialityReadAsk(schema: self::schema(), action: 'read'))->about(envelope: $besluit, owner: 'someone-else')->askedBy(userId: 'root', groups: ['admin'])->administrator(administrator: false));
		$insideRange  = $this->gate()->refuses(ask: (new ConfidentialityReadAsk(schema: self::schema(), action: 'read'))->about(envelope: $besluit, owner: 'someone-else')->askedBy(userId: 'root', groups: ['admin'])->administrator(administrator: true));

		$this->assertTrue($outsideRange);
		$this->assertFalse($insideRange);
	}

	public function testAnAnonymousCallerIsNeverTheOwnerOfAnUnownedObject(): void {
		$refused = $this->gate()->refuses(ask: (new ConfidentialityReadAsk(schema: self::schema(), action: 'read'))->about(envelope: ['confidentialityTier' => 'confidential'], owner: null)->askedBy(userId: null, groups: []));
		$this->assertTrue($refused);
	}

	public function testOnlyTheReadIsGoverned(): void {
		$refused = $this->gate()->refuses(ask: (new ConfidentialityReadAsk(schema: self::schema(), action: 'update'))->about(envelope: ['confidentialityTier' => 'confidential'], owner: 'someone-else')->askedBy(userId: 'pieter', groups: []));
		$this->assertFalse($refused);
	}

	/**
	 * A schema without the annotation gets no rule and its reads are not refused.
	 *
	 * @spec openspec/specs/confidentiality-classification/spec.md#scenario-a-schema-with-no-confidentiality-annotation-is-unaffected
	 */
	public function testASchemaWithoutTheBlockIsUnaffected(): void {
		$this->assertNull(ConfidentialityReadGate::ruleFor(self::schema(null)));
		$this->assertFalse($this->refused(['confidentialityTier' => 'confidential'], [], self::schema(null)));
	}

	/**
	 * An invalid annotation hides every tiered object from a non-owner and logs the schema and the error.
	 *
	 * @spec openspec/specs/confidentiality-classification/spec.md#scenario-an-invalid-annotation-denies-read-rather-than-granting-it
	 */
	public function testAnInvalidBlockFailsClosedAndLogsAnError(): void {
		$invalid = array_merge(self::BESLUIT, ['clearance' => ['secret' => 'college']]);
		$schema = self::schema($invalid, 4402);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains('invalid'),
			$this->callback(static fn (array $context): bool => $context['schema'] === 'besluit' && str_contains($context['errors'], 'secret'))
		);

		$gate = $this->gate($logger);
		$tiered = $gate->refuses(ask: (new ConfidentialityReadAsk(schema: $schema, action: 'read'))->about(envelope: ['confidentialityTier' => 'public'], owner: 'someone-else')->askedBy(userId: 'jan', groups: ['raadsleden']));
		$untiered = $gate->refuses(ask: (new ConfidentialityReadAsk(schema: $schema, action: 'read'))->about(envelope: [], owner: 'someone-else')->askedBy(userId: 'jan', groups: ['raadsleden']));

		$this->assertTrue($tiered, 'any object with a tier is hidden, even its least restrictive one');
		$this->assertFalse($untiered, 'an object without a tier stays readable');
	}
}
