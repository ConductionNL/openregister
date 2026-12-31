<?php

/**
 * Each public read path answers an anonymous caller without the owner, and a signed-in caller as before.
 *
 * Each path runs through its real controller with a real ObjectEntity, then through the middleware.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Middleware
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

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Tests\Unit\Controller\Support\FederationControllerFactory;
use DateTime;
use GraphQL\GraphQL;
use OCA\OpenRegister\Controller\FederationController;
use OCA\OpenRegister\Controller\McpController;
use OCA\OpenRegister\Controller\ObjectExportController;
use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ObjectsControllerFactory;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\FederatedShareMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Middleware\AnonymousEnvelopeMiddleware;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\FederationShareService;
use OCA\OpenRegister\Service\GraphQL\GraphQLResolver;
use OCA\OpenRegister\Service\GraphQL\GraphQLResolverShaping;
use OCA\OpenRegister\Service\GraphQL\ListAggregations;
use OCA\OpenRegister\Service\GraphQL\GraphQLResolverRights;
use OCA\OpenRegister\Service\GraphQL\GraphQLResolverObjects;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\Object\GetObject;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\RelationHandler;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\Rbac\AnonymousEnvelope;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Middleware\AnonymousEnvelopeMiddleware::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AlertRecipientReach::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectReadOptions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectShow::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ShowServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ShownEntity::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsRouteScope::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AnonymousEnvelope::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectRequestParams::class)]
#[UsesClass(\OCA\OpenRegister\Controller\FederationController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\EmptyValueStripper::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FederationControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\ObjectsController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectStore::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectGovernanceServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsExtensions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\GeoServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LinkedDataServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\FederatedShare::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\GraphQL\GraphQLResolver::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\GraphQL\Scalar\DateTimeType::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\GraphQL\Scalar\UuidType::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\CompositionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\SchemaCaller::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\TypeMapperHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\AggregationTypes::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AggregateVisibility::class)]
#[UsesClass(\OCA\OpenRegister\Support\FilterParams::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\GraphQLNames::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\GraphQLScalars::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\ObjectMetadataFields::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\ObjectPropertyFields::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\ObjectTypes::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\SchemaEntry::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\SchemaEntryFields::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RenderSelection::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\GraphQL\GraphQLResolverObjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\GraphQL\GraphQLResolverRights::class)]
#[UsesClass(\OCA\OpenRegister\Service\GraphQL\GraphQLResolverShaping::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectFindRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ReadScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\TranslationScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacRuleChecks::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhase::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\DraftKeysOnList::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\DraftVersionRead::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FormerSlugSignal::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ListingSyncParams::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SyncWatermark::class)]
#[UsesClass(\OCA\OpenRegister\Service\Federation\ShareCrosses::class)]
#[UsesClass(\OCA\OpenRegister\Service\GraphQL\ListAggregations::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\RegisterQualifiedNames::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LazyObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FederatedObjectChanges::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FederatedObjectCreates::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FederatedShareLookup::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FederatedShareReach::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FederatedShareVisibility::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[UsesClass(\OCA\OpenRegister\Service\Federation\ShareFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\DraftKeysRequest::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederatedSharePage::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederatedShareScope::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederatedWriteTargets::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederationShareLimits::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederationSharePrincipals::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederationShareStore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederationShares::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Federation\RecipientAct::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\GraphQL\GraphQLObjectArray::class)]
class AnonymousEnvelopeReadPathsTest extends TestCase {

	/**
	 * The golden of the signed-in answers, recorded on the code before the middleware existed.
	 */
	private const GOLDEN = __DIR__ . '/fixtures/anonymous-envelope-signed-in.json';

	/**
	 * The user id the record is owned, locked, archived and frozen by.
	 */
	private const USER_ID = 'alice-user-id';

	/**
	 * What the last property rule was given to read.
	 *
	 * @var array<int|string, mixed>
	 */
	private array $ruleSaw = [];

	/**
	 * A record carrying a user id in every envelope field that can hold one.
	 *
	 * @return ObjectEntity The record.
	 */
	private function record(): ObjectEntity {
		$record = new ObjectEntity();
		$record->setUuid('11111111-1111-4111-8111-111111111111');
		$record->setRegister('1');
		$record->setSchema('2');
		$record->setObject(['title' => 'A public record']);
		$record->setOwner(self::USER_ID);
		$record->setOrganisation('org-1');
		$record->setGroups(['g1']);
		$record->setAuthorization(['read' => ['public', 'user:' . self::USER_ID]]);
		$record->setLocked(['kind' => 'user', 'user' => self::USER_ID, 'duration' => 60]);
		$record->setArchived(['by' => self::USER_ID, 'at' => '2026-01-02T03:04:05+00:00', 'reason' => null]);
		$record->setFrozen(['by' => self::USER_ID, 'at' => '2026-01-02T03:04:05+00:00', 'reason' => null, 'state' => 'x']);
		$record->setRetention(['legalHold' => ['active' => true, 'placedBy' => self::USER_ID]]);
		$record->setDeleted(['deleted' => '2026-01-02T03:04:05+00:00', 'deletedBy' => self::USER_ID]);
		$record->setContacts(['contact-of-' . self::USER_ID]);
		$record->setCreated(new DateTime('2026-01-02T03:04:05+00:00'));
		$record->setUpdated(new DateTime('2026-01-02T03:04:05+00:00'));

		return $record;
	}//end record()

	/**
	 * A session: anonymous, or signed in.
	 *
	 * @param bool $signedIn Whether a user is signed in.
	 *
	 * @return IUserSession The session.
	 */
	private function session(bool $signedIn): IUserSession {
		$user = null;
		if ($signedIn === true) {
			$user = $this->createMock(IUser::class);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return $session;
	}//end session()

	/**
	 * A real ObjectsController over an ObjectService double that finds the record.
	 *
	 * @return array{0: ObjectsController, 1: ObjectService} The controller and its service.
	 */
	private function objectsController(): array {
		$record = $this->record();

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('setRegister')->willReturnSelf();
		$objectService->method('setSchema')->willReturnSelf();
		$objectService->method('getRegister')->willReturn(1);
		$objectService->method('getSchema')->willReturn(2);
		$objectService->method('find')->willReturn($record);
		$objectService->method('renderEntity')->willReturnCallback(static fn () => $record->jsonSerialize());
		$objectService->method('getExtendedObjects')->willReturn([]);
		$objectService->method('buildSearchQuery')->willReturn(['_limit' => 20, '_offset' => 0]);
		$objectService->method('searchObjectsPaginated')->willReturn(
			['results' => [$record], 'total' => 1, 'pages' => 1, 'page' => 1, 'limit' => 20]
		);

		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn([]);
		$request->method('getRequestUri')->willReturn('/api/objects/1/2');

		$controller = ObjectsControllerFactory::create(
			'openregister',
			$request,
			$this->createMock(IAppConfig::class),
			$this->createMock(IAppManager::class),
			$this->createMock(ContainerInterface::class),
			$this->createMock(RegisterMapper::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(AuditTrailMapper::class),
			$objectService,
			$this->session(signedIn: false),
			$this->createMock(IGroupManager::class),
			$this->createMock(ExportService::class),
			$this->createMock(ImportService::class),
			null,
			$this->createMock(LoggerInterface::class)
		);

		return [$controller, $objectService];
	}//end objectsController()

	/**
	 * A real FederationController over a share that may serve the record.
	 *
	 * @return FederationController The controller.
	 */
	private function federationController(): FederationController {
		$share = new FederatedShare();
		$share->setDirection('outgoing');
		$share->setStatus('accepted');
		$share->setScope('object');
		$share->setRegister('zaken');
		$share->setSchema('zaak');
		$share->setObjectUri('https://remote.example/api/objects/' . $this->record()->getUuid());
		$share->setOrganisation('org-1');
		$share->setPermissions('read');

		$shareMapper = $this->createMock(FederatedShareMapper::class);
		$shareMapper->method('findByToken')->willReturn($share);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn($this->record());

		return FederationControllerFactory::create(
			'openregister',
			$this->createMock(IRequest::class),
			$shareMapper,
			$objectService,
			$this->createMock(FederationShareService::class),
			$this->createMock(IThrottler::class),
			$this->createMock(LoggerInterface::class)
		);
	}//end federationController()

	/**
	 * The answer of one read path, before the middleware.
	 *
	 * @param string $path The read path.
	 *
	 * @return Response The controller's answer.
	 */
	private function answer(string $path): Response {
		if ($path === 'federation') {
			return $this->federationController()->object(shareToken: 'tok', id: (string)$this->record()->getUuid());
		}

		[$controller, $objectService] = $this->objectsController();

		return match ($path) {
			'show'   => $controller->show((string)$this->record()->getUuid(), '1', '2', $objectService),
			'index'  => $controller->index('1', '2', $objectService),
			'search' => $controller->objects($objectService),
		};
	}//end answer()

	/**
	 * The answer of one read path as the caller receives it.
	 *
	 * @param string $path     The read path.
	 * @param bool   $signedIn Whether the caller is signed in.
	 *
	 * @return string The rendered answer.
	 */
	private function received(string $path, bool $signedIn): string {
		$middleware = new AnonymousEnvelopeMiddleware($this->session(signedIn: $signedIn), $this->anonymousReach());

		return (string)$middleware->afterController(
			$this->createMock(Controller::class),
			$path,
			$this->answer(path: $path)
		)->render();
	}//end received()

	/**
	 * A GraphQL query for a record's owner, run on the real generated schema.
	 *
	 * @param bool $signedIn Whether the caller is signed in.
	 *
	 * @return array<string, mixed> The GraphQL result.
	 */
	private function graphQlResult(bool $signedIn): array {
		$schema = new Schema();
		$schema->setId(2);
		$schema->setSlug('documenten');
		$schema->setTitle('Document');
		$schema->setProperties(['title' => ['type' => 'string']]);

		$register = new Register();
		$register->setId(1);
		$register->setSchemas([2]);

		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('findAll')->willReturn([$register]);
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('findAll')->willReturn([$schema]);
		$schemaMapper->method('findMultiple')->willReturn([$schema]);

		$getObject = $this->createMock(GetObject::class);
		$getObject->method('find')->willReturn($this->record());

		$permissionHandler = $this->createMock(PermissionHandler::class);
		$permissionHandler->method('hasPermission')->willReturn(true);

		$rbac = \OCA\OpenRegister\Tests\Support\PropertyRbacMocks::answeringVisibility($this->createMock(\OCA\OpenRegister\Service\PropertyRbacHandler::class));
		$rbac->method('filterReadableProperties')->willReturnCallback(
			function (Schema $schema, array $object): array {
				$this->ruleSaw = $object;
				return $object;
			}
		);

		$translation = $this->createMock(TranslationHandler::class);
		$translation->method('resolveTranslationsForRender')->willReturnCallback(
			static fn (array $objectData): array => $objectData
		);

		$resolver = new GraphQLResolver(
			new GraphQLResolverObjects(
				$getObject,
				$this->createMock(ObjectService::class),
				$this->createMock(RelationHandler::class),
				$registerMapper
			),
			new GraphQLResolverRights(
				$permissionHandler,
				$rbac,
				new \OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks()
			),
			new GraphQLResolverShaping(
				$translation,
				new ListAggregations(runner: $this->createMock(AggregationRunner::class), validator: new TimeseriesRequestValidator())
			),
			$this->createMock(LoggerInterface::class)
		);

		$generator = new SchemaGenerator($schemaMapper, $this->session(signedIn: $signedIn), $rbac);
		$generator->setResolver($resolver);

		$uuid = (string)$this->record()->getUuid();

		return GraphQL::executeQuery(
			$generator->generate(),
			'{ document(id: "' . $uuid . '") { title _owner madeBy: _owner } }'
		)->toArray();
	}//end graphQlResult()

	/**
	 * The object read paths that answer anonymous callers.
	 *
	 * @return array<string, array{0: string}> The paths.
	 */
	public static function readPaths(): array {
		return [
			'show'       => ['show'],
			'index'      => ['index'],
			'search'     => ['search'],
			'federation' => ['federation'],
		];
	}//end readPaths()

	/**
	 * An anonymous caller reads the record, without one user id anywhere in the answer.
	 *
	 * @param string $path The read path.
	 *
	 * @return void
	 */
	#[DataProvider('readPaths')]
	public function testAnAnonymousAnswerCarriesNoUserId(string $path): void {
		$received = $this->received(path: $path, signedIn: false);

		$this->assertStringContainsString('A public record', $received);
		$this->assertStringContainsString('org-1', $received);
		$this->assertStringNotContainsString(self::USER_ID, $received);
	}//end testAnAnonymousAnswerCarriesNoUserId()

	/**
	 * Anonymous GraphQL answers null for the owner, under an alias too, with the rest of the record intact.
	 *
	 * @return void
	 */
	public function testAnAnonymousGraphQlAnswerCarriesNoOwner(): void {
		$this->assertSame(
			['title' => 'A public record', '_owner' => null, 'madeBy' => null],
			$this->graphQlResult(signedIn: false)['data']['document']
		);
	}//end testAnAnonymousGraphQlAnswerCarriesNoOwner()

	/**
	 * A property rule still reads the owner for an anonymous caller, in the envelope and on the row.
	 *
	 * @return void
	 */
	public function testAnAnonymousRuleStillReadsTheOwner(): void {
		$this->graphQlResult(signedIn: false);

		$this->assertSame(self::USER_ID, $this->ruleSaw['@self']['owner']);
		$this->assertSame(self::USER_ID, $this->ruleSaw['_owner']);
	}//end testAnAnonymousRuleStillReadsTheOwner()

	/**
	 * The signed-in answers are byte for byte what they were before the middleware existed.
	 *
	 * @return void
	 */
	public function testTheSignedInAnswersMatchTheGolden(): void {
		$answers = [];
		foreach (array_keys(self::readPaths()) as $path) {
			$answers[$path] = $this->received(path: $path, signedIn: true);
		}

		$answers['graphql'] = json_encode($this->graphQlResult(signedIn: true));

		// The list's syncWatermark is the read's own start time (REQ-SYNC-004); its shape is pinned, not its value.
		$answers['index'] = (string)preg_replace('/"syncWatermark":"\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00"/', '"syncWatermark":"<watermark>"', $answers['index']);

		if (getenv('RECORD_GOLDEN') === '1') {
			file_put_contents(self::GOLDEN, json_encode($answers, JSON_PRETTY_PRINT));
		}

		$this->assertSame(
			json_decode((string)file_get_contents(self::GOLDEN), true),
			$answers
		);
	}//end testTheSignedInAnswersMatchTheGolden()

	/**
	 * Rules read the record, not the answer: redacting leaves the record's envelope whole.
	 *
	 * @return void
	 */
	public function testRedactingLeavesTheRecordsMatchEnvelopeWhole(): void {
		$record = $this->record();
		$before = $record->getMatchEnvelope();

		$middleware = new AnonymousEnvelopeMiddleware($this->session(signedIn: false), $this->anonymousReach());
		$answer     = $middleware->afterController(
			$this->createMock(Controller::class),
			'show',
			new JSONResponse(['results' => [$record]])
		);

		$this->assertArrayNotHasKey('owner', $answer->getData()['results'][0]['@self']);
		$this->assertSame(self::USER_ID, $record->getMatchEnvelope()['@self']['owner']);
		$this->assertSame($before, $record->getMatchEnvelope());
		$this->assertSame(self::USER_ID, $record->jsonSerialize()['@self']['owner']);
	}//end testRedactingLeavesTheRecordsMatchEnvelopeWhole()

	/**
	 * An OCS answer is redacted too; another kind of answer passes untouched, as the same object.
	 *
	 * @return void
	 */
	public function testOnlyDataAnswersAreRedacted(): void {
		$middleware = new AnonymousEnvelopeMiddleware($this->session(signedIn: false), $this->anonymousReach());
		$controller = $this->createMock(Controller::class);

		$ocs = $middleware->afterController($controller, 'x', new DataResponse(['@self' => ['owner' => self::USER_ID]]));
		$this->assertSame(['@self' => []], $ocs->getData());

		$download = new DataDownloadResponse('{}', 'f.json', 'application/json');
		$this->assertSame($download, $middleware->afterController($controller, 'x', $download));
	}//end testOnlyDataAnswersAreRedacted()

	/**
	 * A signed-in caller's answer is not looked at.
	 *
	 * @return void
	 */
	public function testASignedInAnswerIsNotRewritten(): void {
		$middleware = new AnonymousEnvelopeMiddleware($this->session(signedIn: true), $this->anonymousReach());
		$record     = $this->record();
		$answer     = new JSONResponse(['results' => [$record]]);

		$received = $middleware->afterController($this->createMock(Controller::class), 'x', $answer);

		$this->assertSame($answer, $received);
		$this->assertSame($record, $received->getData()['results'][0]);
	}//end testASignedInAnswerIsNotRewritten()

	/**
	 * The export answers a file the middleware does not read, so it is public only
	 * through its own path: rate limited for the anonymous caller, which writes
	 * no `@self` block (PublicExportService, ExportService::documentRows()).
	 *
	 * @return void
	 */
	public function testTheExportIsPublicOnlyWithItsOwnLimit(): void {
		$route = new ReflectionMethod(ObjectExportController::class, 'export');

		$this->assertStringContainsString('@PublicPage', (string)$route->getDocComment());
		$limits = $route->getAttributes(\OCP\AppFramework\Http\Attribute\AnonRateLimit::class);
		$this->assertCount(1, $limits);
		$this->assertSame(['limit' => 10, 'period' => 60], $limits[0]->getArguments());
	}//end testTheExportIsPublicOnlyWithItsOwnLimit()

	/**
	 * The routes that answer records in a form the middleware does not read stay behind a login.
	 *
	 * MCP's public discovery catalogue carries no records. The export is public by
	 * design and checked above.
	 *
	 * @param class-string $controller The controller.
	 * @param string       $method     The route's method.
	 *
	 * @return void
	 */
	#[DataProvider('signedInOnlyRoutes')]
	public function testRoutesOutsideTheMiddlewareStayBehindALogin(string $controller, string $method): void {
		$route = new ReflectionMethod($controller, $method);

		$this->assertStringNotContainsString('@PublicPage', (string)$route->getDocComment());
		$this->assertSame(
			[],
			$route->getAttributes(\OCP\AppFramework\Http\Attribute\PublicPage::class)
		);
	}//end testRoutesOutsideTheMiddlewareStayBehindALogin()

	/**
	 * Routes that output records outside a data answer, or live data.
	 *
	 * @return array<string, array{0: class-string, 1: string}> The routes.
	 */
	public static function signedInOnlyRoutes(): array {
		return [
			'mcp capability' => [McpController::class, 'discoverCapability'],
		];
	}//end signedInOnlyRoutes()

	/**
	 * Core's anonymous-redaction port as the container binds it: the real envelope.
	 *
	 * @return AnonymousEnvelope
	 */
	private function anonymousReach(): AnonymousEnvelope {
		return new AnonymousEnvelope();
	}//end anonymousReach()
}//end class
