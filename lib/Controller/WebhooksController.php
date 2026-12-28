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

use GuzzleHttp\Exception\GuzzleException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Controller\Support\RequestListPage;
use OCA\OpenRegister\Controller\Support\WebhookActionRef;
use OCA\OpenRegister\Controller\Support\WebhookDesks;
use OCA\OpenRegister\Controller\Support\WebhookRepliesTrait;
use OCA\OpenRegister\Controller\Trait\HandlesExceptionsTrait;
use OCA\OpenRegister\Controller\Support\WebhooksControllerServices;
use OCA\OpenRegister\Controller\Support\WebhookLogQuery;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Event\AppWebhookEvents;
use OCA\OpenRegister\Db\WebhookLog;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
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
	use WebhookRepliesTrait;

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
		[
			'class' => 'OCA\OpenRegister\Event\ObjectCreatedInGeoFenceEvent',
			'name' => 'Object Created In Geo-fence',
			'description' => 'Triggered once per geo-fence of the schema that a new object lies inside',
			'category' => 'Object',
			'type' => 'after',
			'properties' => ['object', 'geoFence'],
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
	 * Logger
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * The collaborators behind the webhook routes.
	 *
	 * @var WebhookDesks
	 */
	private readonly WebhookDesks $desks;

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
		$this->logger = $services->mappers->logger;
		$this->desks = new WebhookDesks(services: $services);
	}//end __construct()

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
		if ($this->desks->access->isCurrentUserAdmin() === false) {
			if ($this->desks->access->callerMayOwn() === false) {
				return self::forbiddenResponse();
			}

			return $this->ownedIndex();
		}

		try {
			return new JSONResponse(data: $this->webhookPage(params: $this->request->getParams()), statusCode: 200);
		} catch (\Exception $e) {
			return $this->desks->failures->listingFailed(action: 'index', e: $e);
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
		$refusal = $this->desks->refusals->ownedRefusal(id: $id);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return new JSONResponse(data: $this->webhookMapper->find($id));
		} catch (DoesNotExistException $e) {
			return self::webhookNotFound();
		} catch (\Exception $e) {
			return $this->desks->failures->failedOn(ref: new WebhookActionRef(action: 'show', id: $id), e: $e);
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
		if ($this->desks->access->mayNotManageAny() === true) {
			return self::forbiddenResponse();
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

		if ($this->desks->access->isCurrentUserAdmin() === false) {
			return $this->desks->owned->createOwned(data: $data);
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

		return $this->desks->refusals->destinationRefused(url: $data['url']);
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
		$refusal = $this->desks->refusals->ownedRefusal(id: $id);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return $this->updateFromRequest(id: $id);
		} catch (DoesNotExistException $e) {
			return self::webhookNotFound();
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
		$this->desks->failures->logChanged(message: '[WebhooksController] Webhook updated', webhook: $webhook);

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
			$refused = $this->desks->refusals->destinationRefused(url: $data['url']);
			if ($refused !== null) {
				return $refused;
			}
		}

		return $this->desks->owned->ownedUpdate(id: $id, data: $data);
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
		$refusal = $this->desks->refusals->ownedRefusal(id: $id);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$this->deleteWebhook(id: $id);

			return new JSONResponse(data: null, statusCode: 204);
		} catch (DoesNotExistException $e) {
			return self::webhookNotFound();
		} catch (\Exception $e) {
			return $this->desks->failures->failedOn(ref: new WebhookActionRef(action: 'destroy', id: $id), e: $e);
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
		$this->desks->failures->logChanged(message: '[WebhooksController] Webhook deleted', webhook: $webhook);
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
		if ($this->desks->access->isCurrentUserAdmin() === false) {
			return self::forbiddenResponse();
		}

		return $this->desks->previews->preview(data: $this->request->getParams());
	}//end preview()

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
		$refusal = $this->desks->refusals->ownedRefusal(id: $id);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return $this->desks->testDelivery->deliver(id: $id);
		} catch (DoesNotExistException $e) {
			return self::webhookNotFound();
		} catch (GuzzleException $e) {
			return $this->desks->testDelivery->failed(id: $id, e: $e);
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Webhook test failed');
		}//end try
	}//end test()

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
		$events = array_merge(self::EVENT_CATALOGUE, (new AppWebhookEvents())->entries());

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
		$refusal = $this->desks->refusals->ownedRefusal(id: $id);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$logs = $this->desks->logViews->logsOf(id: $id, page: $this->requestedPage());

			return new JSONResponse(data: ['results' => $logs, 'total' => count($logs)], statusCode: 200);
		} catch (DoesNotExistException $e) {
			return self::webhookNotFound();
		} catch (\Exception $e) {
			return $this->desks->failures->failedOn(ref: new WebhookActionRef(action: 'logs', id: $id), e: $e);
		}
	}//end logs()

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
	 *     pendingRetries?: int<0, max>}, array{}>
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function logStats(int $id): JSONResponse {
		// Delivery-log statistics are admin-only, or the owner's.
		$refusal = $this->desks->refusals->ownedRefusal(id: $id);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return new JSONResponse(data: $this->desks->logViews->statsOf(id: $id));
		} catch (DoesNotExistException $e) {
			return self::webhookNotFound();
		} catch (\Exception $e) {
			return $this->desks->failures->failedOn(ref: new WebhookActionRef(action: 'logStats', id: $id), e: $e);
		}
	}//end logStats()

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
		if ($this->desks->access->mayNotManageAny() === true) {
			return self::forbiddenResponse();
		}

		try {
			if ($this->desks->access->isCurrentUserAdmin() === false) {
				return $this->desks->logViews->ownedLogs(query: $this->readLogQuery());
			}

			return new JSONResponse(data: $this->desks->logViews->logPage(query: $this->readLogQuery()), statusCode: 200);
		} catch (\Exception $e) {
			return $this->logsFailed(e: $e);
		}
	}//end allLogs()

	/**
	 * The page of delivery logs the request asks for.
	 *
	 * @return ListQuery The limit (default 50) and offset (default 0).
	 */
	private function requestedPage(): ListQuery {
		return new ListQuery(limit: (int)($this->request->getParam('limit') ?? 50), offset: (int)($this->request->getParam('offset') ?? 0));
	}//end requestedPage()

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
			return new JSONResponse(data: $this->desks->owned->ownedPage(params: $this->request->getParams()), statusCode: 200);
		} catch (\Exception $e) {
			return $this->desks->failures->listingFailed(action: 'ownedIndex', e: $e);
		}
	}//end ownedIndex()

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
	 * @spec openspec/specs/apphost-settings-plane/spec.md#requirement-exception-to-http-translation-consumable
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
	 * @spec openspec/specs/apphost-settings-plane/spec.md#requirement-exception-to-http-translation-consumable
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
		return $this->desks->retries->retry(logId: $logId);
	}//end retry()

}//end class
