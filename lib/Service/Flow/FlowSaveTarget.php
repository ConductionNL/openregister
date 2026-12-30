<?php

/**
 * FlowSaveTarget
 *
 * The entity side of one flow save for {@see FlowSave}: load the caller's
 * flow (refusing one they may not edit) or create a new one owned by the
 * caller and their organisation, apply the editable fields, settle the slug,
 * validate the triggers and templates, and insert or update the row.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\Flow;
use OCP\AppFramework\Db\DoesNotExistException;
use Throwable;

/**
 * Loads or creates, validates and writes the flow entity of one save.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
final class FlowSaveTarget {
	/**
	 * The app id a flow is attributed to when the caller names none.
	 *
	 * @var string
	 */
	private const DEFAULT_APP = 'openregister';

	/**
	 * Constructor.
	 *
	 * @param FlowDefinitionStore $definitions The flow table.
	 * @param FlowServicePlatform $platform    The acting user, the log and the lazy service lookup.
	 * @param FlowServiceInterface $flows       Finds a flow in the caller's scope and checks who may edit it.
	 */
	public function __construct(
		private readonly FlowDefinitionStore $definitions,
		private readonly FlowServicePlatform $platform,
		private readonly FlowServiceInterface $flows,
	) {
	}//end __construct()

	/**
	 * The flow a save() will write to: a fresh one, or the caller's existing one.
	 *
	 * `owner` and `organisation` are stamped from the server here and are not in
	 * `applyEditableFields`'s allowlist, so a create cannot claim another user's
	 * identity by putting `owner` in the payload.
	 *
	 * @param array<string, mixed> $data The incoming fields.
	 * @param string|null $uuid The flow uuid, or null to create.
	 *
	 * @return Flow The flow to apply fields to.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function flowToSave(array $data, ?string $uuid): Flow {
		if (($uuid ?? '') !== '') {
			// Goes through find(), so an update to a flow the caller cannot see
			// is refused with the same "no such flow" as a missing one; one they
			// can see through a share is refused as not theirs.
			$flow = $this->flows->find(uuid: $uuid);
			$this->flows->assertEditable(flow: $flow);

			return $flow;
		}

		return $this->newFlowFor(
			app: (string)($data['app'] ?? self::DEFAULT_APP),
			uuid: $this->identity()->requestedUuid(data: $data)
		);
	}//end flowToSave()

	/**
	 * Copy the client-editable fields onto a flow (see FlowEditableFields: the allowlist is the security boundary).
	 *
	 * @param Flow                 $flow The flow to mutate.
	 * @param array<string, mixed> $data The incoming fields.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function applyEditableFields(Flow $flow, array $data): void {
		(new FlowEditableFields(actingUser: fn (): ?string => $this->caller()->actingUser()))->apply(flow: $flow, data: $data);
	}//end applyEditableFields()

	/**
	 * Insert a new flow, or update the existing one.
	 *
	 * Extracted from `save()` so the create/update branch is expressed as two
	 * returns rather than an if/else — the `ElseExpression` rule is on in
	 * phpmd.xml, and the alternatives were worse: assigning in both arms of an
	 * `if`/`if` leaves `$stored` possibly-undefined for Psalm and PHPStan, and a
	 * ternary trips the `Inline IF statements are not allowed` sniff in
	 * phpcs.xml. It takes the uuid rather than a boolean so it does not
	 * introduce a `BooleanArgumentFlag` finding in place of the one it removes.
	 *
	 * @param Flow $flow The flow to write.
	 * @param string|null $uuid The flow being updated, or null/empty to create.
	 *
	 * @return Flow The stored flow, as the mapper returned it.
	 */
	public function persistFlow(Flow $flow, ?string $uuid): Flow {
		if (($uuid ?? '') === '') {
			return $this->definitions->mapper->insert($flow);
		}

		return $this->definitions->mapper->update($flow);
	}//end persistFlow()

	/**
	 * Settle the flow's slug: keep a requested one, derive one otherwise.
	 *
	 * @param Flow                 $flow The flow, changed in place.
	 * @param array<string, mixed> $data The payload; a non-empty `slug` is a requested one.
	 *
	 * @return void
	 */
	public function settleSlug(Flow $flow, array $data): void {
		$this->identity()->settleSlug(flow: $flow, requested: (trim((string)($data['slug'] ?? '')) !== ''));
	}//end settleSlug()

	/**
	 * The webhook address and secret store, or null where the container has none
	 * (several tests build this service by hand). Without it a webhook node gets
	 * no address, so it cannot be called: it fails closed.
	 *
	 * @return FlowWebhookSecrets|null
	 */
	public function webhookSecrets(): ?FlowWebhookSecrets {
		try {
			$secrets = $this->platform->container->get(FlowWebhookSecrets::class);
		} catch (Throwable $e) {
			return null;
		}

		if ($secrets instanceof FlowWebhookSecrets) {
			return $secrets;
		}

		return null;
	}//end webhookSecrets()

	/**
	 * Who is asking, and which flows are theirs.
	 *
	 * Stateless: every answer is read from the session and the flow table at
	 * the moment it is asked, so a fresh reader per question answers the same.
	 *
	 * @return FlowCaller
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function caller(): FlowCaller {
		return new FlowCaller(mapper: $this->definitions->mapper, platform: $this->platform);
	}//end caller()

	/**
	 * The uuid and slug rules of a flow's identity.
	 *
	 * @return FlowIdentity
	 */
	private function identity(): FlowIdentity {
		return new FlowIdentity(mapper: $this->definitions->mapper);
	}//end identity()

	/**
	 * A fresh flow stamped with the caller as owner and their active organisation.
	 *
	 * @param string      $app  The owning app id.
	 * @param string|null $uuid The uuid the create asked for (checked free), or null to mint one.
	 *
	 * @return Flow The new, unsaved flow.
	 *
	 * @throws DoesNotExistException When the caller has no owner or organisation.
	 */
	private function newFlowFor(string $app, ?string $uuid=null): Flow {
		['owner' => $owner, 'organisation' => $organisation] = $this->caller()->ownership();

		// REFUSE rather than stamp nulls. `Flow::belongsTo()` is fail-closed on
		// both sides, so a flow with no organisation belongs to nobody: it does
		// not appear in index(), find() refuses it, and it can never be run or
		// edited again. Accepting the write produced a permanent orphan and
		// reported success — the caller had no way to tell that from a flow
		// that saved. index() and count() already refuse a null organisation;
		// this is the same rule on the write side, where it costs more.
		//
		// It also holds the invariant the run side depends on: a flow is where
		// a scheduled or event-fired run gets its identity from, so a flow
		// without one makes every run it fires unattributable.
		if ($owner === null || $organisation === null) {
			throw new DoesNotExistException(
				'A flow needs a signed-in owner and an active organisation; refusing to create one that belongs to nobody.'
			);
		}

		$flow = new Flow();
		$flow->setUuid(($uuid ?? $this->newUuid()));
		$flow->setCreated(new DateTime());
		$flow->setApp($app);
		$flow->setOwner($owner);
		$flow->setOrganisation($organisation);

		return $flow;
	}//end newFlowFor()

	/**
	 * Mint a v4 uuid.
	 *
	 * @return string The uuid.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function newUuid(): string {
		$data = random_bytes(16);
		$data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
		$data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
	}//end newUuid()
}//end class
