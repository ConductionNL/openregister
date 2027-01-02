<?php

/**
 * OpenRegister Organisation Controller
 *
 * This file contains the controller for managing organisations and multi-tenancy.
 * Provides API endpoints for organisation management, user-organisation relationships,
 * and session management for active organisations.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/tenant-lifecycle/spec.md
 * @spec openspec/specs/tenant-lifecycle/spec.md
 * @spec openspec/specs/tenant-isolation-audit/spec.md
 * @spec openspec/specs/tenant-isolation-audit/spec.md
 */

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Organisation\OrganisationEdit as AuditedOrganisationEdit;
use OCA\OpenRegister\Controller\Support\ControllerSession;
use DateTime;
use Exception;
use OCA\OpenRegister\Controller\Support\MembershipChangeRun;
use OCA\OpenRegister\Controller\Support\ParentAssignmentRun;
use OCA\OpenRegister\Controller\Support\OrganisationControllerServices;
use OCA\OpenRegister\Controller\Support\OrganisationEdit;
use OCA\OpenRegister\Controller\Trait\HandlesExceptionsTrait;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Db\TenantUsage\UsageRange;
use OCA\OpenRegister\Db\TenantUsageMapperInterface;
use OCA\OpenRegister\Exception\OrganisationSlugConflictException;
use OCA\OpenRegister\Kernel\Contracts\PromotionRefusedException;
use OCA\OpenRegister\Service\Organisation\PromotionServiceInterface;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\OrganisationUsageServiceInterface;
use OCA\OpenRegister\Service\Organisation\NewOrganisation;
use OCA\OpenRegister\Service\Organisation\OrganisationEditAuditorInterface;
use OCA\OpenRegister\Service\Rbac\GrantChangeAuditorInterface;
use OCA\OpenRegister\Service\Rbac\OrganisationSpecialRightsInterface;
use OCA\OpenRegister\Service\Rbac\SpecialRightChange;
use OCA\OpenRegister\Service\TenantLifecycleServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * OrganisationController
 *
 * REST API controller for managing organisations and multi-tenancy.
 * Handles user-organisation relationships, active organisation management,
 * and organisation CRUD operations.
 *
 * @package OCA\OpenRegister\Controller
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.TooManyMethods)
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.LongVariable)
 */
class OrganisationController extends Controller {
	use HandlesExceptionsTrait;

	/**
	 * The flat quota fields an update reads, and the setter each one calls.
	 *
	 * @var array<string, string>
	 */
	private const SIMPLE_QUOTA_SETTERS = [
		'storageQuota' => 'setStorageQuota',
		'bandwidthQuota' => 'setBandwidthQuota',
		'requestQuota' => 'setRequestQuota',
		'userQuota' => 'setUserQuota',
		'objectQuota' => 'setObjectQuota',
		'objectQuotaSchema' => 'setObjectQuotaSchema',
	];

	/**
	 * The entity properties an update may change that only an administrator or the owner writes.
	 *
	 * @var array<int, string>
	 */
	private const ADMINISTRATOR_FIELDS = [
		'storageQuota',
		'bandwidthQuota',
		'requestQuota',
		'userQuota',
		'objectQuota',
		'objectQuotaSchema',
		'active',
		'groups',
		'authorization',
	];

	/**
	 * The nested `quota` keys an update reads, and the flat field each one sets.
	 *
	 * @var array<string, string>
	 */
	private const NESTED_QUOTA_FIELDS = [
		'storage' => 'storageQuota',
		'bandwidth' => 'bandwidthQuota',
		'requests' => 'requestQuota',
		'users' => 'userQuota',
		'objects' => 'objectQuota',
	];

	/**
	 * The lifecycle statuses the isolation metrics count, in report order.
	 *
	 * @var list<string>
	 */
	private const LIFECYCLE_STATUSES = ['active', 'provisioning', 'suspended', 'deprovisioning', 'archived', 'retained'];

	/**
	 * The identity facet an update may set (ADR-022 §3), as entity properties.
	 *
	 * @var array<int, string>
	 */
	private const IDENTITY_FIELDS = [
		'summary',
		'oin',
		'tooi',
		'rsin',
		'kvk',
		'legalName',
		'pki',
		'image',
		'contactEmail',
	];

	/**
	 * The refusal of a join or leave for another user, by operation.
	 *
	 * @var array<string, string>
	 */
	private const MEMBERSHIP_REFUSALS = [
		MembershipChangeRun::JOIN => 'Only admins or organisation owners may add members to an organisation',
		MembershipChangeRun::LEAVE => 'Only admins or organisation owners may remove other users',
	];

	/**
	 * The error of a join or leave the service declined, by operation.
	 *
	 * @var array<string, string>
	 */
	private const MEMBERSHIP_FAILURES = [
		MembershipChangeRun::JOIN => 'Failed to join organisation',
		MembershipChangeRun::LEAVE => 'Failed to leave organisation',
	];

	/**
	 * The log message of a join or leave that threw, by operation.
	 *
	 * @var array<string, string>
	 */
	private const MEMBERSHIP_FAILURE_LOGS = [
		MembershipChangeRun::JOIN => '[OrganisationController] Failed to join organisation',
		MembershipChangeRun::LEAVE => '[OrganisationController] Failed to leave organisation',
	];

	/**
	 * How the failure log names the caller acting for themselves, by operation.
	 *
	 * @var array<string, string>
	 */
	private const MEMBERSHIP_LOG_CALLER = [
		MembershipChangeRun::JOIN => 'current_user',
		MembershipChangeRun::LEAVE => 'current-user',
	];

	/**
	 * Organisation service for business logic
	 *
	 * @var OrganisationServiceInterface
	 */
	private OrganisationServiceInterface $organisationService;

	/**
	 * Organisation mapper for direct database operations
	 *
	 * @var OrganisationMapperInterface
	 */
	private OrganisationMapperInterface $organisationMapper;

	/**
	 * Logger for debugging and error tracking
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * Tenant lifecycle service for state transitions
	 *
	 * @var TenantLifecycleServiceInterface
	 */
	private TenantLifecycleServiceInterface $tenantLifecycleService;

	/**
	 * Tenant usage mapper for quota data
	 *
	 * @var TenantUsageMapperInterface
	 */
	private TenantUsageMapperInterface $tenantUsageMapper;

	/**
	 * The session bundle, which answers the admin check.
	 *
	 * @var ControllerSession
	 */
	private readonly ControllerSession $session;

	/**
	 * User session for authorization checks
	 *
	 * @var IUserSession
	 */
	private IUserSession $userSession;

	/**
	 * Records a change of who holds the special right `grant_manage`.
	 *
	 * @var GrantChangeAuditorInterface|null
	 */
	private ?GrantChangeAuditorInterface $grantAuditor;

	/**
	 * Measures an organisation's usage
	 *
	 * @var OrganisationUsageServiceInterface
	 */
	private readonly OrganisationUsageServiceInterface $usageService;

	/**
	 * Records an edit of an organisation's details. Null only in legacy fixtures.
	 *
	 * @var ?OrganisationEditAuditorInterface
	 */
	private readonly ?OrganisationEditAuditorInterface $lifecycleAuditor;

	/**
	 * Promotes configuration to the next OTAP environment. Null only in legacy fixtures.
	 *
	 * @var ?PromotionServiceInterface
	 */
	private readonly ?PromotionServiceInterface $promotion;

	/**
	 * OrganisationController constructor
	 *
	 * @param IRequest $request HTTP request
	 * @param OrganisationControllerServices $services The organisation controller services.
	 */
	public function __construct(
		IRequest $request,
		OrganisationControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->usageService = $services->domain->usageService;
		$this->lifecycleAuditor = $services->auditing->lifecycleAuditor;
		$this->promotion = $services->domain->promotion;
		$this->session = $services->session;
		$this->assignServices(services: $services);
	}//end __construct()

	/**
	 * Take the mutable collaborators from the services bundle.
	 *
	 * @param OrganisationControllerServices $services The organisation controller services.
	 *
	 * @return void
	 */
	private function assignServices(OrganisationControllerServices $services): void {
		$this->grantAuditor = $services->auditing->grantAuditor;
		$this->organisationService = $services->domain->organisationService;
		$this->organisationMapper = $services->mappers->organisationMapper;
		$this->logger = $services->session->logger;
		$this->tenantLifecycleService = $services->domain->tenantLifecycle;
		$this->tenantUsageMapper = $services->mappers->tenantUsageMapper;
		$this->userSession = $services->session->userSession;
	}//end assignServices()

	/**
	 * Check whether the currently authenticated user is a Nextcloud administrator.
	 *
	 * @return bool True if a user is signed in and belongs to the admin group.
	 */
	private function isCurrentUserAdmin(): bool {
		return $this->session->isAdmin();
	}//end isCurrentUserAdmin()

	/**
	 * Check whether the current user may manage the members of the given organisation.
	 *
	 * A caller may add members (themselves included) or remove other users only when they are:
	 *  - a Nextcloud administrator, OR
	 *  - the owner of the organisation (see `Organisation::getOwner()`).
	 *
	 * Leaving an organisation yourself is handled at the call site and not gated here.
	 *
	 * @param string $organisationUuid Organisation UUID being modified.
	 *
	 * @return bool True if the current user may manage other users in this org.
	 */
	private function canManageOrganisationMembers(string $organisationUuid): bool {
		if ($this->isCurrentUserAdmin() === true) {
			return true;
		}

		$user = $this->userSession->getUser();
		if ($user === null) {
			return false;
		}

		$owner = $this->ownerOf(organisationUuid: $organisationUuid);

		return $owner !== null && $owner !== '' && $owner === $user->getUID();
	}//end canManageOrganisationMembers()

