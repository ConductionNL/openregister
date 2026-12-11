<?php

/**
 * CredentialReferencesEvent — who still points at a credential that is about to be deleted.
 *
 * Dispatched by the credential broker before a credential is deleted. A listener
 * in an app that stores a credentialRef somewhere OpenRegister cannot see (its own
 * objects, a user preference, a table) adds one reference per place it holds the
 * id, so the delete is refused with a list the owner can act on instead of
 * leaving a dangling reference that fails only at run time (#2706).
 *
 * It carries the credential id only: no secret, no metadata.
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

use OCP\EventDispatcher\Event;

/**
 * Collects the places that still reference one credential.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-credential-that-is-still-referenced-is-not-deleted
 */
class CredentialReferencesEvent extends Event {

	/**
	 * The references added so far.
	 *
	 * @var array<int, array{app: string, location: string, label: string}>
	 */
	private array $references = [];

	/**
	 * Constructor.
	 *
	 * @param string $credentialId The credential UUID, which is the credentialRef apps hold.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-credential-that-is-still-referenced-is-not-deleted
	 */
	public function __construct(
		private readonly string $credentialId,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * The credential being deleted.
	 *
	 * @return string The credential UUID.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-credential-that-is-still-referenced-is-not-deleted
	 */
	public function getCredentialId(): string {
		return $this->credentialId;
	}//end getCredentialId()

	/**
	 * Record one place that still references the credential.
	 *
	 * @param string $app      The app holding the reference.
	 * @param string $location Where it holds it, e.g. a config key or an object id.
	 * @param string $label    What a person calls that place, e.g. "Anthropic model settings".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-credential-that-is-still-referenced-is-not-deleted
	 */
	public function addReference(string $app, string $location, string $label = ''): void {
		$this->references[] = ['app' => $app, 'location' => $location, 'label' => $label];
	}//end addReference()

	/**
	 * The references recorded by listeners.
	 *
	 * @return array<int, array{app: string, location: string, label: string}>
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-credential-that-is-still-referenced-is-not-deleted
	 */
	public function getReferences(): array {
		return $this->references;
	}//end getReferences()
}//end class
