<?php

/**
 * OpenRegister ReferenceTenantGuard
 *
 * Decides whether an object a calculation reference resolved to may feed the
 * calculation of the object being saved. Reference reads run without the
 * saver's RBAC and multitenancy scope (a calculation must not depend on WHO
 * saves), so this guard is what keeps one tenant's data out of another
 * tenant's calculated values.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation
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

namespace OCA\OpenRegister\Service\Calculation;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SharedMasterDataServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\DeclaredPair;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The organisation boundary for calculation references.
 *
 * The rule mirrors what a member of the SAVING object's organisation could
 * read under MagicOrganizationHandler::resolveOrganizationScope(), with the
 * org-less widening of admitOrganisationless():
 *
 * 1. A referenced object with no organisation belongs to no tenant and is admitted.
 * 2. A referenced object in the saving object's own organisation is admitted.
 * 3. A referenced object in one of that organisation's parent organisations is admitted
 *    (OrganisationMapper::findParentChain(), the chain getUserActiveOrganisations() adds).
 * 4. A referenced object whose register or schema is shared master data, held by its
 *    organisation and shared with the saving organisation (or a parent), is admitted
 *    (SharedMasterDataService::holdersForResource(), REQ-SLE-001).
 * 5. A referenced object owned by the Default Organisation is admitted from any
 *    organisation, and from an org-less saver: an app's shipped configuration (a case
 *    type, a status type) is stamped with the organisation that imported it, the
 *    Default Organisation on a fresh install, and is configuration, not tenant data
 *    (decision 30 Nov 2026, as openregister#11297 did for register slugs).
 * 6. Everything else is refused, and so is every other organisation-owned object when
 *    the saving object has no organisation of its own: an org-less object has no
 *    tenant from which to claim another tenant's rows.
 *
 * @spec openspec/specs/computed-fields/spec.md
 * @spec openspec/specs/computed-fields/spec.md#requirement-reference-reads-admit-the-default-organisations-shipped-configuration
 */
class ReferenceTenantGuard {
	/**
	 * Wire the organisation hierarchy and the shared-master-data resolver.
	 *
	 * @param OrganisationMapperInterface $organisations Reads an organisation's parent chain.
	 * @param SharedMasterDataServiceInterface $sharedMasterData Reads declared master-data shares.
	 * @param LoggerInterface $logger PSR logger for refused references.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function __construct(
		private readonly OrganisationMapperInterface $organisations,
		private readonly SharedMasterDataServiceInterface $sharedMasterData,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The first candidate the saving object's tenant may read, keeping the candidates' order.
	 *
	 * Anything that is not an ObjectEntity (a null from a missed find, a
	 * stray row shape) is skipped.
	 *
	 * @param string|null $savingOrganisation Organisation UUID of the object being saved.
	 * @param array<int|string, mixed> $candidates The rows a reference read returned, most relevant first.
	 *
	 * @return ObjectEntity|null The first admitted row, or null when none is admitted.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function firstAdmitted(?string $savingOrganisation, array $candidates): ?ObjectEntity {
		foreach ($candidates as $candidate) {
			if ($this->admitsCandidate(savingOrganisation: $savingOrganisation, candidate: $candidate) === true) {
				return $candidate;
			}
		}

		return null;
	}//end firstAdmitted()

	/**
	 * Whether one candidate row is an ObjectEntity the saving tenant may read.
	 *
	 * @param string|null $savingOrganisation Organisation UUID of the object being saved.
	 * @param mixed       $candidate          One row a reference read returned.
	 *
	 * @return bool True when it is an admitted ObjectEntity.
	 *
	 * @phpstan-assert-if-true ObjectEntity $candidate
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function admitsCandidate(?string $savingOrganisation, mixed $candidate): bool {
		return $candidate instanceof ObjectEntity
			&& $this->admits(savingOrganisation: $savingOrganisation, referenced: $candidate) === true;
	}//end admitsCandidate()

	/**
	 * Whether the referenced object may feed a calculation of an object in `$savingOrganisation`.
	 *
	 * @param string|null $savingOrganisation Organisation UUID of the object being saved.
	 * @param ObjectEntity $referenced The object the reference resolved to.
	 *
	 * @return bool True when the referenced object is inside the saving object's tenant scope.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function admits(string|null $savingOrganisation, ObjectEntity $referenced): bool {
		if ($this->belongsToNoTenant(referenced: $referenced) === true) {
			return true;
		}

		// Rule 6, second half: an org-less saver claims no tenant's rows.
		$saving = (string)$savingOrganisation;
		if ($saving === '') {
			return $this->refuse(savingOrganisation: '', referenced: $referenced);
		}

		if ($this->admitsOwned(savingOrganisation: $saving, referenced: $referenced) === true) {
			return true;
		}

		return $this->refuse(savingOrganisation: $saving, referenced: $referenced);
	}//end admits()

	/**
	 * Whether a referenced row belongs to no tenant, so any saver may reference it.
	 *
	 * Rule 1: a row without an organisation has no tenant. Rule 5: the Default
	 * Organisation's rows are shipped configuration.
	 *
	 * @param ObjectEntity $referenced The referenced object.
	 *
	 * @return bool
	 */
	private function belongsToNoTenant(ObjectEntity $referenced): bool {
		$organisation = $referenced->getOrganisation();
		if (in_array($organisation, [null, ''], true) === true) {
			return true;
		}

		return $this->isDefaultOrganisation(organisation: (string)$organisation);
	}//end belongsToNoTenant()

