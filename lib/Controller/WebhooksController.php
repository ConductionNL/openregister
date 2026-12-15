<?php

/**
 * OpenRegister Webhooks Controller
 *
 * Controller for handling webhook management operations.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 * @spec openspec/specs/event-driven-architecture/spec.md
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use DateTime;
use GuzzleHttp\Exception\GuzzleException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Controller\Support\RequestListPage;
use OCA\OpenRegister\Controller\Support\WebhookOwnership;
use OCA\OpenRegister\Controller\Trait\HandlesExceptionsTrait;
use OCA\OpenRegister\Controller\Support\WebhooksControllerServices;
use OCA\OpenRegister\Controller\Support\WebhookLogQuery;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Event\AppWebhookEvents;
use OCA\OpenRegister\Db\WebhookLog;
use OCA\OpenRegister\Db\WebhookLogMapperInterface;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Service\Outbound\OutboundAllowlist;
use OCA\OpenRegister\Service\WebhookEvent;
use OCA\OpenRegister\Service\WebhookDelivery;
use OCA\OpenRegister\Service\WebhookService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * WebhooksController handles webhook management operations
 *
 * @category Controller
 * @package  OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The classes over the limit are the
 *   unsaved Webhook entity the mapping preview builds from the dialog's fields and
 *   the WebhookLog a retry reads its payload from.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */
class WebhooksController extends Controller {
	use HandlesExceptionsTrait;

	/**
	 * Per action on one webhook: the error line it logs and the error it answers with when it fails.
	 *
	 * @var array<string, array{string, string}>
	 */
	private const FAILURES = [
		'show' => ['Error retrieving webhook', 'Failed to retrieve webhook'],
		'destroy' => ['Error deleting webhook', 'Failed to delete webhook'],
		'logs' => ['Error retrieving webhook logs', 'Failed to retrieve webhook logs'],
		'logStats' => ['Error retrieving webhook log statistics', 'Failed to retrieve webhook log statistics'],
		'index' => ['Error listing webhooks', 'Failed to list webhooks'],
		'ownedIndex' => ['Error listing owned webhooks', 'Failed to list webhooks'],
	];