	/**
	 * The owner of an organisation, or null when it does not exist or has none.
	 *
	 * @param string $organisationUuid Organisation UUID.
	 *
	 * @return string|null The owner's user id.
	 */
	private function ownerOf(string $organisationUuid): ?string {
		try {
			return $this->organisationMapper->findByUuid(uuid: $organisationUuid)->getOwner();
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end ownerOf()

	/**
	 * Get user's organisations and active organisation
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt Session-scoped list: OrganisationService::getUserOrganisationStats returns only the current user's own organisations.
	 *
	 * @return JSONResponse JSON response with organisations or error
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	public function index(): JSONResponse {
		try {
			$stats = $this->organisationService->getUserOrganisationStats();

			return new JSONResponse(data: $stats, statusCode: Http::STATUS_OK);
		} catch (Exception $e) {
			$this->logFailure(
				message: 'Failed to get user organisations',
				details: ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]
			);

			return self::errorAnswer(error: 'Failed to retrieve organisations', status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}//end try
	}//end index()

	/**
	 * Set the active organisation for the current user
	 *
	 * @param string $uuid Organisation UUID to set as active.
	 *
	 * @return JSONResponse Success or error response.
	 *
	 * @NoAdminRequired
	 *
	 * @no-admin-idor-exempt Guarded downstream: OrganisationService::setActiveOrganisation enforces membership
	 *   (hasUser(userId) === false throws); a user cannot activate an organisation they do not belong to.
	 *
	 * @psalm-return JSONResponse<200|400,
	 *     array{error?: string, message?: 'Active organisation set successfully',
	 *     activeOrganisation?: array{id: int, uuid: null|string,
	 *     slug: null|string, name: null|string, description: null|string,
	 *     users: array, groups: array|null, owner: null|string,
	 *     active: bool|null, parent: null|string, children: array,
	 *     quota: array{storage: int|null, bandwidth: int|null,
	 *     requests: int|null, users: null, groups: null},
	 *     usage: array{storage: null, bandwidth: null, requests: null,
	 *     users: int<0, max>, groups: int<0, max>}, authorization: array,
	 *     created: null|string, updated: null|string}|null}, array{}>
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	public function setActive(string $uuid): JSONResponse {
		try {
			if ($this->organisationService->setActiveOrganisation($uuid) !== true) {
				return self::errorAnswer(error: 'Failed to set active organisation', status: Http::STATUS_BAD_REQUEST);
			}

			return $this->activeSetAnswer();
		} catch (Exception $e) {
			$this->logFailure(message: 'Failed to set active organisation', details: ['uuid' => $uuid, 'error' => $e->getMessage()]);

			return self::badRequestResponse(error: $e);
		}//end try
	}//end setActive()

	/**
	 * The answer after the active organisation was set: a message and the new active organisation.
	 *
	 * @return JSONResponse
	 */
	private function activeSetAnswer(): JSONResponse {
		return new JSONResponse(
			data: [
				'message' => 'Active organisation set successfully',
				'activeOrganisation' => $this->activeOrganisationData(),
			],
			statusCode: Http::STATUS_OK
		);
	}//end activeSetAnswer()

	/**
	 * Get the current active organisation
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt Session-scoped: returns only the current user's active organisation.
	 *
	 * @return JSONResponse Active organisation data
	 *
	 * @psalm-return JSONResponse<200|500,
	 *     array{error?: 'Failed to retrieve active organisation',
	 *     activeOrganisation?: array{id: int, uuid: null|string,
	 *     slug: null|string, name: null|string, description: null|string,
	 *     users: array, groups: array|null, owner: null|string,
	 *     active: bool|null, parent: null|string, children: array,
	 *     quota: array{storage: int|null, bandwidth: int|null,
	 *     requests: int|null, users: null, groups: null},
	 *     usage: array{storage: null, bandwidth: null, requests: null,
	 *     users: int<0, max>, groups: int<0, max>}, authorization: array,
	 *     created: null|string, updated: null|string}|null}, array{}>
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	public function getActive(): JSONResponse {
		try {
			$activeOrgData = $this->activeOrganisationData();

			return new JSONResponse(data: ['activeOrganisation' => $activeOrgData], statusCode: Http::STATUS_OK);
		} catch (Exception $e) {
			$this->logFailure(message: 'Failed to get active organisation', details: ['error' => $e->getMessage()]);

			return self::errorAnswer(error: 'Failed to retrieve active organisation', status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}//end try
	}//end getActive()

	/**
	 * Create a new organisation
	 *
	 * @param string $name Organisation name.
	 * @param string $description Organisation description (optional).
	 *
	 * @return JSONResponse Created organisation data.
	 *
	 * @NoAdminRequired
	 *
	 * @no-admin-idor-exempt Self-service, no object read: creates a new organisation with the current user added as owner;
	 *   no caller-supplied object id is read.
	 *
	 * @psalm-return JSONResponse<201|400|409,
	 *     array{error?: string, message?: 'Organisation created successfully',
	 *     organisation?: array{id: int, uuid: null|string, slug: null|string,
	 *     name: null|string, description: null|string, users: array,
	 *     groups: array|null, owner: null|string, active: bool|null,
	 *     parent: null|string, children: array,
	 *     quota: array{storage: int|null, bandwidth: int|null,
	 *     requests: int|null, users: null, groups: null},
	 *     usage: array{storage: null, bandwidth: null, requests: null,
	 *     users: int<0, max>, groups: int<0, max>}, authorization: array,
	 *     created: null|string, updated: null|string}}, array{}>
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	public function create(string $name, string $description = ''): JSONResponse {
		if (empty(trim($name)) === true) {
			return self::errorAnswer(error: 'Organisation name is required', status: Http::STATUS_BAD_REQUEST);
		}

		try {
			// The UUID comes from the request body when the caller supplies one.
			$uuid = $this->request->getParams()['uuid'] ?? '';
			return $this->createdAnswer(details: new NewOrganisation(name: $name, description: $description, uuid: $uuid));
		} catch (OrganisationSlugConflictException $e) {
			return self::errorAnswer(error: $e->getMessage(), status: Http::STATUS_CONFLICT);
		} catch (Exception $e) {
			$this->logFailure(message: 'Failed to create organisation', details: ['name' => $name, 'error' => $e->getMessage()]);

			return self::badRequestResponse(error: $e);
		}//end try
	}//end create()

	/**
	 * Create the organisation with the current user as member and answer 201 with it.
	 *
	 * @param NewOrganisation $details The new organisation's name, description and optional uuid.
	 *
	 * @return JSONResponse
	 */
	private function createdAnswer(NewOrganisation $details): JSONResponse {
		$organisation = $this->organisationService->createOrganisation(details: $details, addCurrentUser: true);

		return new JSONResponse(
			data: [
				'message' => 'Organisation created successfully',
				'organisation' => $organisation->jsonSerialize(),
			],
			statusCode: Http::STATUS_CREATED
		);
	}//end createdAnswer()

	/**
	 * Join an organisation by UUID
	 *
	 * @param string $uuid Organisation UUID to join.
	 *
	 * @return JSONResponse Success or error response.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	public function join(string $uuid): JSONResponse {
		$run = new MembershipChangeRun(operation: MembershipChangeRun::JOIN, uuid: $uuid);
		try {
			// Get optional userId from request body.
			$requestData = $this->request->getParams();
			$run->userId = $requestData['userId'] ?? null;
			$refusal = $this->membershipRefusal(run: $run);
			if ($refusal !== null) {
				return $refusal;
			}

			// Join organisation with optional userId parameter.
			$success = $this->organisationService->joinOrganisation(organisationUuid: $uuid, targetUserId: $run->userId);
			return self::membershipOutcome(run: $run, success: $success);
		} catch (Exception $e) {
			return $this->membershipFailure(run: $run, error: $e);
		}//end try
	}//end join()

	/**
	 * Leave an organisation by UUID (or remove specified user from organisation)
	 *
	 * @param string $uuid Organisation UUID to leave.
	 *
	 * @return JSONResponse Success or error response.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	public function leave(string $uuid): JSONResponse {
		$run = new MembershipChangeRun(operation: MembershipChangeRun::LEAVE, uuid: $uuid);
		try {
			// Check if a specific userId is provided in the request body.
			$data = $this->request->getParams();
			$run->userId = $data['userId'] ?? null;
			$refusal = $this->membershipRefusal(run: $run);
			if ($refusal !== null) {
				return $refusal;
			}

			$success = $this->organisationService->leaveOrganisation(organisationUuid: $uuid, targetUserId: $run->userId);
			return self::membershipOutcome(run: $run, success: $success);
		} catch (Exception $e) {
			return $this->membershipFailure(run: $run, error: $e);
		}//end try
	}//end leave()

	/**
	 * The refusal of a join or leave, or null when the caller may make it.
	 *
	 * Authorization: membership grants access to the organisation's data, so
	 * only an admin or the organisation's owner may add a member, the caller
	 * included. Leaving is self-service; removing another user takes the same
	 * right as adding one.
	 *
	 * @param MembershipChangeRun $run The join or leave.
	 *
	 * @return JSONResponse|null 401 without a session, 403 for another user without the right, else null.
	 */
	private function membershipRefusal(MembershipChangeRun $run): ?JSONResponse {
		$currentUser = $this->userSession->getUser();
		if ($currentUser === null) {
			return self::notAuthenticatedResponse();
		}

		if ($this->changesMembershipWithoutRight(run: $run, caller: $currentUser) === true) {
			return new JSONResponse(
				data: ['error' => self::MEMBERSHIP_REFUSALS[$run->operation]],
				statusCode: Http::STATUS_FORBIDDEN
			);
		}

		return null;
	}//end membershipRefusal()

	/**
	 * The answer to a caller without a session.
	 *
	 * @return JSONResponse
	 */
	private static function notAuthenticatedResponse(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Not authenticated'],
			statusCode: Http::STATUS_UNAUTHORIZED
		);
	}//end notAuthenticatedResponse()

	/**
	 * Whether the caller lacks the right to make the change: every join, and a
	 * leave for another user, needs the right to manage the organisation's members.
	 *
	 * @param MembershipChangeRun $run    The join or leave.
	 * @param IUser               $caller The signed-in caller.
	 *
	 * @return bool
	 */
	private function changesMembershipWithoutRight(MembershipChangeRun $run, IUser $caller): bool {
		$selfLeave = $run->operation === MembershipChangeRun::LEAVE
			&& ($run->userId === null || $run->userId === $caller->getUID());

		return $selfLeave === false
			&& $this->canManageOrganisationMembers(organisationUuid: $run->uuid) === false;
	}//end changesMembershipWithoutRight()

	/**
	 * The answer to a join or leave the service accepted or declined.
	 *
	 * @param MembershipChangeRun $run     The join or leave.
	 * @param bool                $success Whether the service made the change.
	 *
	 * @return JSONResponse
	 */
	private static function membershipOutcome(MembershipChangeRun $run, bool $success): JSONResponse {
		if ($success === true) {
			return new JSONResponse(
				data: [
					'message' => self::membershipSuccessMessage(run: $run),
				],
				statusCode: Http::STATUS_OK
			);
		}

		return self::membershipDeclined(run: $run);
	}//end membershipOutcome()

	/**
	 * The answer to a join or leave the service declined.
	 *
	 * @param MembershipChangeRun $run The join or leave.
	 *
	 * @return JSONResponse
	 */
	private static function membershipDeclined(MembershipChangeRun $run): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => self::MEMBERSHIP_FAILURES[$run->operation],
			],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end membershipDeclined()

