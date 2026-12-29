<?php

/**
 * OpenRegister OwnedWebhookValidator
 *
 * What a webhook owned by a person may be (webhooks-for-owners, D-4).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Webhook
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-is-limited-to-object-events-in-one-scope
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Webhook;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaReadRightInterface;
use OCP\IAppConfig;
use Throwable;

/**
 * Checks the subscription of an owned webhook and names the field it refuses.
 *
 * An owned webhook:
 *
 * - subscribes to a non-empty subset of the object created, updated and
 *   deleted events; an empty list, which means every event for an
 *   administrator's webhook, is refused;
 * - names one register in `filters.register` and one or more schemas in
 *   `filters.schema`, which its owner can read;
 * - sets neither `configuration.interceptRequests` nor
 *   `configuration.allowPrivateTargets`;
 * - is one of at most `webhookOwnerMax` (default 20) webhooks of its owner.
 *
 * Every lookup that fails refuses: a scope that cannot be checked is not
 * accepted.
 *
 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-is-limited-to-object-events-in-one-scope
 */
class OwnedWebhookValidator {

	/**
	 * The app config key holding how many webhooks one person may own.
	 *
	 * @var string
	 */
	public const MAX_KEY = 'webhookOwnerMax';

	/**
	 * How many webhooks one person may own when nothing is configured.
	 *
	 * @var int
	 */
	public const DEFAULT_MAX = 20;

	/**
	 * The checks on the webhook's own fields that need no lookup.
	 *
	 * @var OwnedWebhookFieldRules
	 */
	private readonly OwnedWebhookFieldRules $fields;


	/**
	 * Resolves the register in scope.
	 *
	 * @var RegisterMapperInterface
	 */
	private readonly RegisterMapperInterface $registers;

	/**
	 * Resolves the schemas in scope.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemas;

	/**
	 * Constructor.
	 *
	 * @param RegisterSchemaCatalogInterface $catalog     Resolves the register and the schemas in scope.
	 * @param SchemaReadRightInterface       $permissions The owner's read right on each schema.
	 * @param WebhookMapperInterface         $webhooks    Counts the webhooks the owner has.
	 * @param IAppConfig                     $appConfig   Holds the per-owner cap.
	 *
	 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-is-limited-to-object-events-in-one-scope
	 */
	public function __construct(
		RegisterSchemaCatalogInterface $catalog,
		private readonly SchemaReadRightInterface $permissions,
		private readonly WebhookMapperInterface $webhooks,
		private readonly IAppConfig $appConfig,
	) {
		$this->registers = $catalog->registers();
		$this->schemas   = $catalog->schemas();
		$this->fields    = new OwnedWebhookFieldRules();
	}//end __construct()

	/**
	 * Check an owned webhook's subscription.
	 *
	 * @param array<string, mixed> $data     The webhook as it will be stored: for an update, the stored
	 *                                       webhook with the request's fields over it.
	 * @param string               $owner    The owner's user id.
	 * @param bool                 $creating Whether this is a new webhook, which the cap counts.
	 *
	 * @return array{refusal: array{field: string, message: string}|null, data: array<string, mixed>}
	 *   The first refusal, or null, and the data with its scope normalised to stored ids.
	 *
	 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-is-limited-to-object-events-in-one-scope
	 */
	public function check(array $data, string $owner, bool $creating): array {
		$refusal = $this->fields->eventsRefusal(events: $data['events'] ?? null)
			?? $this->fields->configurationRefusal(configuration: $data['configuration'] ?? null)
			?? $this->capRefusal(owner: $owner, creating: $creating);
		if ($refusal !== null) {
			return ['refusal' => $refusal, 'data' => $data];
		}

		$scope = $this->scope(filters: $data['filters'] ?? null, owner: $owner);
		if (isset($scope['refusal']) === true) {
			return ['refusal' => $scope['refusal'], 'data' => $data];
		}

		$data['filters'] = $scope['filters'];

		return ['refusal' => null, 'data' => $data];
	}//end check()





	/**
	 * The refusal of one webhook more than the owner may have, or null.
	 *
	 * @param string $owner    The owner's user id.
	 * @param bool   $creating Whether a webhook is being added.
	 *
	 * @return array{field: string, message: string}|null
	 */
	private function capRefusal(string $owner, bool $creating): ?array {
		if ($creating === false) {
			return null;
		}

		$max = $this->appConfig->getValueInt('openregister', self::MAX_KEY, self::DEFAULT_MAX);
		try {
			$owned = count($this->webhooks->findOwnedBy(uid: $owner));
		} catch (Throwable) {
			return $this->fields->refusal(field: 'owner', message: 'the webhooks you own could not be counted');
		}

		if ($owned >= $max) {
			return $this->fields->refusal(field: 'owner', message: 'a person may own at most ' . $max . ' webhooks');
		}

		return null;
	}//end capRefusal()

