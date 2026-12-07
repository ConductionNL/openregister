<?php

/**
 * OpenRegister Example Set View Owner
 *
 * The context an example set writes a saved view in: as the view's owner, so
 * the view service stamps the owner's active organisation and judges the write
 * for the owner, as it would for a view the owner saved. Only where the set may
 * act as an account (occ or the daily refresh job); elsewhere every call runs
 * in the current context, as before.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\ViewInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetActingAs;
use Psr\Container\ContainerInterface;

/**
 * Runs a view call as the view's owner and tells whether a stored view sits in its owner's organisation.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
 */
class ExampleSetViewOwner {
	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Hands out the acting-as scope and the active organisation reader on first use.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Run one view call as the view's owner; for no owner, or where the set may not act as an account, in the
	 * current context.
	 *
	 * @param string   $owner     The owner's account.
	 * @param callable $operation The call.
	 *
	 * @return mixed What the call returns.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	public function run(string $owner, callable $operation): mixed {
		if ($owner === '' || $this->actingAs()->refusal() !== '') {
			return $operation();
		}

		return $this->actingAs()->run(uid: $owner, operation: $operation);
	}//end run()

	/**
	 * The account to delete a stored view as: its owner where it sits in the owner's organisation, else '' (the
	 * current context, where an earlier install wrote it).
	 *
	 * @param ViewInterface $view The stored view.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-the-views-a-set-wrote
	 */
	public function deleter(ViewInterface $view): string {
		$owner = (string) $view->getOwner();
		if ($this->holds(view: $view, owner: $owner) === false) {
			return '';
		}

		return $owner;
	}//end deleter()

	/**
	 * Whether a stored view sits in its owner's active organisation. Always so where the set cannot act as the
	 * owner (the view could only be written in the current context's organisation again) and where the owner has no
	 * active organisation to read.
	 *
	 * @param ViewInterface $view  The stored view.
	 * @param string        $owner The owner's account.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	public function holds(ViewInterface $view, string $owner): bool {
		if ($owner === '' || $this->actingAs()->refusal() !== '') {
			return true;
		}

		$reader       = $this->container->get(ActiveOrganisationReaderInterface::class);
		$organisation = $this->run(owner: $owner, operation: fn (): ?string => $reader->activeOrganisationUuid());
		return $organisation === null || $view->getOrganisation() === $organisation;
	}//end holds()

	/**
	 * Acts as a cast account for one call.
	 *
	 * @return ExampleSetActingAs
	 */
	private function actingAs(): ExampleSetActingAs {
		return $this->container->get(ExampleSetActingAs::class);
	}//end actingAs()
}//end class