	/**
	 * The webhook event types a subscription can name, with their display metadata.
	 *
	 * @var list<array{class: string, name: string, description: string, category: string, type: string, properties: list<string>}>
	 */
	private const EVENT_CATALOGUE = [
		// Object events - Before events (ing).
		[
			'class' => 'OCA\OpenRegister\Event\ObjectCreatingEvent',
			'name' => 'Object Creating',
			'description' => 'Triggered before an object is created',
			'category' => 'Object',
			'type' => 'before',
			'properties' => ['object'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\ObjectUpdatingEvent',
			'name' => 'Object Updating',
			'description' => 'Triggered before an object is updated',
			'category' => 'Object',
			'type' => 'before',
			'properties' => ['newObject', 'oldObject'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\ObjectDeletingEvent',
			'name' => 'Object Deleting',
			'description' => 'Triggered before an object is deleted',
			'category' => 'Object',
			'type' => 'before',
			'properties' => ['object'],
		],
		// Object events - After events (ed).
		[
			'class' => 'OCA\OpenRegister\Event\ObjectCreatedEvent',
			'name' => 'Object Created',
			'description' => 'Triggered after an object is created',
			'category' => 'Object',
			'type' => 'after',
			'properties' => ['object'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\ObjectUpdatedEvent',
			'name' => 'Object Updated',
			'description' => 'Triggered after an object is updated',
			'category' => 'Object',
			'type' => 'after',
			'properties' => ['newObject', 'oldObject'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\ObjectDeletedEvent',
			'name' => 'Object Deleted',
			'description' => 'Triggered after an object is deleted',
			'category' => 'Object',
			'type' => 'after',
			'properties' => ['object'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\ObjectLockedEvent',
			'name' => 'Object Locked',
			'description' => 'Triggered when an object is locked',
			'category' => 'Object',
			'type' => 'after',
			'properties' => ['object'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\ObjectUnlockedEvent',
			'name' => 'Object Unlocked',
			'description' => 'Triggered when an object is unlocked',
			'category' => 'Object',
			'type' => 'after',
			'properties' => ['object'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\ObjectRevertedEvent',
			'name' => 'Object Reverted',
			'description' => 'Triggered when an object is reverted',
			'category' => 'Object',
			'type' => 'after',
			'properties' => ['object', 'revertPoint'],
		],

		// Register events.
		[
			'class' => 'OCA\OpenRegister\Event\RegisterCreatedEvent',
			'name' => 'Register Created',
			'description' => 'Triggered after a register is created',
			'category' => 'Register',
			'type' => 'after',
			'properties' => ['register'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\RegisterUpdatedEvent',
			'name' => 'Register Updated',
			'description' => 'Triggered after a register is updated',
			'category' => 'Register',
			'type' => 'after',
			'properties' => ['newRegister', 'oldRegister'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\RegisterDeletedEvent',
			'name' => 'Register Deleted',
			'description' => 'Triggered after a register is deleted',
			'category' => 'Register',
			'type' => 'after',
			'properties' => ['register'],
		],

		// Schema events.
		[
			'class' => 'OCA\OpenRegister\Event\SchemaCreatedEvent',
			'name' => 'Schema Created',
			'description' => 'Triggered after a schema is created',
			'category' => 'Schema',
			'type' => 'after',
			'properties' => ['schema'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\SchemaUpdatedEvent',
			'name' => 'Schema Updated',
			'description' => 'Triggered after a schema is updated',
			'category' => 'Schema',
			'type' => 'after',
			'properties' => ['newSchema', 'oldSchema'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\SchemaDeletedEvent',
			'name' => 'Schema Deleted',
			'description' => 'Triggered after a schema is deleted',
			'category' => 'Schema',
			'type' => 'after',
			'properties' => ['schema'],
		],

		// Application events.
		[
			'class' => 'OCA\OpenRegister\Event\ApplicationCreatedEvent',
			'name' => 'Application Created',
			'description' => 'Triggered after an application is created',
			'category' => 'Application',
			'type' => 'after',
			'properties' => ['application'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\ApplicationUpdatedEvent',
			'name' => 'Application Updated',
			'description' => 'Triggered after an application is updated',
			'category' => 'Application',
			'type' => 'after',
			'properties' => ['newApplication', 'oldApplication'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\ApplicationDeletedEvent',
			'name' => 'Application Deleted',
			'description' => 'Triggered after an application is deleted',
			'category' => 'Application',
			'type' => 'after',
			'properties' => ['application'],
		],

		// Agent events.
		[
			'class' => 'OCA\OpenRegister\Event\AgentCreatedEvent',
			'name' => 'Agent Created',
			'description' => 'Triggered after an agent is created',
			'category' => 'Agent',
			'type' => 'after',
			'properties' => ['agent'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\AgentUpdatedEvent',
			'name' => 'Agent Updated',
			'description' => 'Triggered after an agent is updated',
			'category' => 'Agent',
			'type' => 'after',
			'properties' => ['newAgent', 'oldAgent'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\AgentDeletedEvent',
			'name' => 'Agent Deleted',
			'description' => 'Triggered after an agent is deleted',
			'category' => 'Agent',
			'type' => 'after',
			'properties' => ['agent'],
		],

		// Source events.
		[
			'class' => 'OCA\OpenRegister\Event\SourceCreatedEvent',
			'name' => 'Source Created',
			'description' => 'Triggered after a source is created',
			'category' => 'Source',
			'type' => 'after',
			'properties' => ['source'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\SourceUpdatedEvent',
			'name' => 'Source Updated',
			'description' => 'Triggered after a source is updated',
			'category' => 'Source',
			'type' => 'after',
			'properties' => ['newSource', 'oldSource'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\SourceDeletedEvent',
			'name' => 'Source Deleted',
			'description' => 'Triggered after a source is deleted',
			'category' => 'Source',
			'type' => 'after',
			'properties' => ['source'],
		],

		// Configuration events.
		[
			'class' => 'OCA\OpenRegister\Event\ConfigurationCreatedEvent',
			'name' => 'Configuration Created',
			'description' => 'Triggered after a configuration is created',
			'category' => 'Configuration',
			'type' => 'after',
			'properties' => ['configuration'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\ConfigurationUpdatedEvent',
			'name' => 'Configuration Updated',
			'description' => 'Triggered after a configuration is updated',
			'category' => 'Configuration',
			'type' => 'after',
			'properties' => ['newConfiguration', 'oldConfiguration'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\ConfigurationDeletedEvent',
			'name' => 'Configuration Deleted',
			'description' => 'Triggered after a configuration is deleted',
			'category' => 'Configuration',
			'type' => 'after',
			'properties' => ['configuration'],
		],

		// View events.
		[
			'class' => 'OCA\OpenRegister\Event\ViewCreatedEvent',
			'name' => 'View Created',
			'description' => 'Triggered after a view is created',
			'category' => 'View',
			'type' => 'after',
			'properties' => ['view'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\ViewUpdatedEvent',
			'name' => 'View Updated',
			'description' => 'Triggered after a view is updated',
			'category' => 'View',
			'type' => 'after',
			'properties' => ['newView', 'oldView'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\ViewDeletedEvent',
			'name' => 'View Deleted',
			'description' => 'Triggered after a view is deleted',
			'category' => 'View',
			'type' => 'after',
			'properties' => ['view'],
		],

		// Conversation events.
		[
			'class' => 'OCA\OpenRegister\Event\ConversationCreatedEvent',
			'name' => 'Conversation Created',
			'description' => 'Triggered after a conversation is created',
			'category' => 'Conversation',
			'type' => 'after',
			'properties' => ['conversation'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\ConversationUpdatedEvent',
			'name' => 'Conversation Updated',
			'description' => 'Triggered after a conversation is updated',
			'category' => 'Conversation',
			'type' => 'after',
			'properties' => ['newConversation', 'oldConversation'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\ConversationDeletedEvent',
			'name' => 'Conversation Deleted',
			'description' => 'Triggered after a conversation is deleted',
			'category' => 'Conversation',
			'type' => 'after',
			'properties' => ['conversation'],
		],

		// Organisation events.
		[
			'class' => 'OCA\OpenRegister\Event\OrganisationCreatedEvent',
			'name' => 'Organisation Created',
			'description' => 'Triggered after an organisation is created',
			'category' => 'Organisation',
			'type' => 'after',
			'properties' => ['organisation'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\OrganisationUpdatedEvent',
			'name' => 'Organisation Updated',
			'description' => 'Triggered after an organisation is updated',
			'category' => 'Organisation',
			'type' => 'after',
			'properties' => ['newOrganisation', 'oldOrganisation'],
		],
		[
			'class' => 'OCA\OpenRegister\Event\OrganisationDeletedEvent',
			'name' => 'Organisation Deleted',
			'description' => 'Triggered after an organisation is deleted',
			'category' => 'Organisation',
			'type' => 'after',
			'properties' => ['organisation'],
		],
	];

	/**
	 * Webhook mapper
	 *
	 * @var WebhookMapperInterface
	 */
	private WebhookMapperInterface $webhookMapper;

	/**
	 * Webhook service
	 *
	 * @var WebhookService
	 */
	private WebhookService $webhookService;

	/**
	 * Webhook log mapper
	 *
	 * @var WebhookLogMapperInterface
	 */
	private WebhookLogMapperInterface $webhookLogMapper;

	/**
	 * Logger
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * User session for authorization gating on webhook write endpoints.
	 *
	 * @var IUserSession|null
	 */
	private ?IUserSession $userSession;

	/**
	 * Group manager for admin checks on webhook write endpoints.
	 *
	 * @var IGroupManager|null
	 */
	private ?IGroupManager $groupManager;

	/**
	 * The administered outbound allowlist a destination is checked against at save; null checks nothing.
	 *
	 * @var OutboundAllowlist|null
	 */
	private ?OutboundAllowlist $allowlist = null;

	/**
	 * Lets a holder of `webhook.own` manage their own webhooks; null: administrators only.
	 *
	 * @var WebhookOwnership|null
	 */
	private ?WebhookOwnership $ownership = null;

	/**
	 * Constructor
	 *
	 * @param IRequest $request HTTP request
	 * @param WebhooksControllerServices $services The webhooks controller services.
	 */
	public function __construct(
		IRequest $request,
		WebhooksControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->webhookMapper = $services->mappers->webhookMapper;
		$this->webhookLogMapper = $services->mappers->webhookLogMapper;
		$this->webhookService = $services->mappers->webhookService;
		$this->logger = $services->mappers->logger;
		$this->userSession = $services->platform->userSession;
		$this->groupManager = $services->platform->groupManager;
		$this->allowlist = $services->allowlist;
		$this->ownership = $services->ownership;
	}//end __construct()

	/**
	 * Whether the current user is a Nextcloud administrator.
	 *
	 * Used to gate all webhook write endpoints (create, update, destroy, test,
	 * retry). Webhooks are an admin-only feature because they grant the holder
	 * the ability to direct outbound HTTP requests from the server — see C9 in
	 * the wave-3 security triage. The dependencies are constructor-injected as
	 * optional only so existing test scaffolding keeps working; in real DI both
	 * are always available, so the absent-dependency branch fails closed.
	 *
	 * @return bool True if the signed-in user is in the admin group.
	 */
	private function isCurrentUserAdmin(): bool {
		if ($this->userSession === null || $this->groupManager === null) {
			return false;
		}

		$user = $this->userSession->getUser();
		if ($user === null) {
			return false;
		}

		return $this->groupManager->isAdmin($user->getUID());
	}//end isCurrentUserAdmin()

	/**
	 * The 422 a destination outside the administered outbound allowlist is refused with, or null.
	 *
	 * Checked at save, so the person who typed the destination hears it while
	 * they are still there, not a delivery job at night (D-C40-3).
	 *
	 * @param mixed $url The destination as sent.
	 *
	 * @return JSONResponse|null The refusal naming the allowlist, or null when admitted.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-its-own-rate-limit-and-outbound-destinations-are-allowlisted-req-sat-005
	 */
	private function destinationRefused(mixed $url): ?JSONResponse {
		if ($this->allowlist === null) {
			return null;
		}

		$destination = '';
		if (is_string($url) === true) {
			$destination = $url;
		}

		$refusal = $this->allowlist->refusal(url: $destination);
		if ($refusal === null) {
			return null;
		}

		return new JSONResponse(data: ['error' => 'url: ' . $refusal, 'field' => 'url'], statusCode: 422);
	}//end destinationRefused()

	/**
	 * The signed-in user, or null.
	 *
	 * @return IUser|null
	 */
	private function caller(): ?IUser {
		if ($this->userSession === null) {
			return null;
		}

		return $this->userSession->getUser();
	}//end caller()

	/**
	 * Whether the caller holds `webhook.own`; fails closed.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-a-person-with-the-right-may-own-webhook-subscriptions
	 */
	private function callerMayOwn(): bool {
		$user = $this->caller();
		if ($user === null || $this->ownership === null) {
			return false;
		}

		try {
			return $this->ownership->view->holdsTheRight(user: $user);
		} catch (\Throwable $e) {
			$this->logger->warning(message: '[WebhooksController] The action rights could not be read: ' . $e->getMessage());
			return false;
		}
	}//end callerMayOwn()

	/**
	 * Whether the caller may manage this webhook.
	 *
	 * An administrator manages every webhook; anyone else only one they own,
	 * and only while they hold `webhook.own`.
	 *
	 * @param Webhook $webhook The webhook.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-a-person-with-the-right-may-own-webhook-subscriptions
	 */
	private function mayManage(Webhook $webhook): bool {
		if ($this->isCurrentUserAdmin() === true) {
			return true;
		}

		$user  = $this->caller();
		$owner = trim((string)$webhook->getOwner());
		if ($user === null || $owner === '' || $owner !== $user->getUID()) {
			return false;
		}

		return $this->callerMayOwn();
	}//end mayManage()

	/**
	 * Why the caller may not reach this webhook, or null when they may.
	 *
	 * An administrator always may. Anyone without `webhook.own` gets 403, as
	 * before owned webhooks; a holder of the right gets 404 for a webhook
	 * they do not own, so ids cannot be probed.
	 *
	 * @param int $id The webhook id.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-a-person-with-the-right-may-own-webhook-subscriptions
	 */
	private function ownedRefusal(int $id): ?JSONResponse {
		if ($this->isCurrentUserAdmin() === true) {
			return null;
		}

		if ($this->callerMayOwn() === false) {
			return $this->forbiddenResponse();
		}

		return $this->unownedRefusal(id: $id);
	}//end ownedRefusal()

	/**
	 * The 404 for a webhook the caller holding `webhook.own` does not own, or
	 * that does not exist; null when it is theirs.
	 *
	 * @param int $id The webhook id.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-a-person-with-the-right-may-own-webhook-subscriptions
	 */
	private function unownedRefusal(int $id): ?JSONResponse {
		$webhook = $this->webhookOrRefusal(id: $id);
		if ($webhook instanceof JSONResponse) {
			return $webhook;
		}

		if ($this->mayManage(webhook: $webhook) === false) {
			return $this->webhookNotFound();
		}

		return null;
	}//end unownedRefusal()

	/**
	 * The webhook with this id, or the 404 / logged 500 that answers for it.
	 *
	 * @param int $id The webhook id.
	 *
	 * @return Webhook|JSONResponse The webhook, or the refusal.
	 */
	private function webhookOrRefusal(int $id): Webhook|JSONResponse {
		try {
			return $this->webhookMapper->find($id);
		} catch (DoesNotExistException $e) {
			return $this->webhookNotFound();
		} catch (\Exception $e) {
			return $this->loggedFailure(
				logMessage: '[WebhooksController] Error retrieving webhook: ' . $e->getMessage(),
				context: ['id' => $id],
				data: ['error' => 'Failed to retrieve webhook']
			);
		}
	}//end webhookOrRefusal()

	/**
	 * Whether the caller is neither an administrator nor a holder of `webhook.own`.
	 *
	 * @return bool
	 */
	private function mayNotManageAny(): bool {
		return $this->isCurrentUserAdmin() === false && $this->callerMayOwn() === false;
	}//end mayNotManageAny()

	/**
	 * The 422 an owned webhook's subscription is refused with, naming the field.
	 *
	 * @param array{field: string, message: string} $refusal The refusal.
	 *
	 * @return JSONResponse
	 */
	private function ownedWebhookRefused(array $refusal): JSONResponse {
		return new JSONResponse(data: ['error' => $refusal['message'], 'field' => $refusal['field']], statusCode: 422);
	}//end ownedWebhookRefused()

	/**
	 * Build a 403 response for callers without admin rights.
	 *
	 * @return JSONResponse JSON 403 response with a generic error message.
	 */
	private function forbiddenResponse(): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'Administrator privileges are required to manage webhooks',
			],
			statusCode: 403
		);
	}//end forbiddenResponse()

	/**
	 * The 404 answer for a webhook id that does not exist.
	 *
	 * @return JSONResponse The refusal.
	 */
	private function webhookNotFound(): JSONResponse {
		return new JSONResponse(data: ['error' => 'Webhook not found'], statusCode: 404);
	}//end webhookNotFound()

	/**
	 * Log a failed webhook action as an error and answer 500.
	 *
	 * @param string               $logMessage The error line to log.
	 * @param array<string, mixed> $context    The log context after the file and line.
	 * @param array<string, mixed> $data       The 500 response body.
	 *
	 * @return JSONResponse The 500 response.
	 */
	private function loggedFailure(string $logMessage, array $context, array $data): JSONResponse {
		$this->logger->error(message: $logMessage, context: array_merge(['file' => __FILE__, 'line' => __LINE__], $context));

		return new JSONResponse(data: $data, statusCode: 500);
	}//end loggedFailure()

	/**
	 * Log a failed action on one webhook as an error and answer 500, worded per action.
	 *
	 * @param string     $action The action, a key of FAILURES.
	 * @param int        $id     The webhook id.
	 * @param \Exception $e      What went wrong.
	 *
	 * @return JSONResponse The 500 response.
	 */
	private function failedOn(string $action, int $id, \Exception $e): JSONResponse {
		[$logLine, $error] = self::FAILURES[$action];

		return $this->loggedFailure(
			logMessage: '[WebhooksController] ' . $logLine . ': ' . $e->getMessage(),
			context: ['id' => $id, 'trace' => $e->getTraceAsString()],
			data: ['error' => $error]
		);
	}//end failedOn()

	/**
	 * Log a failed listing as an error and answer 500, worded per action.
	 *
	 * @param string     $action The action, a key of FAILURES.
	 * @param \Exception $e      What went wrong.
	 *
	 * @return JSONResponse The 500 response.
	 */
	private function listingFailed(string $action, \Exception $e): JSONResponse {
		[$logLine, $error] = self::FAILURES[$action];

		return $this->loggedFailure(
			logMessage: '[WebhooksController] ' . $logLine . ': ' . $e->getMessage(),
			context: ['trace' => $e->getTraceAsString()],
			data: ['error' => $error]
		);
	}//end listingFailed()

	/**
	 * Log that a webhook was changed, naming it.
	 *
	 * @param string  $message The log line.
	 * @param Webhook $webhook The webhook.
	 *
	 * @return void
	 */
	private function logChanged(string $message, Webhook $webhook): void {
		$this->logger->info(
			message: $message,
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'id' => $webhook->getId(),
				'name' => $webhook->getName(),
			]
		);
	}//end logChanged()

	/**
	 * List all webhooks
	 *
	 * Returns a JSON response containing an array of all webhooks in the system.
	 * Supports pagination, filtering, and extended properties.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @psalm-return JSONResponse<
	 *     200|500,
	 *     array{
	 *         error?: 'Failed to list webhooks',
	 *         results?: array<array<string, mixed>>,
	 *         total?: int<0, max>
	 *     },
	 *     array<never, never>
	 * >
	 *
	 * @SuppressWarnings(PHPMD.NPathComplexity)      Complex request parameter handling for flexible API
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Existing suppression, kept.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): JSONResponse {
		// Webhook config listing is admin-only (matches the write endpoints);
		// a holder of webhook.own lists their own.
		if ($this->isCurrentUserAdmin() === false) {
			if ($this->callerMayOwn() === false) {
				return $this->forbiddenResponse();
			}

			return $this->ownedIndex();
		}

		try {
			return new JSONResponse(data: $this->webhookPage(params: $this->request->getParams()), statusCode: 200);
		} catch (\Exception $e) {
			return $this->listingFailed(action: 'index', e: $e);
		}
	}//end index()

	/**
	 * One page of all webhooks, with the total the filters match.
	 *
	 * @param array<string, mixed> $params The request parameters: paging and `filters`.
	 *
	 * @return array{results: array<int, array>, total: int}
	 */
	private function webhookPage(array $params): array {
		$listPage = new RequestListPage(params: $params);
		$limit    = $listPage->limit();
		$offset   = $listPage->offset();
		$filters  = $params['filters'] ?? [];

		$webhooks = $this->webhookMapper->findAll(
			new ListQuery(limit: ($limit ?? ListQuery::UNBOUNDED), offset: $offset, filters: $filters)
		);
		$total    = count($this->webhookMapper->findAll(ListQuery::unbounded(filters: $filters)));

		return [
			'results' => array_map(static fn ($webhook) => $webhook->jsonSerialize(), $webhooks),
			'total' => $total,
		];
	}//end webhookPage()

	/**
	 * Get a single webhook
	 *
	 * @param int $id Webhook ID
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @psalm-return JSONResponse<
	 *     200,
	 *     \OCA\OpenRegister\Db\Webhook,
	 *     array<never, never>
	 * >|JSONResponse<
	 *     404|500,
	 *     array{error: 'Failed to retrieve webhook'|'Webhook not found'},
	 *     array<never, never>
	 * >
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function show(int $id): JSONResponse {
		// Reading a webhook's config (target URL, org, filters) is admin-only,
		// or the owner's.
		$refusal = $this->ownedRefusal(id: $id);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return new JSONResponse(data: $this->webhookMapper->find($id));
		} catch (DoesNotExistException $e) {
			return $this->webhookNotFound();
		} catch (\Exception $e) {
			return $this->failedOn(action: 'show', id: $id, e: $e);
		}
	}//end show()

	/**
	 * The request's parameters for a new webhook, without what the client may not set.
	 *
	 * Drops internal `_` parameters and `id` (so a new record is created) and
	 * `organisation`, which setOrganisationOnCreate() in the mapper sets from the
	 * active session so the frontend cannot override it.
	 *
	 * @return array<string, mixed> The cleaned parameters.
	 */
	private function newWebhookInput(): array {
		$data = $this->request->getParams();
		foreach (array_keys($data) as $key) {
			if (str_starts_with($key, '_') === true) {
				unset($data[$key]);
			}
		}

		unset($data['id'], $data['organisation']);
		return $data;
	}//end newWebhookInput()

	/**
	 * Create a new webhook
	 *
	 * @return JSONResponse JSON response with created webhook
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	#[NoAdminRequired]
	public function create(): JSONResponse {
		// Webhooks let the holder direct outbound HTTP from the server,
		// so write access is admin-only (wave-3 C10), or a holder of webhook.own
		// creating a webhook of their own.
		if ($this->mayNotManageAny() === true) {
			return $this->forbiddenResponse();
		}

		try {
			return $this->createFromRequest();
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: $this->withFieldNames(label: 'Webhook creation failed'));
		}
	}//end create()

	/**
	 * Create the webhook the request describes, as the administrator's or as the caller's own.
	 *
	 * @return JSONResponse 201 with the webhook, or the refusal.
	 */
	private function createFromRequest(): JSONResponse {
		$data    = $this->newWebhookInput();
		$refused = $this->newWebhookRefusal(data: $data);
		if ($refused !== null) {
			return $refused;
		}

		if ($this->isCurrentUserAdmin() === false) {
			return $this->createOwned(data: $data);
		}

		return $this->createAsAdmin(data: $data);
	}//end createFromRequest()

	/**
	 * Why a new webhook is refused: 400 without a name or URL, or the refused destination; null when it is not.
	 *
	 * @param array<string, mixed> $data The new webhook.
	 *
	 * @return JSONResponse|null
	 */
	private function newWebhookRefusal(array $data): ?JSONResponse {
		if (empty($data['name']) === true || empty($data['url']) === true) {
			return new JSONResponse(data: ['error' => 'Name and URL are required'], statusCode: 400);
		}

		return $this->destinationRefused(url: $data['url']);
	}//end newWebhookRefusal()

	/**
	 * Create a webhook as an administrator, and log it.
	 *
	 * @param array<string, mixed> $data The new webhook.
	 *
	 * @return JSONResponse 201 with the webhook.
	 */
	private function createAsAdmin(array $data): JSONResponse {
		$webhook = $this->webhookMapper->createFromArray($data);

		$this->logger->info(
			message: '[WebhooksController] Webhook created',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'id' => $webhook->getId(),
				'name' => $webhook->getName(),
				'url' => $webhook->getUrl(),
			]
		);

		return new JSONResponse(data: $webhook, statusCode: 201);
	}//end createAsAdmin()

	/**
	 * Update an existing webhook
	 *
	 * @param int $id Webhook ID
	 *
	 * @return JSONResponse JSON response with updated webhook
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	#[NoAdminRequired]
	public function update(int $id): JSONResponse {
		// Webhook reconfiguration is admin-only (wave-3 C10), or the owner's.
		$refusal = $this->ownedRefusal(id: $id);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return $this->updateFromRequest(id: $id);
		} catch (DoesNotExistException $e) {
			return $this->webhookNotFound();
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: $this->withFieldNames(label: 'Webhook update failed'));
		}
	}//end update()

	/**
	 * Apply the request's changes to a webhook.
	 *
	 * @param int $id The webhook id.
	 *
	 * @return JSONResponse The updated webhook, or the refusal.
	 */
	private function updateFromRequest(int $id): JSONResponse {
		$data = $this->updateInput(id: $id);
		if ($data instanceof JSONResponse) {
			return $data;
		}

		$webhook = $this->webhookMapper->updateFromArray(id: $id, data: $data);
		$this->logChanged(message: '[WebhooksController] Webhook updated', webhook: $webhook);

		return new JSONResponse(data: $webhook);
	}//end updateFromRequest()

	/**
	 * The request's update for a webhook, without its id: refused when it points at a refused destination
	 * or, for an owned webhook, at a subscription its owner may not have.
	 *
	 * @param int $id The webhook id.
	 *
	 * @return array<string, mixed>|JSONResponse The data to store, or the refusal.
	 *
	 * @throws DoesNotExistException When the webhook does not exist.
	 */
	private function updateInput(int $id): array|JSONResponse {
		$data = $this->request->getParams();
		unset($data['id']);

		if (array_key_exists('url', $data) === true) {
			$refused = $this->destinationRefused(url: $data['url']);
			if ($refused !== null) {
				return $refused;
			}
		}

		return $this->ownedUpdate(id: $id, data: $data);
	}//end updateInput()

	/**
	 * Delete a webhook
	 *
	 * @param int $id Webhook ID
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @psalm-return JSONResponse<
	 *     204,
	 *     null,
	 *     array<never, never>
	 * >|JSONResponse<
	 *     404|500,
	 *     array{error: 'Failed to delete webhook'|'Webhook not found'},
	 *     array<never, never>
	 * >
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	#[NoAdminRequired]
	public function destroy(int $id): JSONResponse {
		// Webhook deletion is admin-only (wave-3 C10), or the owner's.
		$refusal = $this->ownedRefusal(id: $id);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$this->deleteWebhook(id: $id);

			return new JSONResponse(data: null, statusCode: 204);
		} catch (DoesNotExistException $e) {
			return $this->webhookNotFound();
		} catch (\Exception $e) {
			return $this->failedOn(action: 'destroy', id: $id, e: $e);
		}
	}//end destroy()

	/**
	 * Delete a webhook and log it.
	 *
	 * @param int $id The webhook id.
	 *
	 * @return void
	 *
	 * @throws DoesNotExistException When the webhook does not exist.
	 */
	private function deleteWebhook(int $id): void {
		$webhook = $this->webhookMapper->find($id);
		$this->webhookMapper->delete($webhook);
		$this->logChanged(message: '[WebhooksController] Webhook deleted', webhook: $webhook);
	}//end deleteWebhook()

	/**
	 * Preview the payload a webhook would send, with the mapping the dialog holds
	 *
	 * Body: the webhook fields as the dialog holds them (`mapping`,
	 * `configuration`), `event` (an event class, default object created) and
	 * `payload` (default a sample created object). Nothing is saved or sent.
	 *
	 * @return JSONResponse `{payload, mapped, event}`
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	#[NoAdminRequired]
	public function preview(): JSONResponse {
		// A mapping can read any field of the event, so the preview is as
		// privileged as editing the webhook.
		if ($this->isCurrentUserAdmin() === false) {
			return $this->forbiddenResponse();
		}

		$data = $this->request->getParams();
		$eventName = (string)($data['event'] ?? 'OCA\OpenRegister\Event\ObjectCreatedEvent');
		$payload = $data['payload'] ?? null;
		if (is_array($payload) === false) {
			$payload = $this->samplePayload();
		}

		$webhook = self::draftWebhook(data: $data);
		$preview = $this->webhookService->previewPayload(webhook: $webhook, event: new WebhookEvent(name: $eventName, payload: $payload));

		return new JSONResponse(data: $preview + ['event' => $eventName]);
	}//end preview()

	/**
	 * An unsaved webhook carrying the mapping and configuration a preview asks about.
	 *
	 * @param array<string, mixed> $data The request parameters.
	 *
	 * @return Webhook The draft.
	 */
	private static function draftWebhook(array $data): Webhook {
		$webhook = new Webhook();
		$webhook->hydrate(
			[
				'mapping' => ($data['mapping'] ?? null),
				'configuration' => ($data['configuration'] ?? []),
			]
		);

		return $webhook;
	}//end draftWebhook()

	/**
	 * A created object, in the shape the webhook listener hands a delivery
	 *
	 * @return array
	 */
	private function samplePayload(): array {
		$uuid = '00000000-0000-4000-8000-000000000000';

		return [
			'objectType' => 'object',
			'action' => 'create',
			'object' => ['id' => $uuid, 'title' => 'Sample object'],
			'objectUuid' => $uuid,
			'register' => null,
			'schema' => null,
			'timestamp' => date('c'),
		];
	}//end samplePayload()

	/**
	 * Test a webhook by sending a test payload
	 *
	 * @param int $id Webhook ID
	 *
	 * @return JSONResponse JSON response with test result
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	#[NoAdminRequired]
	public function test(int $id): JSONResponse {
		// The /test endpoint actually fires an outbound HTTP request to the
		// configured URL, so it triggers the same SSRF surface as a normal
		// delivery. Gate it identically to the other write endpoints
		// (wave-3 C10). An owner may test their own; delivery refuses private
		// targets for an owned webhook.
		$refusal = $this->ownedRefusal(id: $id);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return $this->testDelivery(id: $id);
		} catch (DoesNotExistException $e) {
			return $this->webhookNotFound();
		} catch (GuzzleException $e) {
			return $this->testFailed(id: $id, e: $e);
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Webhook test failed');
		}//end try
	}//end test()

	/**
	 * Send the test payload to a webhook and answer with the outcome.
	 *
	 * @param int $id The webhook id.
	 *
	 * @return JSONResponse 200 on success, or the failure with what the latest log says.
	 */
	private function testDelivery(int $id): JSONResponse {
		$success = $this->deliverTestPayload(webhook: $this->webhookMapper->find($id));

		return $this->testOutcome(webhookId: $id, success: $success);
	}//end testDelivery()

	/**
	 * Log a test delivery the HTTP client refused and answer 500 with its message.
	 *
	 * @param int             $id The webhook id.
	 * @param GuzzleException $e  What went wrong.
	 *
	 * @return JSONResponse The 500 response.
	 */
	private function testFailed(int $id, GuzzleException $e): JSONResponse {
		return $this->loggedFailure(
			logMessage: '[WebhooksController] Error testing webhook: ' . $e->getMessage(),
			context: ['id' => $id, 'trace' => $e->getTraceAsString()],
			data: ['success' => false, 'message' => 'Test webhook delivery failed: ' . $e->getMessage()]
		);
	}//end testFailed()

	/**
	 * The response to a test delivery: success, or the failed-delivery response.
	 *
	 * @param int  $webhookId The webhook id.
	 * @param bool $success   Whether the test payload was delivered.
	 *
	 * @return JSONResponse
	 */
	private function testOutcome(int $webhookId, bool $success): JSONResponse {
		if ($success === true) {
			return new JSONResponse(data: ['success' => true, 'message' => 'Test webhook delivered successfully']);
		}

		return $this->failedDeliveryResponse(webhookId: $webhookId, message: 'Test webhook delivery failed');
	}//end testOutcome()

	/**
	 * Deliver the test payload to a webhook.
	 *
	 * @param Webhook $webhook The webhook.
	 *
	 * @return bool Whether it was delivered.
	 *
	 * @throws GuzzleException When the transport fails.
	 */
	private function deliverTestPayload(Webhook $webhook): bool {
		$testPayload = [
			'test' => true,
			'message' => 'This is a test webhook from OpenRegister',
			'timestamp' => date('c'),
		];

		return $this->webhookService->deliverWebhook(
			new WebhookDelivery(webhook: $webhook, event: new WebhookEvent(name: 'OCA\OpenRegister\Event\TestEvent', payload: $testPayload), attempt: 1)
		);
	}//end deliverTestPayload()

	/**
	 * List available events with metadata
	 *
	 * @return JSONResponse JSON response with available events
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt No per-object resource: returns the catalogue of available webhook event-type definitions
	 *   (the built-in ones plus those the installed apps declare); no tenant data.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 * @spec openspec/specs/app-declared-webhook-events/spec.md#requirement-the-event-catalogue-lists-declared-events
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function events(): JSONResponse {
		// Built-in events first, then the events other apps declared.
		$events = array_merge(self::EVENT_CATALOGUE, AppWebhookEvents::catalogue());

		return new JSONResponse(
			data: [
				'events' => $events,
				'total' => count($events),
			]
		);
	}//end events()

	/**
	 * Get logs for a specific webhook
	 *
	 * @param int $id Webhook ID
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @psalm-return JSONResponse<
	 *     200|404|500,
	 *     array{
	 *         error?: 'Failed to retrieve webhook logs'|'Webhook not found',
	 *         results?: list<\OCA\OpenRegister\Db\WebhookLog>,
	 *         total?: int<0, max>
	 *     },
	 *     array<never, never>
	 * >
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function logs(int $id): JSONResponse {
		// Delivery logs carry unmasked request/response bodies — admin-only,
		// or the owner's for their own webhook.
		$refusal = $this->ownedRefusal(id: $id);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$logs = $this->logsOf(id: $id);

			return new JSONResponse(data: ['results' => $logs, 'total' => count($logs)], statusCode: 200);
		} catch (DoesNotExistException $e) {
			return $this->webhookNotFound();
		} catch (\Exception $e) {
			return $this->failedOn(action: 'logs', id: $id, e: $e);
		}
	}//end logs()

	/**
	 * The page of a webhook's delivery logs the request asks for.
	 *
	 * @param int $id The webhook id.
	 *
	 * @return array<WebhookLog> The logs.
	 *
	 * @throws DoesNotExistException When the webhook does not exist.
	 */
	private function logsOf(int $id): array {
		// Validate webhook exists by attempting to find it.
		$this->webhookMapper->find($id);

		$limit  = (int)($this->request->getParam('limit') ?? 50);
		$offset = (int)($this->request->getParam('offset') ?? 0);

		return $this->webhookLogMapper->findByWebhook(webhookId: $id, page: new ListQuery(limit: $limit, offset: $offset));
	}//end logsOf()

	/**
	 * Get statistics for a specific webhook
	 *
	 * @param int $id Webhook ID
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @psalm-return JSONResponse<200|404|500,
	 *     array{error?: 'Failed to retrieve webhook log statistics'|
	 *     'Webhook not found', total?: int, successful?: int, failed?: int,
	 *     pendingRetries?: int<0, max>}, array<never, never>>
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function logStats(int $id): JSONResponse {
		// Delivery-log statistics are admin-only, or the owner's.
		$refusal = $this->ownedRefusal(id: $id);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return new JSONResponse(data: $this->statsOf(id: $id));
		} catch (DoesNotExistException $e) {
			return $this->webhookNotFound();
		} catch (\Exception $e) {
			return $this->failedOn(action: 'logStats', id: $id, e: $e);
		}
	}//end logStats()

	/**
	 * A webhook's delivery statistics, with the retries still pending.
	 *
	 * @param int $id The webhook id.
	 *
	 * @return array<string, mixed> The statistics.
	 *
	 * @throws DoesNotExistException When the webhook does not exist.
	 */
	private function statsOf(int $id): array {
		// Validate webhook exists by attempting to find it.
		$this->webhookMapper->find($id);
		$stats = $this->webhookLogMapper->getStatistics($id);
		$stats['pendingRetries'] = $this->pendingRetries(id: $id);

		return $stats;
	}//end statsOf()

	/**
	 * How many failed deliveries wait for a retry; an owner counts only their own webhook's.
	 *
	 * @param int $id The webhook id.
	 *
	 * @return int The count.
	 */
	private function pendingRetries(int $id): int {
		$pendingLogs = $this->webhookLogMapper->findFailedForRetry(new DateTime());
		if ($this->isCurrentUserAdmin() === false) {
			$pendingLogs = array_filter($pendingLogs, fn ($log) => $log->getWebhook() === $id);
		}

		return count($pendingLogs);
	}//end pendingRetries()

	/**
	 * Get all webhook logs with optional filtering
	 *
	 * @return JSONResponse JSON response with webhook logs
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Existing suppression, kept.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function allLogs(): JSONResponse {
		// Instance-wide delivery logs are admin-only; an owner reads their own webhooks' logs.
		if ($this->mayNotManageAny() === true) {
			return $this->forbiddenResponse();
		}

		try {
			if ($this->isCurrentUserAdmin() === false) {
				return $this->ownedLogs(query: $this->readLogQuery());
			}

			return new JSONResponse(data: $this->logPage(query: $this->readLogQuery()), statusCode: 200);
		} catch (\Exception $e) {
			return $this->logsFailed(e: $e);
		}
	}//end allLogs()

	/**
	 * Read the webhook, page and outcome filters of a log listing.
	 *
	 * A webhook id of null, '' or '0' lists every webhook; an outcome other
	 * than 'true', '1', 'false' or '0' lists both outcomes.
	 *
	 * @return WebhookLogQuery The query.
	 */
	private function readLogQuery(): WebhookLogQuery {
		$query     = new WebhookLogQuery();
		$webhookId = $this->request->getParam('webhook_id');
		if (in_array($webhookId, [null, '', '0'], true) === false) {
			$query->webhookId = (int)$webhookId;
		}

		$query->limit  = (int)($this->request->getParam('limit') ?? 50);
		$query->offset = (int)($this->request->getParam('offset') ?? 0);
		$success       = $this->request->getParam('success');
		if (in_array($success, ['true', '1', 'false', '0'], true) === true) {
			$query->success = $success === 'true' || $success === '1';
		}

		return $query;
	}//end readLogQuery()

	/**
	 * The caller's own webhooks, paged as index() pages.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-a-person-with-the-right-may-own-webhook-subscriptions
	 */
	private function ownedIndex(): JSONResponse {
		try {
			return new JSONResponse(data: $this->ownedPage(), statusCode: 200);
		} catch (\Exception $e) {
			return $this->listingFailed(action: 'ownedIndex', e: $e);
		}
	}//end ownedIndex()

	/**
	 * The page of the caller's own webhooks the request asks for.
	 *
	 * @return array{results: list<mixed>, total: int} The page and the number owned.
	 */
	private function ownedPage(): array {
		$listPage = new RequestListPage(params: $this->request->getParams());
		$owned    = $this->webhookMapper->findOwnedBy(uid: (string)$this->caller()?->getUID());
		$page     = array_slice($owned, ($listPage->offset() ?? 0), $listPage->limit());

		return [
			'results' => array_map(fn ($webhook) => $webhook->jsonSerialize(), $page),
			'total' => count($owned),
		];
	}//end ownedPage()

	/**
	 * Create a webhook owned by the caller, after its subscription is checked.
	 *
	 * The owner is the caller, whatever the body says; the organisation is the
	 * active one, set by the mapper.
	 *
	 * @param array<string, mixed> $data The webhook, without internal keys, id or organisation.
	 *
	 * @return JSONResponse 201, or 422 naming the refused field.
	 *
	 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-is-limited-to-object-events-in-one-scope
	 */
	private function createOwned(array $data): JSONResponse {
		$uid = (string)$this->caller()?->getUID();
		unset($data['owner']);
		if ($this->ownership === null || $uid === '') {
			return $this->forbiddenResponse();
		}

		$checked = $this->ownership->validator->check(data: $data, owner: $uid, creating: true);
		if ($checked['refusal'] !== null) {
			return $this->ownedWebhookRefused(refusal: $checked['refusal']);
		}

		$webhook = $this->webhookMapper->createOwnedFromArray(data: $checked['data'], owner: $uid);
		$this->logOwnedCreated(webhook: $webhook, owner: $uid);

		return new JSONResponse(data: $webhook, statusCode: 201);
	}//end createOwned()

	/**
	 * Log that an owned webhook was created, naming it and its owner.
	 *
	 * @param Webhook $webhook The webhook.
	 * @param string  $owner   Its owner.
	 *
	 * @return void
	 */
	private function logOwnedCreated(Webhook $webhook, string $owner): void {
		$this->logger->info(
			message: '[WebhooksController] Owned webhook created',
			context: ['file' => __FILE__, 'line' => __LINE__, 'id' => $webhook->getId(), 'owner' => $owner]
		);
	}//end logOwnedCreated()

	/**
	 * The update data for an owned webhook, checked; for any other webhook as given.
	 *
	 * The owner and organisation never change through an update. The
	 * subscription the webhook will have after the update is checked as the
	 * owner's, whoever edits it.
	 *
	 * @param int                  $id   The webhook id.
	 * @param array<string, mixed> $data The update.
	 *
	 * @return array<string, mixed>|JSONResponse The data to store, or the 422 refusing it.
	 *
	 * @throws DoesNotExistException When the webhook does not exist.
	 *
	 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-is-limited-to-object-events-in-one-scope
	 */
	private function ownedUpdate(int $id, array $data): array|JSONResponse {
		if ($this->isCurrentUserAdmin() === false) {
			unset($data['organisation']);
		}

		unset($data['owner']);
		if ($this->ownership === null) {
			return $data;
		}

		$webhook = $this->webhookMapper->find($id);
		if (trim((string)$webhook->getOwner()) === '') {
			return $data;
		}

		return $this->checkedOwnedUpdate(webhook: $webhook, data: $data);
	}//end ownedUpdate()

	/**
	 * Check an owned webhook's subscription as it would be after the update, and keep the
	 * filters the check settled on.
	 *
	 * @param Webhook              $webhook The owned webhook.
	 * @param array<string, mixed> $data    The update.
	 *
	 * @return array<string, mixed>|JSONResponse The update, or the 422 refusal.
	 */
	private function checkedOwnedUpdate(Webhook $webhook, array $data): array|JSONResponse {
		$after   = [
			'events' => ($data['events'] ?? $webhook->getEventsArray()),
			'filters' => ($data['filters'] ?? $webhook->getFiltersArray()),
			'configuration' => ($data['configuration'] ?? $webhook->getConfigurationArray()),
		];
		$owner   = trim((string)$webhook->getOwner());
		$checked = $this->ownership->validator->check(data: $after, owner: $owner, creating: false);
		if ($checked['refusal'] !== null) {
			return $this->ownedWebhookRefused(refusal: $checked['refusal']);
		}

		$data['filters'] = $checked['data']['filters'];

		return $data;
	}//end checkedOwnedUpdate()

	/**
	 * The delivery logs of the caller's own webhooks, newest first.
	 *
	 * @param WebhookLogQuery $query The paging, webhook and outcome filters.
	 *
	 * @return JSONResponse 404 for a webhook id the caller does not own.
	 *
	 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-a-person-with-the-right-may-own-webhook-subscriptions
	 */
	private function ownedLogs(WebhookLogQuery $query): JSONResponse {
		$ownedIds = $this->ownedIds();
		if ($query->webhookId !== null) {
			return $this->ownedWebhookLogs(query: $query, ownedIds: $ownedIds);
		}

		$logs = $this->newestFirstLogs(webhookIds: $ownedIds);
		if ($query->success !== null) {
			$logs = $this->withOutcome(logs: $logs, success: $query->success);
		}

		return new JSONResponse(
			data: ['results' => array_slice($logs, $query->offset, $query->limit), 'total' => count($logs)],
			statusCode: 200
		);
	}//end ownedLogs()

	/**
	 * The ids of the caller's own webhooks.
	 *
	 * @return list<int> The ids.
	 */
	private function ownedIds(): array {
		return array_map(
			fn ($webhook) => (int)$webhook->getId(),
			$this->webhookMapper->findOwnedBy(uid: (string)$this->caller()?->getUID())
		);
	}//end ownedIds()

	/**
	 * The logs of the one webhook the query names, which must be among the caller's own.
	 *
	 * @param WebhookLogQuery $query    The log query, naming a webhook.
	 * @param list<int>       $ownedIds The caller's own webhooks.
	 *
	 * @return JSONResponse The page, or 404.
	 */
	private function ownedWebhookLogs(WebhookLogQuery $query, array $ownedIds): JSONResponse {
		if (in_array($query->webhookId, $ownedIds, true) === false) {
			return $this->webhookNotFound();
		}

		return new JSONResponse(data: $this->logPage(query: $query), statusCode: 200);
	}//end ownedWebhookLogs()

	/**
	 * Every delivery log of these webhooks, newest first.
	 *
	 * @param list<int> $webhookIds The webhooks.
	 *
	 * @return array<WebhookLog> The logs.
	 */
	private function newestFirstLogs(array $webhookIds): array {
		$logs = [];
		foreach ($webhookIds as $webhookId) {
			$logs = array_merge($logs, $this->webhookLogMapper->findByWebhook(webhookId: $webhookId, page: ListQuery::unbounded()));
		}

		usort($logs, fn ($left, $right) => (int)$right->getId() <=> (int)$left->getId());

		return $logs;
	}//end newestFirstLogs()

	/**
	 * One page of delivery logs and the total the filters match.
	 *
	 * @param WebhookLogQuery $query The query.
	 *
	 * @return array{results: array, total: int} The page.
	 *
	 * @spec openspec/changes/archive/2026-12-05-log-lists-count-in-the-database/tasks.md#task-1.2
	 */
	private function logPage(WebhookLogQuery $query): array {
		$page = $this->unfilteredLogPage(query: $query);
		if ($query->success !== null) {
			$page = [
				'results' => $this->withOutcome(logs: $page['results'], success: $query->success),
				'total' => $this->outcomeTotal(query: $query),
			];
		}

		return $page;
	}//end logPage()

	/**
	 * One page of logs, of the named webhook or of all, before the outcome filter.
	 *
	 * @param WebhookLogQuery $query The log query.
	 *
	 * @return array{results: array<\OCP\AppFramework\Db\Entity>, total: int} The page and the total.
	 */
	private function unfilteredLogPage(WebhookLogQuery $query): array {
		if ($query->webhookId !== null) {
			return [
				'results' => $this->webhookLogMapper->findByWebhook(
					webhookId: $query->webhookId,
					page: new ListQuery(limit: $query->limit, offset: $query->offset)
				),
				'total' => $this->webhookLogMapper->countByWebhook(webhookId: $query->webhookId),
			];
		}

		return [
			'results' => $this->webhookLogMapper->findAll(limit: $query->limit, offset: $query->offset),
			'total' => $this->webhookLogMapper->countAll(),
		];
	}//end unfilteredLogPage()

	/**
	 * The number of logs, of every webhook or the query's one, with the query's outcome.
	 *
	 * @param WebhookLogQuery $query The query; its outcome is set.
	 *
	 * @return int The total.
	 */
	private function outcomeTotal(WebhookLogQuery $query): int {
		$total = count($this->withOutcome(logs: $this->webhookLogMapper->findAll(limit: null, offset: null), success: $query->success));
		if ($query->webhookId !== null) {
			$all   = $this->webhookLogMapper->findByWebhook(webhookId: $query->webhookId, page: ListQuery::unbounded());
			$total = count($this->withOutcome(logs: $all, success: $query->success));
		}

		return $total;
	}//end outcomeTotal()

	/**
	 * The logs with the given outcome, re-indexed.
	 *
	 * @param array $logs    The logs.
	 * @param bool  $success The outcome.
	 *
	 * @return array The matching logs.
	 */
	private function withOutcome(array $logs, bool $success): array {
		return array_values(array_filter($logs, fn ($log) => $log->getSuccess() === $success));
	}//end withOutcome()

	/**
	 * A log label naming the request's field names, never their values.
	 *
	 * A failed create or update logs which fields were sent so the failure can
	 * be diagnosed, without writing a signing secret or URL into the log.
	 *
	 * @param string $label The log label.
	 *
	 * @return string The label followed by the sent field names.
	 *
	 * @spec openspec/changes/apphost-settings-plane/specs/apphost-settings-plane/spec.md#requirement-exception-to-http-translation-consumable
	 */
	private function withFieldNames(string $label): string {
		return $label . ' (fields: ' . implode(', ', array_keys($this->request->getParams())) . ')';
	}//end withFieldNames()

	/**
	 * Answer a failed log listing.
	 *
	 * A typed failure keeps its status and message; anything else answers a
	 * generic 500 and the message goes to the server log only.
	 *
	 * @param \Exception $e The failure.
	 *
	 * @return JSONResponse The translated error response.
	 *
	 * @spec openspec/changes/apphost-settings-plane/specs/apphost-settings-plane/spec.md#requirement-exception-to-http-translation-consumable
	 */
	private function logsFailed(\Exception $e): JSONResponse {
		return $this->handleApiException(e: $e, context: 'Webhook log listing failed');
	}//end logsFailed()

	/**
	 * Retry a failed webhook delivery
	 *
	 * @param int $logId Log entry ID
	 *
	 * @return JSONResponse JSON response with retry result
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	#[NoAdminRequired]
	public function retry(int $logId): JSONResponse {
		// The retry() endpoint re-fires an outbound webhook delivery, so it
		// shares the outbound-HTTP surface of test(). Admin-only (wave-3 C10),
		// or the owner of the log's webhook.
		$isAdmin = $this->isCurrentUserAdmin();
		if ($isAdmin === false && $this->callerMayOwn() === false) {
			return $this->forbiddenResponse();
		}

		try {
			return $this->retryLog(logId: $logId, isAdmin: $isAdmin);
		} catch (DoesNotExistException $e) {
			return $this->retryLogMissing(logId: $logId, e: $e);
		} catch (\Exception $e) {
			return $this->retryFailed(logId: $logId, e: $e);
		}
	}//end retry()

	/**
	 * Log a failed retry as an error and answer 500.
	 *
	 * @param int        $logId The log id.
	 * @param \Exception $e     What went wrong.
	 *
	 * @return JSONResponse The 500 response.
	 */
	private function retryFailed(int $logId, \Exception $e): JSONResponse {
		return $this->loggedFailure(
			logMessage: '[WebhooksController] Error retrying webhook: ' . $e->getMessage(),
			context: ['log_id' => $logId, 'trace' => $e->getTraceAsString()],
			data: ['error' => 'Failed to retry webhook']
		);
	}//end retryFailed()

	/**
	 * Log a retry of a log that does not exist and answer 404.
	 *
	 * @param int                   $logId The log id.
	 * @param DoesNotExistException $e     The lookup failure.
	 *
	 * @return JSONResponse The 404 response.
	 */
	private function retryLogMissing(int $logId, DoesNotExistException $e): JSONResponse {
		$this->logger->error(
			message: '[WebhooksController] Webhook log not found for retry: ' . $e->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'log_id' => $logId, 'trace' => $e->getTraceAsString()]
		);

		return new JSONResponse(data: ['error' => 'Webhook log not found'], statusCode: 404);
	}//end retryLogMissing()

	/**
	 * Retry the delivery a failed log entry records.
	 *
	 * The log entity's property is named `webhook`, so its id is read with getWebhook().
	 *
	 * @param int  $logId   Log entry ID
	 * @param bool $isAdmin Whether the caller is an administrator.
	 *
	 * @return JSONResponse The retry result, or 400 for a successful delivery
	 *
	 * @throws DoesNotExistException When no log entry has this id; retry() answers 404.
	 * @throws \Exception When reading or redelivering the log fails; retry() answers 500.
	 */
	private function retryLog(int $logId, bool $isAdmin): JSONResponse {
		$log = $this->webhookLogMapper->find($logId);
		if ($isAdmin === false
			&& $this->mayManage(webhook: $this->webhookMapper->find($log->getWebhook())) === false
		) {
			// Checked before the log's outcome is told, so another person's logs cannot be probed.
			return new JSONResponse(data: ['error' => 'Webhook log not found'], statusCode: 404);
		}

		if ($log->getSuccess() === true) {
			return new JSONResponse(data: ['error' => 'Cannot retry a successful webhook delivery'], statusCode: 400);
		}

		$webhook = $this->webhookMapper->find($log->getWebhook());
		return $this->redeliver(log: $log, webhook: $webhook);
	}//end retryLog()

	/**
	 * Deliver a logged payload again, as the next attempt; the original event data when the payload wraps it.
	 *
	 * @param WebhookLog $log     The failed delivery's log entry.
	 * @param Webhook    $webhook The webhook it was delivered to.
	 *
	 * @return JSONResponse The retry result, or 400 when the log holds no payload
	 */
	private function redeliver(WebhookLog $log, Webhook $webhook): JSONResponse {
		$payload = $this->retryPayload(log: $log);
		if (empty($payload) === true) {
			return new JSONResponse(data: ['error' => 'No payload available for retry'], statusCode: 400);
		}

		$success = $this->webhookService->deliverWebhook(
			new WebhookDelivery(webhook: $webhook, event: self::retryEvent(log: $log, payload: $payload), attempt: $log->getAttempt() + 1)
		);
		if ($success === true) {
			return new JSONResponse(data: ['success' => true, 'message' => 'Webhook retry delivered successfully']);
		}

		return $this->failedDeliveryResponse(webhookId: $webhook->getId(), message: 'Webhook retry delivery failed');
	}//end redeliver()

	/**
	 * The logged event, to deliver again.
	 *
	 * @param WebhookLog   $log     The failed delivery's log.
	 * @param array<mixed> $payload The payload the log carried.
	 *
	 * @return WebhookEvent The event.
	 */
	private static function retryEvent(WebhookLog $log, array $payload): WebhookEvent {
		return new WebhookEvent(name: $log->getEventClass(), payload: $payload['data'] ?? $payload);
	}//end retryEvent()

	/**
	 * The payload a failed delivery is retried with: the logged request body, else the stored payload.
	 *
	 * @param WebhookLog $log The failed delivery's log entry.
	 *
	 * @return array<mixed> The payload; empty when the log holds none.
	 */
	private function retryPayload(WebhookLog $log): array {
		if ($log->getRequestBody() !== null) {
			$decoded = json_decode($log->getRequestBody(), true);
			if (is_array($decoded) === true) {
				return $decoded;
			}

			return [];
		}

		if ($log->getPayload() !== null) {
			return $log->getPayloadArray();
		}

		return [];
	}//end retryPayload()

	/**
	 * The 500 response for a delivery that failed, with the error the webhook's newest log entry recorded.
	 *
	 * @param int    $webhookId The webhook that was delivered.
	 * @param string $message   The message when the log entry records none.
	 *
	 * @return JSONResponse The error response.
	 */
	private function failedDeliveryResponse(int $webhookId, string $message): JSONResponse {
		$latestLogs = $this->webhookLogMapper->findByWebhook(webhookId: $webhookId, page: new ListQuery(limit: 1, offset: 0));
		$responseData = [
			'success' => false,
			'message' => $message,
		];

		if (empty($latestLogs) === false) {
			$responseData = self::withLatestLog(responseData: $responseData, latestLog: $latestLogs[0]);
		}

		return new JSONResponse(
			data: $responseData,
			statusCode: 500
		);
	}//end failedDeliveryResponse()

	/**
	 * The failure answer, told what the latest delivery log says went wrong.
	 *
	 * @param array<string, mixed> $responseData The answer so far.
	 * @param WebhookLog           $latestLog    The webhook's latest delivery log.
	 *
	 * @return array<string, mixed> The answer.
	 */
	private static function withLatestLog(array $responseData, WebhookLog $latestLog): array {
		if ($latestLog->getErrorMessage() !== null) {
			$responseData['message'] = $latestLog->getErrorMessage();
		}

		if ($latestLog->getStatusCode() !== null) {
			$responseData['error_details'] = [
				'status_code' => $latestLog->getStatusCode(),
				'response_body' => $latestLog->getResponseBody(),
			];
		}

		return $responseData;
	}//end withLatestLog()
}//end class
