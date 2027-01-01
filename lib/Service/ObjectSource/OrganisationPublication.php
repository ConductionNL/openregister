<?php

/**
 * OpenRegister OrganisationPublication
 *
 * Asks the apps which organisations they have published, for the organisation
 * projection's public read (REQ-ORP-108).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/organisation-projection/spec.md#requirement-an-organisation-an-app-has-published-is-readable-by-anyone-req-orp-108
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Event\OrganisationPublicationRequestedEvent;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The published organisations, failing closed to none.
 *
 * Every question goes to the listeners of
 * {@see OrganisationPublicationRequestedEvent}. A listener that throws, or a
 * mapper that cannot answer, publishes nothing, so the projection then answers
 * exactly as it did before public reads existed.
 *
 * @spec openspec/specs/organisation-projection/spec.md#requirement-an-organisation-an-app-has-published-is-readable-by-anyone-req-orp-108
 */
final readonly class OrganisationPublication {

	/**
	 * Wire the mapper, the dispatcher and the logger.
	 *
	 * @param OrganisationMapperInterface $organisationMapper Reads the published organisations.
	 * @param IEventDispatcher            $eventDispatcher    Asks the apps.
	 * @param LoggerInterface             $logger             Logs a failed question.
	 *
	 * @return void
	 */
	public function __construct(
		private OrganisationMapperInterface $organisationMapper,
		private IEventDispatcher $eventDispatcher,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether an app has published this organisation.
	 *
	 * @param string $uuid The organisation uuid.
	 *
	 * @return bool True when a listener published it.
	 *
	 * @spec openspec/specs/organisation-projection/spec.md#requirement-an-organisation-an-app-has-published-is-readable-by-anyone-req-orp-108
	 */
	public function isPublished(string $uuid): bool {
		return in_array($uuid, $this->ask(candidates: [$uuid]), true);
	}//end isPublished()

	/**
	 * The published organisations a caller may list besides their own.
	 *
	 * @param array<int, Organisation> $own The organisations the caller already sees.
	 *
	 * @return array<int, Organisation> The published ones not among them.
	 *
	 * @spec openspec/specs/organisation-projection/spec.md#requirement-an-organisation-an-app-has-published-is-readable-by-anyone-req-orp-108
	 */
	public function publishedOrganisations(array $own): array {
		$uuids = $this->unseenPublished(own: $own);
		if ($uuids === []) {
			return [];
		}

		try {
			return array_values($this->organisationMapper->findMultipleByUuid($uuids));
		} catch (Throwable $e) {
			$this->logger->warning('[ObjectSource:organisation-source] could not read published organisations: ' . $e->getMessage());
			return [];
		}
	}//end publishedOrganisations()

	/**
	 * The uuids of the published organisations that are not among the caller's own.
	 *
	 * @param array<int, Organisation> $own The organisations the caller already sees.
	 *
	 * @return array<int, string> The published uuids the caller does not see yet.
	 */
	private function unseenPublished(array $own): array {
		$seen = [];
		foreach ($own as $organisation) {
			$seen[(string)$organisation->getUuid()] = true;
		}

		return array_values(
			array_filter(
				$this->ask(candidates: null),
				static fn (string $uuid): bool => isset($seen[$uuid]) === false
			)
		);
	}//end unseenPublished()

	/**
	 * Ask the listeners.
	 *
	 * @param array<int, string>|null $candidates The uuids asked about, or null for all published.
	 *
	 * @return array<int, string> The published uuids.
	 */
	private function ask(?array $candidates): array {
		$event = new OrganisationPublicationRequestedEvent(candidates: $candidates);
		try {
			$this->eventDispatcher->dispatchTyped($event);
		} catch (Throwable $e) {
			$this->logger->warning('[ObjectSource:organisation-source] publication question failed, nothing published: ' . $e->getMessage());
			return [];
		}

		return $event->getPublished();
	}//end ask()
}//end class
