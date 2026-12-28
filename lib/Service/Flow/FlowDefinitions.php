<?php
/**
 * FlowDefinitions: the flow engine's port for installing and maintaining flow definitions.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowDefinitionsInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * Installs, changes, publishes and removes flow definitions for the areas above Processes.
 *
 * Composes the flow table, FlowService (the organisation-scoped read and the
 * delete with its trigger rows), FlowVersionService and FlowNewOwnership (who
 * a newly installed flow belongs to).
 *
 * @spec openspec/specs/example-sets/spec.md
 */
class FlowDefinitions implements FlowDefinitionsInterface {

	/**
	 * The declared fields a definition may set, by the setter that sets each.
	 */
	private const SETTERS = [
		'name'            => 'setName',
		'description'     => 'setDescription',
		'trigger'         => 'setTrigger',
		'triggerRegister' => 'setTriggerRegister',
		'triggerSchema'   => 'setTriggerSchema',
		'cron'            => 'setCron',
		'executionMode'   => 'setExecutionMode',
		'nodes'           => 'setNodes',
		'edges'           => 'setEdges',
		'annotations'     => 'setAnnotations',
		'limits'          => 'setLimits',
		'applicationSlug' => 'setApplicationSlug',
		'enabled'         => 'setEnabled',
	];

	/**
	 * Constructor.
	 *
	 * @param FlowMapperInterface    $mapper   Stores the flows.
	 * @param FlowServiceInterface   $flows    Reads a flow as the caller's organisation may, deletes one with its triggers.
	 * @param FlowDefinitionVersions $versions Publishes a flow's head and reads its published version.
	 * @param FlowNewOwnership       $owners   Who a newly installed flow belongs to.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FlowMapperInterface $mapper,
		private readonly FlowServiceInterface $flows,
		private readonly FlowDefinitionVersions $versions,
		private readonly FlowNewOwnership $owners,
	) {
	}//end __construct()

	/**
	 * The flow as the caller's organisation may read it, with its published version.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[\Override]
	public function find(string $uuid): ?array {
		try {
			$flow = $this->flows->find(uuid: $uuid);
		} catch (Throwable) {
			return null;
		}

		return $flow->jsonSerialize() + ['publishedVersion' => $this->versions->published->findPublished(flowUuid: $uuid)?->getVersion()];
	}//end find()

	/**
	 * Store a new, disabled flow.
	 *
	 * @param array<string, mixed> $definition The declared fields, optional `uuid` and `byCaller`.
	 * @param string               $owner      The app the flow belongs to.
	 *
	 * @return string The flow uuid.
	 *
	 * @throws DoesNotExistException When `byCaller` is set and the caller has no owner or organisation.
	 * @throws FlowNodeRightRefused  When `byCaller` is set and the caller may not author one of its steps.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	#[\Override]
	public function install(array $definition, string $owner): string {
		$flow = new Flow();
		$flow->setUuid((string) ($definition['uuid'] ?? Uuid::v4()->toRfc4122()));
		$flow->setApp($owner);
		self::declare(flow: $flow, definition: $definition);
		$flow->setEnabled(false);
		$byCaller = (($definition['byCaller'] ?? false) === true);
		if ($byCaller === true) {
			// A flow the caller brings in is stored only when the caller may author every step of it, as on every
			// other flow save, and before the caller's ownership is read.
			$this->flows->assertCallerMayAuthor(document: ['nodes' => $flow->getNodes(), 'edges' => $flow->getEdges()]);
		}

		$this->stampOwnership(flow: $flow, byCaller: $byCaller);

		return (string) $this->mapper->insert($flow)->getUuid();
	}//end install()

	/**
	 * Give a new flow its owner, its organisation and its timestamps.
	 *
	 * @param Flow $flow     The new flow.
	 * @param bool $byCaller Whether the calling user installs it, rather than the app.
	 *
	 * @return void
	 */
	private function stampOwnership(Flow $flow, bool $byCaller): void {
		['owner' => $person, 'organisation' => $organisation] = $this->owners->of(byCaller: $byCaller);
		$flow->setOwner($person);
		$flow->setOrganisation($organisation);
		$flow->setCreated(new DateTime());
		$flow->setUpdated(new DateTime());
	}//end stampOwnership()

	/**
	 * Change a flow's declared fields; nothing is written when nothing changes.
	 *
	 * @param string               $uuid       The flow uuid.
	 * @param array<string, mixed> $definition The declared fields to set.
	 *
	 * @return bool Whether anything changed.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	#[\Override]
	public function update(string $uuid, array $definition): bool {
		$flow   = $this->mapper->findByUuid($uuid);
		$before = json_encode($flow->jsonSerialize());
		self::declare(flow: $flow, definition: $definition);
		if (json_encode($flow->jsonSerialize()) === $before) {
			return false;
		}

		$flow->setUpdated(new DateTime());
		$this->mapper->update($flow);

		return true;
	}//end update()

	/**
	 * Publish a flow's head.
	 *
	 * @param string $uuid          The flow uuid.
	 * @param bool   $shippedUpdate Whether it goes out as the next version of a published flow.
	 *
	 * @return int|null The version number published, null when a shipped update had none to follow.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	#[\Override]
	public function publish(string $uuid, bool $shippedUpdate): ?int {
		$flow = $this->mapper->findByUuid($uuid);
		if ($shippedUpdate === true) {
			return $this->versions->service->publishShippedUpdate(flow: $flow)?->getVersion();
		}

		return $this->versions->service->publish(flow: $flow)->getVersion();
	}//end publish()

	/**
	 * Whether a flow with this uuid is stored, read unscoped.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	#[\Override]
	public function isStored(string $uuid): bool {
		try {
			$this->mapper->findByUuid($uuid);
		} catch (DoesNotExistException) {
			return false;
		}

		return true;
	}//end isStored()

	/**
	 * Delete a flow with its trigger rows.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return bool True when the flow is gone, false when the delete failed.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	#[\Override]
	public function remove(string $uuid): bool {
		try {
			$this->flows->deleteStored(flow: $this->mapper->findByUuid($uuid));
		} catch (DoesNotExistException) {
			return true;
		} catch (Throwable) {
			return false;
		}

		return true;
	}//end remove()

	/**
	 * Set the declared fields a definition holds.
	 *
	 * @param Flow                 $flow       The flow.
	 * @param array<string, mixed> $definition The declared fields.
	 *
	 * @return void
	 */
	private static function declare(Flow $flow, array $definition): void {
		foreach (array_intersect_key(self::SETTERS, $definition) as $field => $setter) {
			$flow->$setter($definition[$field]);
		}
	}//end declare()
}//end class
