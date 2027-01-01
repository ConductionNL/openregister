<?php
/**
 * FlowNewOwnership: who a flow installed through FlowDefinitions belongs to.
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

use OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\DefaultOrganisationInterface;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Decides the owner and organisation of a newly installed flow: the caller's, or nobody personally in the active
 * organisation, else in the default one.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
final class FlowNewOwnership {
	/**
	 * Constructor.
	 *
	 * @param FlowCaller                        $caller   The caller's ownership.
	 * @param ActiveOrganisationReaderInterface $active   The active organisation a new shipped flow goes to.
	 * @param DefaultOrganisationInterface      $defaults The default organisation, when there is no active one.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FlowCaller $caller,
		private readonly ActiveOrganisationReaderInterface $active,
		private readonly DefaultOrganisationInterface $defaults,
	) {
	}//end __construct()

	/**
	 * Who a new flow belongs to: the caller, or nobody personally in the active organisation, else the default one.
	 *
	 * @param bool $byCaller Whether the caller owns it.
	 *
	 * @return array{owner: string|null, organisation: string|null}
	 *
	 * @throws DoesNotExistException When the caller owns it and has no owner or organisation.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function of(bool $byCaller): array {
		if ($byCaller === false) {
			// The organisation a new entity gets: the active one, else the default.
			$organisation = ($this->active->activeOrganisationUuid() ?? $this->defaults->ensureDefaultOrganisation()->getUuid());
			return ['owner' => null, 'organisation' => $organisation];
		}

		$ownership = $this->caller->ownership();
		if ($ownership['owner'] === null || $ownership['organisation'] === null) {
			throw new DoesNotExistException(
				'Installing a flow needs a signed-in owner and an active organisation; '
				.'refusing to store one that belongs to nobody — it could never be seen again.'
			);
		}

		return $ownership;
	}//end of()
}//end class