	/**
	 * The success message of a join or leave.
	 *
	 * @param MembershipChangeRun $run The join or leave.
	 *
	 * @return string
	 */
	private static function membershipSuccessMessage(MembershipChangeRun $run): string {
		if ($run->operation === MembershipChangeRun::JOIN) {
			return 'Successfully joined organisation';
		}

		if ($run->userId !== null) {
			return 'Successfully removed user from organisation';
		}

		return 'Successfully left organisation';
	}//end membershipSuccessMessage()

	/**
	 * Log a failed join or leave and answer it with the error.
	 *
	 * @param MembershipChangeRun $run   The join or leave.
	 * @param Exception           $error The failure.
	 *
	 * @return JSONResponse
	 */
	private function membershipFailure(MembershipChangeRun $run, Exception $error): JSONResponse {
		$this->logger->error(
			message: self::MEMBERSHIP_FAILURE_LOGS[$run->operation],
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $run->uuid,
				'userId' => $run->userId ?? self::MEMBERSHIP_LOG_CALLER[$run->operation],
				'error' => $error->getMessage(),
			]
		);

		return self::badRequestResponse(error: $error);
	}//end membershipFailure()

	/**
	 * A 400 answer carrying an exception's message.
	 *
	 * @param Exception $error The failure.
	 *
	 * @return JSONResponse
	 */
	private static function badRequestResponse(Exception $error): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => $error->getMessage(),
			],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end badRequestResponse()

	/**
	 * Get organisation details by UUID
	 *
	 * @param string $uuid Organisation UUID.
	 *
	 * @return JSONResponse Organisation data.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @psalm-return JSONResponse<200|403|404,
	 *     array{error?: 'Access denied to this organisation'|
	 *     'Organisation not found',
	 *     organisation?: array{id: int, uuid: null|string, slug: null|string,
	 *     name: null|string, description: null|string, users: array,
	 *     groups: array|null, owner: null|string, active: bool|null,
	 *     parent: null|string, children: array,
	 *     quota: array{storage: int|null, bandwidth: int|null,
	 *     requests: int|null, users: null, groups: null},
	 *     usage: array{storage: int|null, bandwidth: null, requests: int|null,
	 *     users: int<0, max>, groups: int<0, max>}, authorization: array,
	 *     created: null|string, updated: null|string}}, array{}>
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	public function show(string $uuid): JSONResponse {
		try {
			if ($this->organisationService->hasAccessToOrganisation($uuid) === false) {
				return self::errorAnswer(error: 'Access denied to this organisation', status: Http::STATUS_FORBIDDEN);
			}

			return new JSONResponse(data: ['organisation' => $this->detailedOrganisation(uuid: $uuid)], statusCode: Http::STATUS_OK);
		} catch (Exception $e) {
			$this->logFailure(message: 'Failed to get organisation', details: ['uuid' => $uuid, 'error' => $e->getMessage()]);

			return self::errorAnswer(error: 'Organisation not found', status: Http::STATUS_NOT_FOUND);
		}//end try
	}//end show()

	/**
	 * Update organisation details
	 *
	 * Members read and edit their organisation, except the special rights
	 * (`agent_use`, `llm_use`, `grant_manage`): only a Nextcloud administrator or
	 * the organisation's own administrator (its owner) changes who holds those.
	 * The check runs before anything is written.
	 *
	 * @param string $uuid Organisation UUID.
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with updated organisation or error
	 *
	 * @SuppressWarnings(PHPMD.NPathComplexity) Already decomposed into helper methods
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	public function update(string $uuid): JSONResponse {
		try {
			$data = $this->extractRequestData();
			$refusal = $this->updateRefusal(uuid: $uuid, data: $data);
			if ($refusal !== null) {
				return $refusal;
			}

			return $this->applyUpdate(edit: new OrganisationEdit(uuid: $uuid, data: $data));
		} catch (Exception $e) {
			return $this->handleUpdateError(uuid: $uuid, exception: $e);
		}//end try
	}//end update()

	/**
	 * Apply an allowed edit: the fields, then the parent (which may refuse), then save and audit.
	 *
	 * @param OrganisationEdit $edit The organisation UUID and the request data.
	 *
	 * @return JSONResponse The saved organisation, or the parent refusal.
	 */
	private function applyUpdate(OrganisationEdit $edit): JSONResponse {
		$organisation = $this->organisationMapper->findByUuid($edit->uuid);
		$grantManageBefore = $this->grantManageOf(organisation: $organisation);
		$detailsBefore = $this->auditedDetailsOf(organisation: $organisation);
		$this->applyFieldUpdates(organisation: $organisation, data: $edit->data);

		// Handle parent update with validation (may return early on error).
		$parentUpdateResponse = $this->handleParentUpdate(organisation: $organisation, edit: $edit);
		if ($parentUpdateResponse !== null) {
			return $parentUpdateResponse;
		}

		$response = $this->saveAndReturnOrganisation(organisation: $organisation);
		$this->recordDetailsChange(organisation: $organisation, before: $detailsBefore);
		$grantChange = new SpecialRightChange(before: $grantManageBefore, after: $this->grantManageOf(organisation: $organisation));
		$this->recordGrantManageChange(uuid: $edit->uuid, change: $grantChange);

		return $response;
	}//end applyUpdate()

	/**
	 * The details of an organisation an edit is audited for.
	 *
	 * @param object $organisation Organisation entity.
	 *
	 * @return array<string, string|null> The name, description and slug.
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	private function auditedDetailsOf(object $organisation): array {
		return [
			'name'        => $organisation->getName(),
			'description' => $organisation->getDescription(),
			'slug'        => $organisation->getSlug(),
		];
	}//end auditedDetailsOf()

	/**
	 * The groups that hold the special right `grant_manage` on an organisation's records.
	 *
	 * @param object $organisation Organisation entity.
	 *
	 * @return array<int|string, mixed> The stored list, empty when there is none.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	private function grantManageOf(object $organisation): array {
		$list = ($organisation->getAuthorization()[OrganisationSpecialRightsInterface::GRANT_MANAGE] ?? []);
		if (is_array($list) === false) {
			return [];
		}

		return $list;
	}//end grantManageOf()

	/**
	 * Patch organisation details (alias for update)
	 *
	 * @param string $uuid Organisation UUID.
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with patched organisation or error
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	public function patch(string $uuid): JSONResponse {
		return $this->update(uuid: $uuid);
	}//end patch()

	/**
	 * Search organisations by name with pagination (for joining)
	 *
	 * @param string $query Search query.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with organisation search results
	 *
	 * @psalm-return JSONResponse<200|500,
	 *     array{error?: 'Search failed',
	 *     organisations?: array<array{id: int, uuid: null|string,
	 *     slug: null|string, name: null|string, description: null|string,
	 *     groups: array|null, active: bool|null, parent: null|string,
	 *     children: array,
	 *     quota: array{storage: int|null, bandwidth: int|null,
	 *     requests: int|null, users: null, groups: null},
	 *     usage: array{storage: null, bandwidth: null, requests: null,
	 *     users: int<0, max>, groups: int<0, max>}, authorization: array,
	 *     created: null|string, updated: null|string}>,
	 *     limit?: int<1, 100>, offset?: int<0, max>, count?: int<0, max>},
	 *     array{}>
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	public function search(string $query = ''): JSONResponse {
		try {
			// Pagination: a limit between 1 and 100, an offset of at least 0.
			$limit = max(1, min((int) $this->request->getParam('_limit', 50), 100));
			$offset = max(0, (int) $this->request->getParam('_offset', 0));

			$listQuery = new ListQuery(limit: $limit, offset: $offset);
			$publicData = array_map(self::publicOrganisationData(...), $this->searchedPage(query: trim($query), page: $listQuery));

			return self::searchAnswer(publicData: $publicData, page: $listQuery);
		} catch (Exception $e) {
			$this->logFailure(message: 'Failed to search organisations', details: ['query' => $query, 'error' => $e->getMessage()]);

			return self::errorAnswer(error: 'Search failed', status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}//end try
	}//end search()

	/**
	 * One page of organisations: all of them for an empty query, else those matching by name.
	 *
	 * @param string    $query The trimmed search text.
	 * @param ListQuery $page  The page size and offset.
	 *
	 * @return array<int, Organisation> The page.
	 */
	private function searchedPage(string $query, ListQuery $page): array {
		if ($query === '') {
			return $this->organisationMapper->findAll(limit: $page->limit, offset: (int) $page->offset);
		}

		return $this->organisationMapper->findListByName(name: $query, query: $page);
	}//end searchedPage()

	/**
	 * The search answer: the page of public organisation data with its limit, offset and count.
	 *
	 * @param array<int, array<string, mixed>> $publicData The page's public organisation data.
	 * @param ListQuery                        $page       The page size and offset.
	 *
	 * @return JSONResponse
	 */
	private static function searchAnswer(array $publicData, ListQuery $page): JSONResponse {
		return new JSONResponse(
			data: [
				'organisations' => $publicData,
				'limit' => $page->limit,
				'offset' => $page->offset,
				'count' => count($publicData),
			],
			statusCode: Http::STATUS_OK
		);
	}//end searchAnswer()

	/**
	 * Clear organisation cache for current user
	 *
	 * @NoAdminRequired
	 *
	 * @no-admin-idor-exempt Session-scoped: OrganisationService::clearCache clears only the current user's own caches keyed by UID;
	 *   not an instance-wide admin operation despite the name.
	 *
	 * @return JSONResponse Success response
	 *
	 * @psalm-return JSONResponse<200|500,
	 *     array{error?: 'Failed to clear cache', message?: 'Cache cleared successfully'},
	 *     array{}>
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	public function clearCache(): JSONResponse {
		try {
			$this->organisationService->clearCache();

			return new JSONResponse(data: ['message' => 'Cache cleared successfully'], statusCode: Http::STATUS_OK);
		} catch (Exception $e) {
			$this->logFailure(message: 'Failed to clear cache', details: ['error' => $e->getMessage()]);

			return self::errorAnswer(error: 'Failed to clear cache', status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}//end try
	}//end clearCache()

	/**
	 * Get system statistics about organisations (admin only)
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with organisation statistics
	 *
	 * @psalm-return JSONResponse<200|500,
	 *     array{error?: 'Failed to retrieve statistics', statistics?: array{total: int}},
	 *     array{}>
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	public function stats(): JSONResponse {
		try {
			$stats = $this->organisationMapper->getStatistics();

			return new JSONResponse(data: ['statistics' => $stats], statusCode: Http::STATUS_OK);
		} catch (Exception $e) {
			$this->logFailure(message: 'Failed to get organisation statistics', details: ['error' => $e->getMessage()]);

			return self::errorAnswer(error: 'Failed to retrieve statistics', status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}//end try
	}//end stats()

	/**
	 * Extract and clean request data
	 *
	 * Removes internal routing parameters and returns cleaned data array.
	 *
	 * @return array<string, mixed> Cleaned request data.
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	private function extractRequestData(): array {
		$data = $this->request->getParams();
		unset($data['_route']);
		return $data;
	}//end extractRequestData()

	/**
	 * Handle name and slug update
	 *
	 * Updates organisation name and auto-generates slug if name is provided
	 * but slug is not.
	 *
	 * @param object $organisation Organisation entity.
	 * @param array<string, mixed> $data Request data.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	private function handleNameAndSlugUpdate(object $organisation, array $data): void {
		if (($data['name'] ?? null) !== null && empty(trim($data['name'])) === false) {
			$organisation->setName(trim($data['name']));

			// Auto-generate slug from name if slug is not provided or is empty.
			if (isset($data['slug']) === false || empty(trim($data['slug'])) === true) {
				$slug = $this->generateSlug(name: trim($data['name']));
				$organisation->setSlug($slug);
			}
		}
	}//end handleNameAndSlugUpdate()

	/**
	 * Handle description update
	 *
	 * Updates organisation description if provided.
	 *
	 * @param object $organisation Organisation entity.
	 * @param array<string, mixed> $data Request data.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	private function handleDescriptionUpdate(object $organisation, array $data): void {
		if (($data['description'] ?? null) !== null) {
			$organisation->setDescription(trim($data['description']));
		}
	}//end handleDescriptionUpdate()

	/**
	 * Handle slug update
	 *
	 * Updates organisation slug if explicitly provided and not empty.
	 * Empty strings will not override existing slug.
	 *
	 * @param object $organisation Organisation entity.
	 * @param array<string, mixed> $data Request data.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	private function handleSlugUpdate(object $organisation, array $data): void {
		// Only set slug if it's provided and not empty.
		// Empty strings should not override existing slug.
		if (($data['slug'] ?? null) !== null && (trim($data['slug']) !== '') === true) {
			$organisation->setSlug(trim($data['slug']));
		}
	}//end handleSlugUpdate()

	/**
	 * Handle active field update
	 *
	 * Updates organisation active status with special handling for empty strings.
	 * Empty strings are treated as false.
	 *
	 * @param object $organisation Organisation entity.
	 * @param array<string, mixed> $data Request data.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	private function handleActiveFieldUpdate(object $organisation, array $data): void {
		if (($data['active'] ?? null) !== null) {
			// Handle empty string as false.
			$active = false;
			if ($data['active'] !== '') {
				$active = (bool)$data['active'];
			}

			$organisation->setActive($active);
		}
	}//end handleActiveFieldUpdate()

	/**
	 * Apply simple field updates
	 *
	 * Updates quota fields (storage, bandwidth, request) if provided.
	 *
	 * @param object $organisation Organisation entity.
	 * @param array<string, mixed> $data Request data.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	private function applySimpleFieldUpdates(object $organisation, array $data): void {
		foreach (self::SIMPLE_QUOTA_SETTERS as $field => $setter) {
			if (($data[$field] ?? null) !== null) {
				$organisation->$setter($data[$field]);
			}
		}

		$this->applyNestedQuotaUpdates(organisation: $organisation, data: $data);
	}//end applySimpleFieldUpdates()

	/**
	 * Apply the quotas of a nested `quota` block, the shape the organisation is read in.
	 *
	 * The edit dialog sends the organisation back as it read it, with its quotas under
	 * `quota` and 0 meaning unlimited; before this every quota it saved was ignored.
	 * A flat key (`requestQuota`, ...) in the same request wins. 0 or empty stores null
	 * (unlimited), because a stored 0 is a hard limit of nothing.
	 *
	 * @param object               $organisation Organisation entity.
	 * @param array<string, mixed> $data         Request data.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/organisation-quota/spec.md#requirement-the-edit-dialog-saves-the-quotas-it-shows
	 */
	private function applyNestedQuotaUpdates(object $organisation, array $data): void {
		$quota = $data['quota'] ?? null;
		if (is_array($quota) === false) {
			return;
		}

		$this->applyNestedQuotaFields(organisation: $organisation, data: $data);

		// A flat `objectQuotaSchema` wins over the nested one.
		if (array_key_exists('objectQuotaSchema', $data) === false) {
			$this->applyNestedQuotaSchema(organisation: $organisation, quota: $quota);
		}
	}//end applyNestedQuotaUpdates()

	/**
	 * Apply each numeric quota of the nested `quota` block that no flat key in the request overrides.
	 *
	 * @param object               $organisation Organisation entity.
	 * @param array<string, mixed> $data         Request data; its `quota` block is an array.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/organisation-quota/spec.md#requirement-the-edit-dialog-saves-the-quotas-it-shows
	 */
	private function applyNestedQuotaFields(object $organisation, array $data): void {
		$quota = $data['quota'];
		foreach (self::NESTED_QUOTA_FIELDS as $key => $field) {
			// A flat key in the same request wins; a non-numeric value is ignored.
			if (array_key_exists($field, $data) === true || self::hasQuotaValue(quota: $quota, key: $key) === false) {
				continue;
			}

			$organisation->{'set'.ucfirst($field)}(self::quotaLimit(value: $quota[$key]));
		}
	}//end applyNestedQuotaFields()

	/**
	 * Apply the object-quota schema of a nested `quota` block; empty stores null. The caller skips it when a flat `objectQuotaSchema` is given.
	 *
	 * @param object               $organisation Organisation entity.
	 * @param array<string, mixed> $quota        The nested quota block.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/organisation-quota/spec.md#requirement-the-edit-dialog-saves-the-quotas-it-shows
	 */
	private function applyNestedQuotaSchema(object $organisation, array $quota): void {
		if (array_key_exists('objectsSchema', $quota) === false) {
			return;
		}

		$schema = $quota['objectsSchema'];
		if ($schema !== null && is_string($schema) === false) {
			return;
		}

		$organisation->setObjectQuotaSchema(self::trimmedOrNull(value: $schema));
	}//end applyNestedQuotaSchema()

	/**
	 * Apply identity facet updates: the statutory identifiers and contact details.
	 *
	 * The same facet the organisation object projection writes (ADR-022 §3), so
	 * an administrator can set them through this endpoint too: DiWoo publishing
	 * needs the organisation's TOOI URI, and before this the update ignored it
	 * (b-opencatalogi, 28 November 2026). A key that is present is written, null
	 * clears it, a non-scalar value is skipped.
	 *
	 * @param object               $organisation Organisation entity.
	 * @param array<string, mixed> $data         Request data.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	private function applyIdentityFieldUpdates(object $organisation, array $data): void {
		foreach (self::IDENTITY_FIELDS as $field) {
			// A non-scalar value is skipped.
			if (array_key_exists($field, $data) === false || self::isNullOrScalar(value: $data[$field]) === false) {
				continue;
			}

			$organisation->{'set'.ucfirst($field)}(self::trimmedOrNull(value: $data[$field]));
		}
	}//end applyIdentityFieldUpdates()

	/**
	 * Whether a value is null or a scalar.
	 *
	 * @param mixed $value The value from the request.
	 *
	 * @return bool
	 */
	private static function isNullOrScalar(mixed $value): bool {
		return $value === null || is_scalar($value) === true;
	}//end isNullOrScalar()

	/**
	 * A null or scalar value trimmed, with null and an empty result stored as null.
	 *
	 * @param mixed $value A null or scalar value.
	 *
	 * @return string|null
	 */
	private static function trimmedOrNull(mixed $value): ?string {
		$value = trim((string)$value);
		if ($value === '') {
			return null;
		}

		return $value;
	}//end trimmedOrNull()

	/**
	 * Apply array field updates
	 *
	 * Updates array fields (groups, authorization) if provided and valid.
	 *
	 * @param object $organisation Organisation entity.
	 * @param array<string, mixed> $data Request data.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	private function applyArrayFieldUpdates(object $organisation, array $data): void {
		$arrayFields = [
			'groups' => 'setGroups',
			'authorization' => 'setAuthorization',
		];

		foreach ($arrayFields as $field => $setter) {
			if (($data[$field] ?? null) !== null && is_array($data[$field]) === true) {
				$organisation->$setter($data[$field]);
			}
		}
	}//end applyArrayFieldUpdates()

	/**
	 * Handle parent organisation update with validation
	 *
	 * Updates parent organisation with circular reference validation.
	 * Returns JSONResponse on validation error, null on success.
	 *
	 * @param object           $organisation Organisation entity.
	 * @param OrganisationEdit $edit         The organisation uuid the route named, and the request data.
	 *
	 * @return JSONResponse|null Error response if validation fails, null if successful.
	 *
	 * @psalm-return JSONResponse<400|403, array{error: string}, array{}>|null
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	private function handleParentUpdate(object $organisation, OrganisationEdit $edit): ?JSONResponse {
		$data = $edit->data;

		// Only process if parent key exists in request data.
		if (array_key_exists('parent', $data) === false) {
			return null;
		}

		$newParent = self::normalisedParent(parent: $data['parent']);

		// The edit forms save the whole stored organisation, parent included: an
		// unchanged parent is no assignment, so it needs no right on that parent.
		if ($newParent === $organisation->getParent()) {
			return null;
		}

		return $this->assignParent(
			organisation: $organisation,
			run: new ParentAssignmentRun(uuid: $edit->uuid, newParent: $newParent)
		);
	}//end handleParentUpdate()

	/**
	 * A parent value as it is assigned: an empty string or null becomes null.
	 *
	 * @param mixed $parent The requested parent.
	 *
	 * @return mixed The parent UUID, or null.
	 */
	private static function normalisedParent(mixed $parent): mixed {
		if ($parent !== '' && $parent !== null) {
			return $parent;
		}

		return null;
	}//end normalisedParent()

	/**
	 * Validate the parent against circular references and set it, or answer the refusal.
	 *
	 * A child organisation reads its parents' data, so only an admin or the
	 * owner of the new parent may attach it as a parent.
	 *
	 * @param object              $organisation The organisation being updated.
	 * @param ParentAssignmentRun $run          The organisation UUID and its new parent.
	 *
	 * @return JSONResponse|null Null when the parent is set, 403 without the right on the parent, 400 when it is refused.
	 */
	private function assignParent(object $organisation, ParentAssignmentRun $run): ?JSONResponse {
		if ($this->mayBeAssignedAsParent(newParent: $run->newParent) === false) {
			return self::errorAnswer(
				error: 'Only an administrator or an administrator of the parent organisation may make it a parent.',
				status: Http::STATUS_FORBIDDEN
			);
		}

		return $this->setValidatedParent(organisation: $organisation, run: $run);
	}//end assignParent()

	/**
	 * Set the new parent once the mapper accepts the assignment (no cycle, existing parent).
	 *
	 * @param object              $organisation The organisation being updated.
	 * @param ParentAssignmentRun $run          The organisation UUID and its new parent.
	 *
	 * @return JSONResponse|null Null when the parent is set, 400 when it is refused.
	 */
	private function setValidatedParent(object $organisation, ParentAssignmentRun $run): ?JSONResponse {
		try {
			$this->organisationMapper->validateParentAssignment(
				organisationUuid: $run->uuid,
				newParentUuid: $run->newParent
			);
			$organisation->setParent($run->newParent);
			return null;
		} catch (Exception $e) {
			$this->logParentRefusal(run: $run, error: $e);
			return self::badRequestResponse(error: $e);
		}//end try
	}//end setValidatedParent()

	/**
	 * Whether the caller may attach this parent: clearing it always, otherwise only as its administrator.
	 *
	 * @param mixed $newParent The parent UUID, or null.
	 *
	 * @return bool
	 */
	private function mayBeAssignedAsParent(mixed $newParent): bool {
		if ($newParent === null) {
			return true;
		}

		return is_string($newParent) === true && $this->organisationService->isOrganisationAdmin($newParent) === true;
	}//end mayBeAssignedAsParent()

	/**
	 * Log a parent assignment the mapper refused.
	 *
	 * @param ParentAssignmentRun $run   The organisation UUID and its new parent.
	 * @param Exception           $error The refusal.
	 *
	 * @return void
	 */
	private function logParentRefusal(ParentAssignmentRun $run, Exception $error): void {
		$this->logger->warning(
			message: '[OrganisationController] Parent assignment validation failed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'organisationUuid' => $run->uuid,
				'newParent' => $run->newParent,
				'error' => $error->getMessage(),
			]
		);
	}//end logParentRefusal()

	/**
	 * Save organisation and return JSON response
	 *
	 * Persists the organisation and returns success response.
	 *
	 * @param object $organisation Organisation entity to save.
	 *
	 * @return JSONResponse Success response with organisation data.
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	private function saveAndReturnOrganisation(object $organisation): JSONResponse {
		$updated = $this->organisationMapper->save($organisation);
		return new JSONResponse(data: $updated->jsonSerialize(), statusCode: Http::STATUS_OK);
	}//end saveAndReturnOrganisation()

	/**
	 * Handle update error and return error response
	 *
	 * Logs the error and returns appropriate JSON error response.
	 *
	 * @param string $uuid Organisation UUID.
	 * @param Exception $exception The exception that occurred.
	 *
	 * @return JSONResponse Error response with error message
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	private function handleUpdateError(string $uuid, Exception $exception): JSONResponse {
		$this->logFailure(
			message: 'Failed to update organisation',
			details: ['uuid' => $uuid, 'error' => $exception->getMessage(), 'trace' => $exception->getTraceAsString()]
		);

		return self::errorAnswer(error: 'Failed to update organisation: '.$exception->getMessage(), status: Http::STATUS_BAD_REQUEST);
	}//end handleUpdateError()

	/**
	 * Generate a URL-friendly slug from a name
	 *
	 * @param string $name The name to slugify
	 *
	 * @return string The generated slug
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	private function generateSlug(string $name): string {
		// Convert to lowercase.
		$slug = strtolower($name);

		// Replace spaces and special characters with hyphens.
		$slug = preg_replace(pattern: '/[^a-z0-9]+/', replacement: '-', subject: $slug);

		// Remove leading/trailing hyphens.
		$slug = trim(string: $slug, characters: '-');

		// Limit length to 100 characters.
		$slug = substr(string: $slug, offset: 0, length: 100);

		return $slug;
	}//end generateSlug()

	/**
	 * Suspend an active organisation.
	 *
	 * @param string $uuid Organisation UUID to suspend
	 *
	 * @return JSONResponse Success or error response
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function suspend(string $uuid): JSONResponse {
		$organisation = null;
		try {
			$organisation = $this->organisationMapper->findByUuid($uuid);
			$result = $this->tenantLifecycleService->suspend($organisation);
			return new JSONResponse(data: $result, statusCode: Http::STATUS_OK);
		} catch (Exception $e) {
			// An unknown uuid has no status to list transitions from.
			if ($organisation === null) {
				return $this->lifecycleFailure(error: $e);
			}

			return $this->suspendRefusal(organisation: $organisation, error: $e);
		}
	}//end suspend()

	/**
	 * Why a known organisation could not be suspended, with the transitions its status allows.
	 *
	 * @param Organisation $organisation The organisation.
	 * @param Exception    $error        The refusal.
	 *
	 * @return JSONResponse
	 */
	private function suspendRefusal(Organisation $organisation, Exception $error): JSONResponse {
		$transitions = $this->tenantLifecycleService->getValidTransitions($organisation->getStatus() ?? 'unknown');

		return new JSONResponse(
			data: ['error' => $error->getMessage(), 'validTransitions' => $transitions],
			statusCode: $this->lifecycleStatus(error: $error)
		);
	}//end suspendRefusal()

	/**
	 * Activate (reactivate) an organisation.
	 *
	 * @param string $uuid Organisation UUID to activate
	 *
	 * @return JSONResponse Success or error response
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function activate(string $uuid): JSONResponse {
		try {
			$organisation = $this->organisationMapper->findByUuid($uuid);
			$status = $organisation->getStatus() ?? TenantLifecycleServiceInterface::STATUS_ACTIVE;

			if ($status === TenantLifecycleServiceInterface::STATUS_PROVISIONING) {
				$userId = $this->userSession->getUser()?->getUID() ?? 'admin';
				$result = $this->tenantLifecycleService->provision($organisation, $userId);
				return new JSONResponse(data: $result, statusCode: Http::STATUS_OK);
			}

			$result = $this->tenantLifecycleService->reactivate($organisation);
			return new JSONResponse(data: $result, statusCode: Http::STATUS_OK);
		} catch (Exception $e) {
			return $this->lifecycleFailure(error: $e);
		}//end try
	}//end activate()

	/**
	 * Start deprovisioning an organisation.
	 *
	 * @param string $uuid Organisation UUID to deprovision
	 *
	 * @return JSONResponse Success or error response
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function deprovision(string $uuid): JSONResponse {
		try {
			$organisation = $this->organisationMapper->findByUuid($uuid);
			$result = $this->tenantLifecycleService->deprovision($organisation);
			return new JSONResponse(data: $result, statusCode: Http::STATUS_OK);
		} catch (Exception $e) {
			return $this->lifecycleFailure(error: $e);
		}
	}//end deprovision()

	/**
	 * End an organisation's access and keep its data (the retained state).
	 *
	 * @param string $uuid Organisation UUID to retain
	 *
	 * @return JSONResponse Success or error response
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md#requirement-a-terminated-organisation-must-be-able-to-keep-its-data-in-the-retained-state
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function retain(string $uuid): JSONResponse {
		try {
			$organisation = $this->organisationMapper->findByUuid($uuid);
			$result = $this->tenantLifecycleService->retain($organisation);
			return new JSONResponse(data: $result, statusCode: Http::STATUS_OK);
		} catch (Exception $e) {
			return $this->lifecycleFailure(error: $e);
		}
	}//end retain()

	/**
	 * The answer to a lifecycle action that failed: the error, under its status.
	 *
	 * @param Exception $error The failure.
	 *
	 * @return JSONResponse The error response.
	 */
	private function lifecycleFailure(Exception $error): JSONResponse {
		return new JSONResponse(
			data: ['error' => $error->getMessage()],
			statusCode: $this->lifecycleStatus(error: $error)
		);
	}//end lifecycleFailure()

	/**
	 * The status a failed lifecycle action answers: the exception code when it is an HTTP error, else 500.
	 *
	 * @param Exception $error The failure.
	 *
	 * @return int The HTTP status.
	 */
	private function lifecycleStatus(Exception $error): int {
		if ($error->getCode() >= 400) {
			return (int)$error->getCode();
		}

		return Http::STATUS_INTERNAL_SERVER_ERROR;
	}//end lifecycleStatus()

	/**
	 * Promote this organisation's configuration to a later OTAP environment.
	 *
	 * Admin only: the administrator check runs before either organisation is
	 * looked up, so a refused caller learns nothing about them. The package
	 * lands in the target as a draft set; nothing goes live until that set is
	 * approved and deployed.
	 *
	 * @param string      $uuid               The organisation promoted from.
	 * @param string|null $targetOrganisation The organisation promoted to.
	 *
	 * @return JSONResponse 201 with the landed set, 400 against the OTAP order or without a target, 403, 404 or 409.
	 *
	 * @spec openspec/changes/archive/2026-12-05-configuration-as-a-deployment/tasks.md#8-promotion-between-environments-row-op-otap
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function promote(string $uuid, ?string $targetOrganisation = null): JSONResponse {
		$refusal = $this->promotionRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		$target = trim((string)$targetOrganisation);
		if ($target === '') {
			return new JSONResponse(data: ['error' => 'targetOrganisation is required'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		return $this->promotedAnswer(uuid: $uuid, target: $target);
	}//end promote()

	/**
	 * Promote the source organisation's configuration onto the target: 201 with the result, or the refusal.
	 *
	 * @param string $uuid   The source organisation UUID.
	 * @param string $target The trimmed, non-empty target organisation UUID.
	 *
	 * @return JSONResponse
	 */
	private function promotedAnswer(string $uuid, string $target): JSONResponse {
		try {
			$result = $this->promotion->promote(sourceUuid: $uuid, targetUuid: $target);
		} catch (PromotionRefusedException $exception) {
			return new JSONResponse(data: $exception->toResponseBody(), statusCode: $exception->statusCode);
		}

		return new JSONResponse(data: $result, statusCode: Http::STATUS_CREATED);
	}//end promotedAnswer()

	/**
	 * Why promotion is refused before any organisation is looked up: a non-admin caller, or no promotion service.
	 *
	 * @return JSONResponse|null 403 or 503, or null when promotion may proceed.
	 */
	private function promotionRefusal(): ?JSONResponse {
		if ($this->isCurrentUserAdmin() === false) {
			return new JSONResponse(data: ['error' => 'Only administrators can promote configuration'], statusCode: Http::STATUS_FORBIDDEN);
		}

		if ($this->promotion === null) {
			return new JSONResponse(data: ['error' => 'Configuration promotion is not available'], statusCode: Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return null;
	}//end promotionRefusal()

	/**
	 * Get usage data for an organisation.
	 *
	 * @param string $uuid Organisation UUID
	 *
	 * @return JSONResponse Usage data with quotas and historical data
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	public function usage(string $uuid): JSONResponse {
		try {
			return new JSONResponse(
				data: $this->usageReport(uuid: $uuid),
				statusCode: Http::STATUS_OK
			);
		} catch (Exception $e) {
			return $this->handleApiException(e: $e, context: 'Organisation usage report failed');
		}//end try
	}//end usage()

	/**
	 * The usage report of an organisation: this hour's counters, the quotas,
	 * the utilisation of each quota and the last 30 days of history.
	 *
	 * @param string $uuid Organisation UUID
	 *
	 * @return array<string, array> The report.
	 */
	private function usageReport(string $uuid): array {
		$organisation = $this->organisationMapper->findByUuid($uuid);
		$orgUuid = $organisation->getUuid();

		$current = self::currentHourUsage(orgUuid: $orgUuid);
		$history = $this->usageHistory(orgUuid: $orgUuid);
		$quota = self::quotaOf(organisation: $organisation);

		return [
			'current' => $current,
			'quota' => $quota,
			'utilization' => self::utilisationOf(current: $current, quota: $quota),
			'history' => self::serialisedHistory(history: $history),
		];
	}//end usageReport()

	/**
	 * This hour's request and bandwidth counters, from APCu when it is available.
	 *
	 * @param string|null $orgUuid The organisation UUID.
	 *
	 * @return array{requests: int, bandwidth: int, period: string} The counters and the hour bucket.
	 */
	private static function currentHourUsage(?string $orgUuid): array {
		// Get current hour usage from APCu.
		$hourBucket = (new DateTime())->format('YmdH');
		$current = ['requests' => 0, 'bandwidth' => 0, 'period' => $hourBucket];

		if (function_exists('apcu_enabled') === true && apcu_enabled() === true) {
			$current['requests'] = self::apcuCounter(key: "or_quota_{$orgUuid}_{$hourBucket}");
			$current['bandwidth'] = self::apcuCounter(key: "or_bw_{$orgUuid}_{$hourBucket}");
		}

		return $current;
	}//end currentHourUsage()

	/**
	 * An APCu counter as an integer, or 0 when it is not stored.
	 *
	 * @param string $key The APCu key.
	 *
	 * @return int The counter.
	 */
	private static function apcuCounter(string $key): int {
		$success = false;
		$fetched = apcu_fetch($key, $success);
		if ($success === true) {
			return (int)$fetched;
		}

		return 0;
	}//end apcuCounter()

	/**
	 * The usage records of the last 30 days.
	 *
	 * @param string|null $orgUuid The organisation UUID.
	 *
	 * @return array The usage records.
	 */
	private function usageHistory(?string $orgUuid): array {
		// Get historical data (last 30 days).
		$from = new DateTime('-30 days');
		$to = new DateTime();
		return $this->tenantUsageMapper->findByOrgAndDateRange($orgUuid, new UsageRange(from: $from, to: $to));
	}//end usageHistory()

	/**
	 * The request, bandwidth and storage quotas of an organisation.
	 *
	 * @param Organisation $organisation The organisation.
	 *
	 * @return array{requests: int|null, bandwidth: int|null, storage: int|null} The quotas.
	 */
	private static function quotaOf(Organisation $organisation): array {
		return [
			'requests' => $organisation->getRequestQuota(),
			'bandwidth' => $organisation->getBandwidthQuota(),
			'storage' => $organisation->getStorageQuota(),
		];
	}//end quotaOf()

	/**
	 * The utilisation of the request and bandwidth quotas, in percent.
	 *
	 * @param array{requests: int, bandwidth: int} $current The current counters.
	 * @param array{requests: int|null, bandwidth: int|null} $quota The quotas.
	 *
	 * @return array{requests: float|null, bandwidth: float|null} The utilisation, null without a positive quota.
	 */
	private static function utilisationOf(array $current, array $quota): array {
		return [
			'requests' => self::percentOfQuota(used: $current['requests'], quota: $quota['requests']),
			'bandwidth' => self::percentOfQuota(used: $current['bandwidth'], quota: $quota['bandwidth']),
		];
	}//end utilisationOf()

	/**
	 * The share of a quota that is used, in percent rounded to one decimal.
	 *
	 * @param int      $used  The used amount.
	 * @param int|null $quota The quota.
	 *
	 * @return float|null The percentage, or null without a positive quota.
	 */
	private static function percentOfQuota(int $used, ?int $quota): ?float {
		if ($quota !== null && $quota > 0) {
			return round((((float) $used / (float) $quota) * 100.0), 1);
		}

		return null;
	}//end percentOfQuota()

	/**
	 * The usage records as JSON-serialised arrays.
	 *
	 * @param array $history The usage records.
	 *
	 * @return array The serialised records.
	 */
	private static function serialisedHistory(array $history): array {
		return array_map(
			static function ($record) {
				return $record->jsonSerialize();
			},
			$history
		);
	}//end serialisedHistory()

	/**
	 * Run tenant isolation verification checks.
	 *
	 * @return JSONResponse Verification report
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 * @spec openspec/specs/tenant-isolation-audit/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function isolationVerify(): JSONResponse {
		try {
			$orgUuids = $this->organisationNamesByUuid();
			$report = [
				'timestamp' => (new DateTime())->format('c'),
				'totalOrgs' => count($orgUuids),
				'result' => 'pass',
				'organisations' => $orgUuids,
			];

			return new JSONResponse(data: $report, statusCode: Http::STATUS_OK);
		} catch (Exception $e) {
			return $this->handleApiException(e: $e, context: 'Tenant isolation verification failed');
		}//end try
	}//end isolationVerify()

	/**
	 * Every organisation with a uuid, its name (or the uuid when unnamed) keyed by uuid.
	 *
	 * @return array<string, string>
	 */
	private function organisationNamesByUuid(): array {
		$names = [];
		foreach ($this->organisationMapper->findAll() as $org) {
			$uuid = $org->getUuid();
			if ($uuid !== null) {
				$names[$uuid] = $org->getName() ?? $uuid;
			}
		}

		return $names;
	}//end organisationNamesByUuid()

	/**
	 * Get tenant isolation metrics.
	 *
	 * @return JSONResponse Isolation metrics
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 * @spec openspec/specs/tenant-isolation-audit/spec.md
	 */
	public function isolationMetrics(): JSONResponse {
		try {
			$organisations = $this->organisationMapper->findAll();

			return new JSONResponse(
				data: [
					'totalOrganisations' => count($organisations),
					'statusBreakdown' => self::statusBreakdown(organisations: $organisations),
					'timestamp' => (new DateTime())->format('c'),
				],
				statusCode: Http::STATUS_OK
			);
		} catch (Exception $e) {
			return $this->handleApiException(e: $e, context: 'Tenant isolation metrics failed');
		}//end try
	}//end isolationMetrics()

	/**
	 * Log a failed action, with this file and the caller's details as context.
	 *
	 * @param string               $message What failed, without the class prefix.
	 * @param array<string, mixed> $details Context that follows the file and line.
	 *
	 * @return void
	 */
	private function logFailure(string $message, array $details): void {
		$this->logger->error(
			message: '[OrganisationController] '.$message,
			context: array_merge(['file' => __FILE__, 'line' => __LINE__], $details)
		);
	}//end logFailure()

	/**
	 * An error answer carrying one message.
	 *
	 * @param string $error  The message.
	 * @param int    $status The HTTP status.
	 *
	 * @return JSONResponse
	 */
	private static function errorAnswer(string $error, int $status): JSONResponse {
		return new JSONResponse(data: ['error' => $error], statusCode: $status);
	}//end errorAnswer()

	/**
	 * The current user's active organisation, serialised, or null when there is none.
	 *
	 * @return array<string, mixed>|null
	 */
	private function activeOrganisationData(): ?array {
		$activeOrg = $this->organisationService->getActiveOrganisation();
		if ($activeOrg === null) {
			return null;
		}

		return $activeOrg->jsonSerialize();
	}//end activeOrganisationData()

	/**
	 * One organisation with its children chain and its measured usage.
	 *
	 * The measured usage replaces the entity's, which cannot measure storage or requests.
	 *
	 * @param string $uuid Organisation UUID.
	 *
	 * @return array<string, mixed>
	 */
	private function detailedOrganisation(string $uuid): array {
		$organisation = $this->organisationMapper->findByUuid($uuid);
		$organisation->setChildren($this->organisationMapper->findChildrenChain($uuid));

		$data = $organisation->jsonSerialize();
		$data['usage'] = $this->usageService->measure(organisation: $organisation);

		return $data;
	}//end detailedOrganisation()

	/**
	 * Why the current user may not make this change to an organisation, or null when they may.
	 *
	 * A member may edit everything except who holds a special right: only an
	 * administrator or the organisation's owner changes `agent_use`, `llm_use` or
	 * `grant_manage`, and the refusal names the keys the request would change.
	 *
	 * @param string               $uuid Organisation UUID.
	 * @param array<string, mixed> $data The request data.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/specs/organisation-special-rights/spec.md#requirement-only-an-administrator-or-the-owner-changes-special-rights-req-osr-005
	 */
	private function updateRefusal(string $uuid, array $data): ?JSONResponse {
		if ($this->organisationService->hasAccessToOrganisation($uuid) === false) {
			return self::errorAnswer(error: 'Access denied to this organisation', status: Http::STATUS_FORBIDDEN);
		}

		if ($this->organisationService->isOrganisationAdmin($uuid) === true) {
			return null;
		}

		return $this->memberRefusal(organisation: $this->organisationMapper->findByUuid($uuid), data: $data);
	}//end updateRefusal()

	/**
	 * The refusal of a member's request when it changes a special right or an administrator-only field, else null.
	 *
	 * @param object               $organisation Organisation entity.
	 * @param array<string, mixed> $data         The request data.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/specs/organisation-special-rights/spec.md#requirement-only-an-administrator-or-the-owner-changes-special-rights-req-osr-005
	 */
	private function memberRefusal(object $organisation, array $data): ?JSONResponse {
		$keys = $this->changedSpecialRights(organisation: $organisation, data: $data);
		if ($keys !== []) {
			return self::errorAnswer(error: self::specialRightsRefusal(keys: $keys), status: Http::STATUS_FORBIDDEN);
		}

		$fields = $this->changedAdministratorFields(organisation: $organisation, data: $data);
		if ($fields === []) {
			return null;
		}

		return self::errorAnswer(error: self::administratorFieldsRefusal(fields: $fields), status: Http::STATUS_FORBIDDEN);
	}//end memberRefusal()

	/**
	 * The sentence that refuses a member the administrator-only fields named.
	 *
	 * @param string[] $fields The fields the request would change.
	 *
	 * @return string
	 */
	private static function administratorFieldsRefusal(array $fields): string {
		$named = implode(separator: ', ', array: $fields);

		return 'Only an administrator or an administrator of this organisation may change '.$named.'.';
	}//end administratorFieldsRefusal()

	/**
	 * The fields only an administrator or the owner may change that a request would change.
	 *
	 * Quotas, the active state, groups, the parent and the authorization rules stay
	 * administrator-or-owner; the special rights inside the authorization block are
	 * refused on their own, so they are left out of the comparison here.
	 *
	 * @param object               $organisation Organisation entity.
	 * @param array<string, mixed> $data         The request data.
	 *
	 * @return string[] The names of the fields the request would change.
	 *
	 * @spec openspec/specs/organisation-special-rights/spec.md#requirement-only-an-administrator-or-the-owner-changes-special-rights-req-osr-005
	 */
	private function changedAdministratorFields(object $organisation, array $data): array {
		$edited = clone $organisation;
		$this->applyFieldUpdates(organisation: $edited, data: $data);
		$pair = ['before' => $organisation, 'after' => $edited];

		$fields = array_values(
			array_filter(self::ADMINISTRATOR_FIELDS, static fn (string $field): bool => self::fieldDiffers(field: $field, pair: $pair) === true)
		);
		if ($this->parentChanged(organisation: $organisation, data: $data) === true) {
			$fields[] = 'parent';
		}

		return $fields;
	}//end changedAdministratorFields()

	/**
	 * Whether the request moves the organisation under another parent.
	 *
	 * @param object               $organisation Organisation entity.
	 * @param array<string, mixed> $data         The request data.
	 *
	 * @return bool
	 */
	private function parentChanged(object $organisation, array $data): bool {
		return array_key_exists('parent', $data) === true && self::normalisedParent(parent: $data['parent']) !== $organisation->getParent();
	}//end parentChanged()

	/**
	 * Whether a field holds another value on the edited organisation than on the stored one.
	 *
	 * The authorization block is compared without its special rights, which are refused separately.
	 * The comparison is strict: PHP's loose `!=` counts null equal to 0 and any non-empty
	 * string equal to true, so a member could turn an unset quota into 0 or a group name
	 * in a rule into `true` without the refusal seeing a change. The setters have already
	 * cast the request to the stored types, so an edit form that sends the stored values
	 * back compares equal.
	 *
	 * @param string                $field The entity property.
	 * @param array<string, object> $pair  The `before` (stored) and `after` (request applied) organisation.
	 *
	 * @return bool
	 */
	private static function fieldDiffers(string $field, array $pair): bool {
		$getter = 'get'.ucfirst($field);
		$stored = $pair['before']->$getter();
		$edited = $pair['after']->$getter();

		if ($field === 'authorization') {
			$stored = array_diff_key(((array) $stored), array_flip(OrganisationSpecialRightsInterface::ALL));
			$edited = array_diff_key(((array) $edited), array_flip(OrganisationSpecialRightsInterface::ALL));
		}

		return $stored !== $edited;
	}//end fieldDiffers()

	/**
	 * The special rights a request would change on an organisation.
	 *
	 * A right left out of a sent authorization block counts as its default: open
	 * to everyone for the rights in OPEN_BY_DEFAULT, nobody for the others.
	 *
	 * @param object               $organisation Organisation entity.
	 * @param array<string, mixed> $data         The request data.
	 *
	 * @return string[] The keys that would change, in the order of the editor.
	 *
	 * @spec openspec/specs/organisation-special-rights/spec.md#requirement-only-an-administrator-or-the-owner-changes-special-rights-req-osr-005
	 */
	private function changedSpecialRights(object $organisation, array $data): array {
		$sent = ($data['authorization'] ?? null);
		if (is_array($sent) === false) {
			return [];
		}

		$blocks = ['sent' => $sent, 'stored' => $organisation->getAuthorization()];

		return array_values(
			array_filter(
				OrganisationSpecialRightsInterface::ALL,
				static fn (string $right): bool => self::holdersDiffer(right: $right, blocks: $blocks) === true
			)
		);
	}//end changedSpecialRights()

	/**
	 * Whether the sent holders of a right differ from the stored ones.
	 *
	 * A right left out counts as its default: everyone for the rights in OPEN_BY_DEFAULT, nobody for the others.
	 *
	 * @param string                           $right  The special right.
	 * @param array{sent: array, stored: array} $blocks The sent and the stored authorization block.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/organisation-special-rights/spec.md#requirement-only-an-administrator-or-the-owner-changes-special-rights-req-osr-005
	 */
	private static function holdersDiffer(string $right, array $blocks): bool {
		$default = [];
		if (in_array(needle: $right, haystack: OrganisationSpecialRightsInterface::OPEN_BY_DEFAULT, strict: true) === true) {
			$default = [OrganisationSpecialRightsInterface::EVERYONE];
		}

		$sent = self::sortedHolders(value: ($blocks['sent'][$right] ?? $default));

		return $sent !== self::sortedHolders(value: ($blocks['stored'][$right] ?? $default));
	}//end holdersDiffer()

	/**
	 * The sentence that refuses a member the special rights named.
	 *
	 * @param string[] $keys The rights the request would change.
	 *
	 * @return string
	 */
	private static function specialRightsRefusal(array $keys): string {
		$named = implode(separator: ', ', array: $keys);

		return 'Only an administrator or an administrator of this organisation may change '.$named.'. Members can read them.';
	}//end specialRightsRefusal()

	/**
	 * The holders of a right as a sorted list of strings, so a reordering is no change.
	 *
	 * @param mixed $value The stored or sent holders.
	 *
	 * @return string[]
	 */
	private static function sortedHolders(mixed $value): array {
		$list = [];
		if (is_array($value) === true) {
			$list = $value;
		}

		$holders = array_values(array_unique(array_map(callback: self::holderName(...), array: $list)));
		sort($holders);

		return $holders;
	}//end sortedHolders()

	/**
	 * One holder of a right as a string; a value that is not a scalar is compared by its JSON.
	 *
	 * @param mixed $holder The holder entry.
	 *
	 * @return string
	 */
	private static function holderName(mixed $holder): string {
		if (is_scalar($holder) === true) {
			return (string) $holder;
		}

		return (string) json_encode($holder);
	}//end holderName()

	/**
	 * Apply every field of an update request to the organisation.
	 *
	 * @param object               $organisation Organisation entity.
	 * @param array<string, mixed> $data         Request data.
	 *
	 * @return void
	 */
	private function applyFieldUpdates(object $organisation, array $data): void {
		$this->handleNameAndSlugUpdate(organisation: $organisation, data: $data);
		$this->handleDescriptionUpdate(organisation: $organisation, data: $data);
		$this->handleSlugUpdate(organisation: $organisation, data: $data);
		$this->handleActiveFieldUpdate(organisation: $organisation, data: $data);
		$this->applySimpleFieldUpdates(organisation: $organisation, data: $data);
		$this->applyIdentityFieldUpdates(organisation: $organisation, data: $data);
		$this->applyArrayFieldUpdates(organisation: $organisation, data: $data);
	}//end applyFieldUpdates()

	/**
	 * Put the edit of an organisation's name, description and slug on the lifecycle trail.
	 *
	 * @param object               $organisation The saved organisation.
	 * @param array<string, mixed> $before       Its audited details before the update.
	 *
	 * @return void
	 */
	private function recordDetailsChange(object $organisation, array $before): void {
		$this->lifecycleAuditor?->recordUpdate(
			organisation: $organisation,
			edit: new AuditedOrganisationEdit(before: $before, after: $this->auditedDetailsOf(organisation: $organisation))
		);
	}//end recordDetailsChange()

	/**
	 * Put a change of who may grant record access on the trail, whoever made it.
	 *
	 * Who holds the right to decide who reads a record is the one change of an update that
	 * must be on the trail; an unchanged list records nothing.
	 *
	 * @param string             $uuid   Organisation UUID.
	 * @param SpecialRightChange $change The list before and after the update.
	 *
	 * @return void
	 */
	private function recordGrantManageChange(string $uuid, SpecialRightChange $change): void {
		if ($change->after === $change->before) {
			return;
		}

		$this->grantAuditor?->recordSpecialRight(organisationUuid: $uuid, change: $change);
	}//end recordGrantManageChange()

	/**
	 * An organisation as anyone may see it in a search: without its users and owner.
	 *
	 * @param Organisation $org The organisation.
	 *
	 * @return array<string, mixed>
	 */
	private static function publicOrganisationData(Organisation $org): array {
		$data = $org->jsonSerialize();
		unset($data['users'], $data['owner']);

		return $data;
	}//end publicOrganisationData()

	/**
	 * Whether the nested quota block carries a storable value under this key.
	 *
	 * @param array<string, mixed> $quota The nested quota block.
	 * @param string               $key   The nested key.
	 *
	 * @return bool
	 */
	private static function hasQuotaValue(array $quota, string $key): bool {
		return array_key_exists($key, $quota) === true && self::isQuotaValue(value: $quota[$key]);
	}//end hasQuotaValue()

	/**
	 * Whether a nested quota value may be stored: null or numeric.
	 *
	 * @param mixed $value The value from the request.
	 *
	 * @return bool
	 */
	private static function isQuotaValue(mixed $value): bool {
		return $value === null || is_numeric($value) === true;
	}//end isQuotaValue()

	/**
	 * The stored limit of a nested quota value: 0, empty or null is unlimited (null).
	 *
	 * @param mixed $value A null or numeric value.
	 *
	 * @return int|null
	 */
	private static function quotaLimit(mixed $value): ?int {
		if ($value === null || (int) $value <= 0) {
			return null;
		}

		return (int) $value;
	}//end quotaLimit()

	/**
	 * How many organisations are in each lifecycle status; no status counts as active.
	 *
	 * @param array<Organisation> $organisations The organisations.
	 *
	 * @return array<string, int>
	 */
	private static function statusBreakdown(array $organisations): array {
		$statusCounts = array_fill_keys(self::LIFECYCLE_STATUSES, 0);
		foreach ($organisations as $org) {
			$status = $org->getStatus() ?? 'active';
			if (isset($statusCounts[$status]) === true) {
				$statusCounts[$status]++;
			}
		}

		return $statusCounts;
	}//end statusBreakdown()
}//end class