	/**
	 * The scope as stored ids, or the refusal naming the field.
	 *
	 * @param mixed  $filters The `filters` field.
	 * @param string $owner   The owner's user id.
	 *
	 * @return array{filters?: array<string, mixed>, refusal?: array{field: string, message: string}}
	 */
	private function scope(mixed $filters, string $owner): array {
		$filters = $this->fields->decoded(value: $filters);
		$refusal = $this->scopeShapeRefusal(filters: $filters);
		if ($refusal !== null) {
			return ['refusal' => $refusal];
		}

		return $this->resolvedScope(filters: $filters, owner: $owner);
	}//end scope()

	/**
	 * The refusal of a scope that does not name one register and one or more
	 * schemas, or null.
	 *
	 * @param mixed $filters The decoded `filters` field.
	 *
	 * @return array{field: string, message: string}|null
	 */
	private function scopeShapeRefusal(mixed $filters): ?array {
		if (is_array($filters) === false) {
			return $this->fields->refusal(field: 'filters.register', message: 'an owned webhook must name a register');
		}

		if (self::isNamedId(value: $filters['register'] ?? null) === false) {
			return $this->fields->refusal(field: 'filters.register', message: 'an owned webhook must name exactly one register');
		}

		if (self::schemaList(value: $filters['schema'] ?? null) === []) {
			return $this->fields->refusal(field: 'filters.schema', message: 'an owned webhook must name one or more schemas');
		}

		return null;
	}//end scopeShapeRefusal()

	/**
	 * A well-shaped scope as stored ids, or the refusal of a register or schema
	 * that does not exist or that the owner cannot read.
	 *
	 * @param array<string, mixed> $filters The decoded `filters` field.
	 * @param string               $owner   The owner's user id.
	 *
	 * @return array{filters?: array<string, mixed>, refusal?: array{field: string, message: string}}
	 */
	private function resolvedScope(array $filters, string $owner): array {
		try {
			$registerId = (string)$this->registers->find(id: $filters['register'])->getId();
		} catch (Throwable) {
			return ['refusal' => $this->fields->refusal(field: 'filters.register', message: 'the register does not exist or you cannot read it')];
		}

		$schemas   = self::schemaList(value: $filters['schema'] ?? null);
		$schemaIds = $this->readableSchemaIds(schemas: $schemas, scope: ['owner' => $owner, 'register' => $registerId]);
		if ($schemaIds === null) {
			return ['refusal' => $this->fields->refusal(field: 'filters.schema', message: 'a schema does not exist or you cannot read it')];
		}

		$filters['register'] = $registerId;
		$filters['schema']   = $schemaIds;

		return ['filters' => $filters];
	}//end resolvedScope()

	/**
	 * Whether a value names an id: a non-blank string or an integer.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private static function isNamedId(mixed $value): bool {
		if (is_string($value) === false && is_int($value) === false) {
			return false;
		}

		return trim((string)$value) !== '';
	}//end isNamedId()

	/**
	 * The `filters.schema` value as a list: a single id wrapped, a list as given, anything else empty.
	 *
	 * @param mixed $value The `filters.schema` value.
	 *
	 * @return array<int, mixed>
	 */
	private static function schemaList(mixed $value): array {
		if (is_string($value) === true || is_int($value) === true) {
			return [$value];
		}

		if (is_array($value) === false) {
			return [];
		}

		return array_values($value);
	}//end schemaList()

	/**
	 * The schemas' ids, unique and in order, or null when one does not exist or the owner may not read it.
	 *
	 * @param array<int, mixed>                      $schemas The schema ids or slugs.
	 * @param array{owner: string, register: string} $scope   The owner's user id and the register's id.
	 *
	 * @return array<int, string>|null
	 */
	private function readableSchemaIds(array $schemas, array $scope): ?array {
		$schemaIds = [];
		foreach ($schemas as $schema) {
			$schemaId = $this->readableSchemaId(schema: $schema, scope: $scope);
			if ($schemaId === null) {
				return null;
			}

			$schemaIds[] = $schemaId;
		}

		return array_values(array_unique($schemaIds));
	}//end readableSchemaIds()

	/**
	 * The schema's id when it exists and the owner may read it in the register, else null.
	 *
	 * @param mixed                                  $schema The schema id or slug.
	 * @param array{owner: string, register: string} $scope  The owner's user id and the register's id.
	 *
	 * @return string|null
	 */
	private function readableSchemaId(mixed $schema, array $scope): ?string {
		if (self::isNamedId(value: $schema) === false) {
			return null;
		}

		try {
			$entity = $this->schemas->find(id: $schema);
			$may    = $this->permissions->mayRead(schema: $entity, userId: $scope['owner'], register: $scope['register']);
		} catch (Throwable) {
			return null;
		}

		if ($may !== true) {
			return null;
		}

		return (string)$entity->getId();
	}//end readableSchemaId()


}//end class