	/**
	 * Whether an organisation is the configured Default Organisation.
	 *
	 * A configuration that cannot be read admits nothing extra: a lookup
	 * failure may cost a reference, never widen one.
	 *
	 * @param string $organisation The referenced object's organisation UUID.
	 *
	 * @return bool True when it is the Default Organisation.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-reference-reads-admit-the-default-organisations-shipped-configuration
	 */
	private function isDefaultOrganisation(string $organisation): bool {
		try {
			$default = $this->organisations->getDefaultOrganisationFromConfig();
		} catch (Throwable $e) {
			$this->logger->warning(
				sprintf('Calculation reference guard: default organisation unreadable: %s', $e->getMessage())
			);
			return false;
		}

		return is_string($default) === true && $default !== '' && $default === $organisation;
	}//end isDefaultOrganisation()

	/**
	 * Rules 2 to 4 for an organisation-owned reference and a saver with an
	 * organisation: same organisation, a parent of it, or a master-data holder
	 * sharing with that scope — asked in that order.
	 *
	 * @param string       $savingOrganisation The saving object's organisation UUID.
	 * @param ObjectEntity $referenced         The organisation-owned referenced object.
	 *
	 * @return bool True when one of the three rules admits it.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function admitsOwned(string $savingOrganisation, ObjectEntity $referenced): bool {
		$refOrganisation = $referenced->getOrganisation();
		if ($refOrganisation === $savingOrganisation) {
			return true;
		}

		$scope = $this->scopeOf(organisation: $savingOrganisation);

		return in_array($refOrganisation, $scope, true) === true
			|| in_array($refOrganisation, $this->holdersFor(referenced: $referenced, scope: $scope), true) === true;
	}//end admitsOwned()

	/**
	 * The organisations holding the referenced object's register or schema as
	 * master data shared with the saving scope.
	 *
	 * @param ObjectEntity       $referenced The referenced object.
	 * @param array<int, string> $scope      The saving organisation and its parents.
	 *
	 * @return array<int, string> The holder organisation UUIDs.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function holdersFor(ObjectEntity $referenced, array $scope): array {
		return $this->sharedMasterData->holdersForResource(
			pair: new DeclaredPair(
				registerId: $this->numericId(value: $referenced->getRegister()),
				schemaId: $this->numericId(value: $referenced->getSchema())
			),
			consumerOrgUuids: $scope
		);
	}//end holdersFor()

	/**
	 * The saving organisation followed by its parent chain.
	 *
	 * A chain that cannot be read narrows the scope to the organisation
	 * itself: a lookup failure may cost a reference, never widen one.
	 *
	 * @param string $organisation The saving object's organisation UUID.
	 *
	 * @return array<int, string> The organisation and its parents.
	 */
	private function scopeOf(string $organisation): array {
		try {
			$parents = $this->organisations->findParentChain(organisationUuid: $organisation);
		} catch (Throwable $e) {
			$this->logger->warning(
				sprintf('Calculation reference guard: parent chain of "%s" unreadable: %s', $organisation, $e->getMessage())
			);
			$parents = [];
		}

		return array_values(array_filter(array_merge([$organisation], $parents), 'is_string'));
	}//end scopeOf()

	/**
	 * Log a refused reference and answer false.
	 *
	 * @param string $savingOrganisation The saving object's organisation ('' when it has none).
	 * @param ObjectEntity $referenced The refused object.
	 *
	 * @return bool Always false.
	 */
	private function refuse(string $savingOrganisation, ObjectEntity $referenced): bool {
		$this->logger->info(
			sprintf(
				'Calculation reference to %s (organisation "%s") refused for an object in organisation "%s".',
				(string)$referenced->getUuid(),
				(string)$referenced->getOrganisation(),
				$savingOrganisation
			)
		);

		return false;
	}//end refuse()

	/**
	 * Read a numeric register/schema id off an entity reference.
	 *
	 * @param mixed $value The stored register or schema reference.
	 *
	 * @return int|null The id, or null when the reference is not numeric.
	 */
	private function numericId(mixed $value): ?int {
		if (is_int($value) === true) {
			return $value;
		}

		if (is_string($value) === true && ctype_digit($value) === true) {
			return (int)$value;
		}

		return null;
	}//end numericId()
}//end class
