<?php

/**
 * Builds the stored flow for a declared flow.
 *
 * Declared flows arrive inert (disabled, ownerless) and owned by a tenant.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Builds and fills the flow entity for a declaration in `x-openregister-flows`.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
class DeclaredFlowFactory {
	/**
	 * The warning logged when no organisation can be resolved for a declared flow, before the error.
	 *
	 * @var string
	 */
	private const NO_ORGANISATION = '[SchemaFlowImport] Could not resolve an organisation for a declared flow; '
		. 'it will import but stay unlisted: ';

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface         $logger    Records what could not be resolved.
	 * @param ContainerInterface|null $container Resolves the organisation a declared flow belongs to.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ?ContainerInterface $container = null,
	) {

	}//end __construct()

	/**
	 * The trimmed name of a declared flow.
	 *
	 * @param array<string, mixed> $declaration The declared flow.
	 *
	 * @return string The name.
	 *
	 * @throws InvalidArgumentException When the declaration has no name.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function declaredName(array $declaration): string {
		$name = trim((string)($declaration['name'] ?? ''));
		if ($name === '') {
			throw new InvalidArgumentException('a declared flow needs a name');
		}

		return $name;
	}//end declaredName()

	/**
	 * A new flow for a first import: inert until adopted, and owned by a tenant.
	 *
	 * @param DeclaredFlowRun $run The declaring app, flow name and declaring schema's slug.
	 *
	 * @return Flow The new, not yet stored flow.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function newFlow(DeclaredFlowRun $run): Flow {
		$flow = new Flow();
		$flow->setUuid($this->newUuid());
		$flow->setApp($run->app);
		$flow->setName($run->name);
		$flow->setTriggerSchema($run->schemaSlug);
		$flow->setCreated(new DateTime());

		// Inert until adopted. See the class docblock.
		$flow->setEnabled(false);
		$flow->setOwner(null);

		// 🔴 AND IT MUST BELONG TO A TENANT, or it is imported into
		// invisibility. Every flow READ is organisation-scoped
		// (`FlowService::findAll()`), so a flow stored with no organisation
		// is returned by nothing: it does not appear in the flows list, so
		// it cannot be opened, so it can never be adopted — while sitting
		// perfectly intact in the table. Measured 2026-08-28: the first
		// shipped `x-openregister-flows` declaration imported with
		// organisation NULL and was invisible to the API that lists it,
		// next to two seeded flows that carried one and showed up fine.
		$flow->setOrganisation($this->activeOrganisation());

		return $flow;
	}//end newFlow()

	/**
	 * Copy the declared graph and settings onto the flow (never enabled, owner or organisation).
	 *
	 * @param Flow $flow The flow being imported.
	 * @param array<string, mixed> $declaration The declared flow.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function applyDeclaration(Flow $flow, array $declaration): void {
		$flow->setDescription(($declaration['description'] ?? null));
		$flow->setTrigger(($declaration['trigger'] ?? null));
		$flow->setTriggerRegister(($declaration['triggerRegister'] ?? null));
		$flow->setCron(($declaration['cron'] ?? null));
		$flow->setExecutionMode((string)($declaration['executionMode'] ?? Flow::MODE_ASYNC));
		$flow->setNodes((array)($declaration['nodes'] ?? []));
		$flow->setEdges((array)($declaration['edges'] ?? []));
		$flow->setLimits((array)($declaration['limits'] ?? []));
		$flow->setUpdated(new DateTime());
	}//end applyDeclaration()

	/**
	 * The organisation a newly imported flow belongs to.
	 *
	 * Resolved through the container rather than injected so this listener
	 * stays constructible where OrganisationService is not registered — a
	 * declared flow should still import on such an instance, even though a
	 * null organisation leaves it unlisted.
	 *
	 * @return string|null The organisation uuid, or null when unresolvable.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function activeOrganisation(): ?string {
		$uuid = (string)$this->organisationForNewEntity();
		if ($uuid === '') {
			return null;
		}

		return $uuid;
	}//end activeOrganisation()

	/**
	 * What the organisation service answers for a new entity; null without a
	 * container or when the service cannot be reached (logged).
	 *
	 * @return mixed The organisation uuid as the service returns it.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function organisationForNewEntity(): mixed {
		if ($this->container === null) {
			return null;
		}

		try {
			// 🔴 `getOrganisationForNewEntity()`, NOT `getActiveOrganisation()`.
			// A schema import runs during install and during
			// `occ maintenance:repair` — with NO user session, so there is no
			// ACTIVE organisation to find and the flow imported ownerless and
			// invisible all over again. This is the same call every ordinary
			// object save makes, and it falls back to the DEFAULT organisation
			// exactly for callers with no session. Measured 2026-08-28: the fix
			// that resolved the active organisation passed on a dev stack that
			// happened to have one, and failed in CI, which does not.
			return $this->container
				->get(TenancyInterface::class)
				->getOrganisationForNewEntity();
		} catch (Throwable $e) {
			$this->logger->warning(message: self::NO_ORGANISATION . $e->getMessage());
			return null;
		}
	}//end organisationForNewEntity()

	/**
	 * Mint a v4 uuid.
	 *
	 * @return string The uuid.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function newUuid(): string {
		$bytes = random_bytes(16);
		$bytes[6] = chr(0x40 | (ord($bytes[6]) & 0x0f));
		$bytes[8] = chr(0x80 | (ord($bytes[8]) & 0x3f));

		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}//end newUuid()
}//end class
