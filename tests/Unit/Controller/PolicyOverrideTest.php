<?php

/**
 * Releasing an always-rule match needs a supervisor or administrator and a reason (REQ-RPD-001).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/tasks.md#task-2.3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Files\Service\FileSettingRules;
use DateTimeImmutable;
use OCA\OpenRegister\Controller\EntityRelationsController;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\Decision;
use OCA\OpenRegister\Db\DecisionMapper;
use OCA\OpenRegister\Db\EmailLinkMapper;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Db\EntityRelationDecisionAudit;
use OCA\OpenRegister\Db\EntityRelationDecisionNotices;
use OCA\OpenRegister\Db\EntityRelationDecisionSinks;
use OCA\OpenRegister\Db\EntityRelationDecisionWriter;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Decision\DecisionOwnership;
use OCA\OpenRegister\Service\Decision\DecisionService;
use OCA\OpenRegister\Service\Decision\DecisionVisibility;
use OCA\OpenRegister\Service\Decision\DecisionVisibilityPlatform;
use OCA\OpenRegister\Service\Decision\RelationDecisionService;
use OCA\OpenRegister\Service\Decision\RelationDecisionStores;
use OCA\OpenRegister\Service\Decision\ReviewPolicyFileOwners;
use OCA\OpenRegister\Service\Decision\ReviewPolicyResolver;
use OCA\OpenRegister\Service\File\ManagedFileOwnerLookup;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Registers\EntityEventPublisher;
use OCA\OpenRegister\Service\RedactionPolicy\AlwaysMatchOverride;
use OCA\OpenRegister\Service\RedactionPolicy\PolicyIndexCache;
use OCA\OpenRegister\Service\RedactionPolicy\TermRuleSourceInterface;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use OCA\OpenRegister\Tests\Unit\Controller\Support\EntityRelationsControllerFactory;
use OCP\AppFramework\Http;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

class PolicyOverrideTest extends TestCase {

	/**
	 * The audit entries the mapper wrote.
	 *
	 * @var list<AuditTrail>
	 */
	private array $audited = [];

	/**
	 * PATCH the relation with the body as "alice", who is in the given groups, with the supervisor group "woo-supervisors".
	 *
	 * @param EntityRelation       $relation The relation.
	 * @param array<string, mixed> $body     The JSON body.
	 * @param array<int, string>   $groups   Alice's groups.
	 * @param bool                 $isAdmin  Whether alice is an administrator.
	 *
	 * @return array{status: int, data: array}
	 */
	private function patch(EntityRelation $relation, array $body, array $groups = [], bool $isAdmin = false): array {
		$appConfig = $this->createMock(IAppConfig::class);
		$review = ['ownership' => 'open', 'supervisors' => ['woo-supervisors'], 'hideOthers' => false];
		$stored = ['fileManagement' => (string) json_encode(['anonymisationReview' => $review])];
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($stored[$key] ?? $default)
		);
		$fileSettings = new FileSettingsHandler(appConfig: $appConfig, rules: new FileSettingRules());

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$auditTrailMapper = $this->createMock(AuditTrailMapper::class);
		$auditTrailMapper->method('insert')->willReturnCallback(
			function (AuditTrail $entry): AuditTrail {
				$this->audited[] = $entry;
				return $entry;
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$mapper = $this->getMockBuilder(EntityRelationMapper::class)
			->setConstructorArgs(
				[
					$db = $this->createMock(IDBConnection::class),
					new EntityRelationDecisionWriter($db, new EntityRelationDecisionSinks(new EntityRelationDecisionAudit($auditTrailMapper, $userSession), new EntityRelationDecisionNotices(new EntityEventPublisher(dispatcher: $this->createMock(IEventDispatcher::class)), $logger))),
				]
			)
			->onlyMethods(['find', 'update', 'linkDecision'])
			->getMock();
		$mapper->method('find')->willReturn($relation);
		$mapper->method('update')->willReturnArgument(0);
		$mapper->method('linkDecision')->willReturnCallback(
			static function (EntityRelation $linked, string $decisionUuid): EntityRelation {
				$linked->setDecisionUuid($decisionUuid);
				return $linked;
			}
		);

		$decisionMapper = $this->createMock(DecisionMapper::class);
		$decisionMapper->method('insert')->willReturnCallback(
			static function (Decision $decision): Decision {
				$decision->setUuid('d-1');
				return $decision;
			}
		);

		$file = $this->createMock(File::class);
		$file->method('isUpdateable')->willReturn(true);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturn([$file]);
		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->willReturn($userFolder);
		// The file belongs to an object whose schema declares no review policy, so the instance review default
		// (with its supervisors) applies. A file of no object gets the closed policy instead (#4692).
		$rootFolder->method('getFirstNodeById')->willReturn($file);
		$owner = new ObjectEntity();
		$owner->setRegister('1');
		$owner->setSchema('5');
		$owner->setUuid('object-1');
		$owners = $this->createMock(ManagedFileOwnerLookup::class);
		$owners->method('find')->willReturn($owner);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn($isAdmin);
		$groupManager->method('isInGroup')->willReturnCallback(static fn (string $uid, string $group): bool => in_array($group, $groups, true));
		$source = $this->createMock(TermRuleSourceInterface::class);
		$source->method('termRuleObjects')->willReturn([
			[
				'@self' => ['uuid' => 'rule-witness'],
				'list' => 'always',
				'entityType' => 'PERSON',
				'matchRules' => [['type' => 'normalized', 'value' => 'beschermde getuige a']],
			],
			['@self' => ['uuid' => 'rule-town'], 'list' => 'never', 'matchRules' => [['type' => 'exact', 'value' => 'Gemeente Voorbeeldstad']]],
		]);
		$clock = $this->createMock(ClockInterface::class);
		$clock->method('now')->willReturn(new DateTimeImmutable('2026-11-30T10:00:00+00:00'));

		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')->willReturn(new Schema());
		$decisions = new RelationDecisionService(
			stores: new RelationDecisionStores(
				relationMapper: $mapper,
				decisions: new DecisionService(decisionMapper: $decisionMapper),
				db: $this->createMock(IDBConnection::class)
			),
			ownership: new DecisionOwnership(
				groupManager: $this->createMock(IGroupManager::class),
				platform: new DecisionVisibilityPlatform($this->createMock(IEventDispatcher::class), $logger)
			),
			policies: new ReviewPolicyResolver(
				schemaMapper: $schemaMapper,
				fileSettings: $fileSettings,
				fileOwners: new ReviewPolicyFileOwners($rootFolder, $owners),
				logger: $logger
			),
			fileSettings: $fileSettings,
			alwaysMatches: new AlwaysMatchOverride(cache: new PolicyIndexCache($source, $clock), groupManager: $groupManager)
		);

		$visibility = $this->createMock(DecisionVisibility::class);
		$visibility->method('present')->willReturnCallback(
			static fn (EntityRelation $presented, string $userId, ?array $serialised = null): array => ($serialised ?? $presented->jsonSerialize())
		);

		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturn('application/json');
		$request->method('getParams')->willReturn($body + ['id' => 42, '_route' => 'openregister.entityRelations.update']);

		// The factory answers the controller under test.
		$controller = EntityRelationsControllerFactory::create(
			'openregister',
			$request,
			$mapper,
			$userSession,
			$rootFolder,
			$this->createMock(PermissionHandler::class),
			$this->createMock(MagicMapper::class),
			$schemaMapper,
			$this->createMock(RegisterMapper::class),
			$this->createMock(EmailLinkMapper::class),
			$logger,
			$decisions,
			$visibility,
			$this->createMock(IGroupManager::class)
		);

		$response = $controller->update(42);

		return ['status' => $response->getStatus(), 'data' => $response->getData()];
	}//end patch()

	private static function preset(string $rule, string $decision): EntityRelation {
		$relation = new EntityRelation();
		$relation->setId(42);
		$relation->setFileId(7);
		$relation->setPolicyMatch($rule);
		$relation->setRedactionDecision($decision);
		$relation->setSkipAnonymization($decision === EntityRelation::DECISION_RELEASE);

		return $relation;
	}//end preset()

	public function testAReviewerCannotReleaseAnAlwaysMatch(): void {
		$relation = self::preset(rule: 'rule-witness', decision: EntityRelation::DECISION_REDACT);

		$result = $this->patch(relation: $relation, body: ['skipAnonymization' => true, 'decisionNote' => 'looks fine']);

		$this->assertSame(Http::STATUS_FORBIDDEN, $result['status']);
		$this->assertSame(AlwaysMatchOverride::ERROR, $result['data']['error']);
		$this->assertSame('rule-witness', $result['data']['rule'], 'the refusal names the rule');
		$this->assertSame('supervisor', $result['data']['needs']);
		$this->assertSame(EntityRelation::DECISION_REDACT, $relation->getRedactionDecision());
		$this->assertFalse($relation->getSkipAnonymization());
		$this->assertSame([], $this->audited);
	}//end testAReviewerCannotReleaseAnAlwaysMatch()

	public function testTheDecisionKeyIsGuardedToo(): void {
		$relation = self::preset(rule: 'rule-witness', decision: EntityRelation::DECISION_REDACT);

		$result = $this->patch(relation: $relation, body: ['decision' => 'release']);

		$this->assertSame(Http::STATUS_FORBIDDEN, $result['status']);
		$this->assertSame(EntityRelation::DECISION_REDACT, $relation->getRedactionDecision());
	}//end testTheDecisionKeyIsGuardedToo()

	public function testASupervisorWithoutAReasonIsRefused(): void {
		$relation = self::preset(rule: 'rule-witness', decision: EntityRelation::DECISION_REDACT);

		$result = $this->patch(relation: $relation, body: ['skipAnonymization' => true], groups: ['woo-supervisors']);

		$this->assertSame(Http::STATUS_FORBIDDEN, $result['status']);
		$this->assertSame('reason', $result['data']['needs']);
		$this->assertFalse($relation->getSkipAnonymization());
	}//end testASupervisorWithoutAReasonIsRefused()

	public function testASupervisorWithAReasonMay(): void {
		$relation = self::preset(rule: 'rule-witness', decision: EntityRelation::DECISION_REDACT);

		$result = $this->patch(
			relation: $relation,
			body: ['skipAnonymization' => true, 'decisionNote' => 'The witness consented in writing on 28 Nov.'],
			groups: ['woo-supervisors']
		);

		$this->assertSame(Http::STATUS_OK, $result['status']);
		$this->assertTrue($relation->getSkipAnonymization());
		$this->assertSame(EntityRelation::DECISION_RELEASE, $relation->getRedactionDecision());
		$this->assertCount(1, $this->audited);
	}//end testASupervisorWithAReasonMay()

	public function testAnAdministratorWithAReasonMay(): void {
		$relation = self::preset(rule: 'rule-witness', decision: EntityRelation::DECISION_REDACT);

		$result = $this->patch(relation: $relation, body: ['decision' => 'release', 'decisionNote' => 'Court order 2026/118.'], isAdmin: true);

		$this->assertSame(Http::STATUS_OK, $result['status']);
		$this->assertSame(EntityRelation::DECISION_RELEASE, $relation->getRedactionDecision());
	}//end testAnAdministratorWithAReasonMay()

	public function testAReviewerMayKeepAnAlwaysMatchRedacted(): void {
		$relation = self::preset(rule: 'rule-witness', decision: EntityRelation::DECISION_REDACT);

		$result = $this->patch(relation: $relation, body: ['skipAnonymization' => false, 'bases' => ['5.1.2e']]);

		$this->assertSame(Http::STATUS_OK, $result['status']);
		$this->assertSame(['5.1.2e'], $relation->getBases());
	}//end testAReviewerMayKeepAnAlwaysMatchRedacted()

	public function testANeverMatchIsNotGuarded(): void {
		$relation = self::preset(rule: 'rule-town', decision: EntityRelation::DECISION_RELEASE);
		$relation->setRedactionDecision(EntityRelation::DECISION_REDACT);
		$relation->setSkipAnonymization(false);

		$result = $this->patch(relation: $relation, body: ['skipAnonymization' => true]);

		$this->assertSame(Http::STATUS_OK, $result['status']);
		$this->assertTrue($relation->getSkipAnonymization());
	}//end testANeverMatchIsNotGuarded()

	public function testARelationWithoutAPolicyMatchIsNotGuarded(): void {
		$relation = new EntityRelation();
		$relation->setId(42);
		$relation->setFileId(7);

		$result = $this->patch(relation: $relation, body: ['skipAnonymization' => true]);

		$this->assertSame(Http::STATUS_OK, $result['status']);
		$this->assertTrue($relation->getSkipAnonymization());
	}//end testARelationWithoutAPolicyMatchIsNotGuarded()
}//end class
