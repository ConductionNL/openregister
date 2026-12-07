<?php

/**
 * OpenRegister OrganisationPublicationRequestedEvent
 *
 * Asked before the organisation projection refuses a read, so an app that
 * publishes organisations (a public catalogue of suppliers, members or
 * participants) can say which of them it has made public.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/organisation-public-read/specs/organisation-projection/spec.md#requirement-an-organisation-an-app-has-published-is-readable-by-anyone-req-orp-108
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

use OCP\EventDispatcher\Event;

/**
 * Which of these organisations has an app published?
 *
 * Dispatched by the organisation projection when a caller may not otherwise
 * read an organisation: an anonymous caller, or a signed-in user who is
 * neither an administrator nor a member. With candidates, the question is
 * about those uuids only (one detail read); without, it is "every
 * organisation you publish" (a listing). A listener may only publish; nothing
 * can hide an organisation a caller could already read, and a listener that
 * throws publishes nothing.
 *
 * Publishing opens the identity facet only (name, description, summary,
 * registration numbers, image, type, registration status). Members, groups and
 * tenancy configuration never leave the projection, published or not.
 *
 * @spec openspec/changes/organisation-public-read/specs/organisation-projection/spec.md#requirement-an-organisation-an-app-has-published-is-readable-by-anyone-req-orp-108
 */
class OrganisationPublicationRequestedEvent extends Event {

	/**
	 * The uuids a listener said are published, as keys.
	 *
	 * @var array<string, true>
	 */
	private array $published = [];

	/**
	 * Constructor.
	 *
	 * @param array<int, string>|null $candidates The organisations asked about, or null for
	 *                                            every organisation a listener publishes.
	 *
	 * @spec openspec/changes/organisation-public-read/specs/organisation-projection/spec.md#requirement-an-organisation-an-app-has-published-is-readable-by-anyone-req-orp-108
	 */
	public function __construct(
		private readonly ?array $candidates,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * The organisations asked about.
	 *
	 * @return array<int, string>|null The uuids, or null when the question is "all you publish".
	 *
	 * @spec openspec/changes/organisation-public-read/specs/organisation-projection/spec.md#requirement-an-organisation-an-app-has-published-is-readable-by-anyone-req-orp-108
	 */
	public function getCandidates(): ?array {
		return $this->candidates;
	}//end getCandidates()

	/**
	 * Say that an organisation is published by the listening app.
	 *
	 * A uuid outside the candidates is ignored, so a listener answering
	 * a detail read cannot widen it.
	 *
	 * @param string $uuid The organisation uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/organisation-public-read/specs/organisation-projection/spec.md#requirement-an-organisation-an-app-has-published-is-readable-by-anyone-req-orp-108
	 */
	public function publish(string $uuid): void {
		if ($uuid === '') {
			return;
		}

		if ($this->candidates !== null && in_array($uuid, $this->candidates, true) === false) {
			return;
		}

		$this->published[$uuid] = true;
	}//end publish()

	/**
	 * The answer after every listener has had its say.
	 *
	 * @return array<int, string> The published uuids.
	 *
	 * @spec openspec/changes/organisation-public-read/specs/organisation-projection/spec.md#requirement-an-organisation-an-app-has-published-is-readable-by-anyone-req-orp-108
	 */
	public function getPublished(): array {
		return array_keys($this->published);
	}//end getPublished()
}//end class
