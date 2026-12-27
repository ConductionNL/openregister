<?php

/**
 * Flows as a shareable configuration type.
 *
 * This is the reframed #2065 "integration network": a flow is not a special kind
 * of shareable thing, it is one type among many that plug into the fleet's one
 * federated-config seam. A flow is a row in the one native flow store, so
 * serialising it is stripping the instance-specific fields and keeping its
 * portable shape (name, trigger, nodes, edges, cron); installing it is writing
 * that back into the store.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config\Types
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config\Types;

use OCA\OpenRegister\Kernel\Contracts\Processes\FlowDefinitionsInterface;
use OCA\OpenRegister\Service\Config\IShareableConfigType;
use Symfony\Component\Uid\Uuid;

/**
 * Serialises and installs flows through the federated-config engine.
 */
class FlowShareableConfigType implements IShareableConfigType, FlowShareableConfigTypeInterface {

	/**
	 * The portable fields a flow carries when shared (never id/uuid/owner/org).
	 *
	 * @var array<int, string>
	 */
	private const PORTABLE_FIELDS = [
		'name',
		'description',
		'enabled',
		'trigger',
		'triggerRegister',
		'triggerSchema',
		'cron',
		'nodes',
		'edges',
		'limits',
	];

	/**
	 * Constructor.
	 *
	 * The mapper is the WRITE side (install), which runs the flows this
	 * instance is importing. The READ side goes through `FlowService`, because
	 * `FlowMapper::findByUuid()` applies no organisation scoping — the engine
	 * needs that (a queue worker has no session), a request does not.
	 *
	 * @param FlowDefinitionsInterface $definitions The Processes flow definitions: reads a flow the CALLER is allowed
	 *                                              to see, and installs one owned by the caller.
	 */
	public function __construct(
		private readonly FlowDefinitionsInterface $definitions,
	) {

	}//end __construct()

	/**
	 * The type id.
	 *
	 * @return string The id.
	 */
	#[\Override]
	public function getId(): string {
		return 'openregister.flows';
	}//end getId()

	/**
	 * The display name.
	 *
	 * @return string The name.
	 */
	#[\Override]
	public function getDisplayName(): string {
		return 'Flows';
	}//end getDisplayName()

	/**
	 * The discovery topic.
	 *
	 * @return string The topic.
	 */
	#[\Override]
	public function getTopic(): string {
		return 'openregister-flow';
	}//end getTopic()

	/**
	 * Package the selected flows into a portable bundle.
	 *
	 * `$selection` is `{flowIds: [uuid, ...]}`. Each flow is reduced to its
	 * portable fields — no id, uuid, owner or organisation.
	 *
	 * Resolution goes through `FlowService::find()`, which refuses a flow that
	 * is not the caller's with the same "no such flow" as one that does not
	 * exist. This used to call `FlowMapper::findByUuid()` directly, so a caller
	 * who named another organisation's flow uuid got that flow's full
	 * definition — nodes, edges, cron and all — in the bundle.
	 *
	 * @param array $selection `{flowIds: [...]}`.
	 *
	 * @return array `{type, version, flows: [...]}`.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[\Override]
	public function serialise(array $selection): array {
		$flows = [];
		foreach ((array)($selection['flowIds'] ?? []) as $flowId) {
			// The read is scoped to the caller, as a flow read is; one the caller cannot see is skipped.
			$flow = $this->definitions->find(uuid: (string)$flowId);
			if ($flow === null) {
				continue;
			}

			$flows[] = $this->portable(data: $flow);
		}

		return [
			'type' => $this->getId(),
			'version' => '1.0',
			'flows' => $flows,
		];

	}//end serialise()

	/**
	 * Install the flows in a bundle into this instance's flow store.
	 *
	 * @param array $bundle A bundle produced by this type.
	 *
	 * @return array `{installed: [uuid, ...]}`.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[\Override]
	public function deserialise(array $bundle): array {
		$installed = [];
		foreach ((array)($bundle['flows'] ?? []) as $incoming) {
			if (is_array($incoming) === false) {
				continue;
			}

			// An imported flow lands DISABLED, whatever the bundle said, so a bundle can never arrive and start
			// executing against the receiving tenant's data before a local person switches it on. It is owned by the
			// installer and their active organisation, never by nobody (FlowMapper scopes every read by organisation,
			// so an ownerless row could never be seen again), and a step that needs a right (send-email) is installed
			// only by someone who holds it: FlowDefinitionsInterface::install with `byCaller` does all three.
			$definition  = $this->importedDefinition(portable: $this->portable(data: $incoming));
			$installed[] = $this->definitions->install(definition: $definition, owner: 'openregister');
		}

		return ['installed' => $installed];
	}//end deserialise()

	/**
	 * The definition an incoming flow is installed as: a fresh uuid, its portable parts, installed by the caller.
	 *
	 * @param array<string, mixed> $portable The flow's portable parts.
	 *
	 * @return array<string, mixed>
	 */
	private function importedDefinition(array $portable): array {
		return [
			'uuid'            => $this->newUuid(),
			'name'            => (string)($portable['name'] ?? 'Imported flow'),
			'description'     => ($portable['description'] ?? null),
			'trigger'         => ($portable['trigger'] ?? null),
			'triggerRegister' => ($portable['triggerRegister'] ?? null),
			'triggerSchema'   => ($portable['triggerSchema'] ?? null),
			'cron'            => ($portable['cron'] ?? null),
			'nodes'           => (array)($portable['nodes'] ?? []),
			'edges'           => (array)($portable['edges'] ?? []),
			'limits'          => (array)($portable['limits'] ?? []),
			'byCaller'        => true,
		];
	}//end importedDefinition()

	/**
	 * Mint a v4 uuid for an imported flow.
	 *
	 * An imported flow gets a FRESH id rather than the sender's: two instances
	 * that both installed the same bundle would otherwise hold flows with the
	 * same id, and a sub-flow reference or a run row would become ambiguous the
	 * moment those instances ever exchanged anything again.
	 *
	 * @return string The uuid.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	private function newUuid(): string {
		return Uuid::v4()->toRfc4122();
	}//end newUuid()

	/**
	 * Keep only the portable fields of a flow.
	 *
	 * @param array $data The flow's stored data.
	 *
	 * @return array The portable subset.
	 */
	private function portable(array $data): array {
		$out = [];
		foreach (self::PORTABLE_FIELDS as $field) {
			if (array_key_exists($field, $data) === true) {
				$out[$field] = $data[$field];
			}
		}

		return $out;
	}//end portable()
}//end class
