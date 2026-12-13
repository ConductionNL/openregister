<?php

/**
 * OpenRegister DeletionAttribution
 *
 * Who deletes an object, on behalf of which organisation, and the deleted metadata that records it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */

namespace OCA\OpenRegister\Service\Object;

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Service\Deletion\DeletionWindowService;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Resolves the deleting user and organisation, and stamps the deleted metadata of a soft delete.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */
final class DeletionAttribution {

	/**
	 * Constructor.
	 *
	 * @param IUserSession                $userSession        The session of the deleting user.
	 * @param OrganisationMapperInterface $organisationMapper Resolves the user's active organisation.
	 * @param LoggerInterface             $logger             Records an organisation lookup that failed.
	 * @param DeletionWindowService|null  $windowService      Resolves and states the recovery window.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly OrganisationMapperInterface $organisationMapper,
		private readonly LoggerInterface $logger,
		private readonly ?DeletionWindowService $windowService = null,
	) {
	}//end __construct()

	/**
	 * The deleted metadata of a soft delete: the session user, the moment, the user's active
	 * organisation and, when a window service is wired, the stated recovery window.
	 *
	 * @param DeletionTarget $target The object being deleted.
	 *
	 * @return array<string, mixed> The deleted metadata.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function deletedMetadata(DeletionTarget $target): array {
		[$userId, $activeOrganisation] = $this->deletingUser();

		\OCA\OpenRegister\Service\WritePhaseProbe::stamp('del.org');

		$deletedAt = new DateTime();
		$deletionData = [
			'deletedBy' => $userId,
			'deletedAt' => $deletedAt->format(DateTime::ATOM),
			'objectId' => $target->object->getUuid(),
			'organisation' => $activeOrganisation,
		];

		return $this->withRecoveryWindow(deletionData: $deletionData, target: $target, deletedAt: $deletedAt);
	}//end deletedMetadata()

	/**
	 * The deleting user's id ('system' without a session user) and active organisation.
	 *
	 * @return array{0: string, 1: mixed} [userId, activeOrganisation]
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function deletingUser(): array {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return ['system', null];
		}

		$userId = $user->getUID();
		return [$userId, $this->loggedActiveOrganisation(userId: $userId)];
	}//end deletingUser()

	/**
	 * The active organisation of the deleting user, or null when the lookup fails.
	 *
	 * Error is caught too, so a missing database never aborts the delete; the failure is logged.
	 *
	 * @param string $userId The deleting user's id.
	 *
	 * @return mixed The active organisation, or null.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function loggedActiveOrganisation(string $userId): mixed {
		try {
			return $this->organisationMapper->getActiveOrganisationWithFallback($userId);
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[DeleteObject] Failed to get active organisation during delete',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end loggedActiveOrganisation()

	/**
	 * The deleted metadata with the stated recovery window added, when a window service is wired.
	 *
	 * @param array<string, mixed> $deletionData The deleted metadata so far.
	 * @param DeletionTarget       $target       The object being deleted.
	 * @param DateTime             $deletedAt    The moment of the delete.
	 *
	 * @return array<string, mixed> The deleted metadata.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function withRecoveryWindow(array $deletionData, DeletionTarget $target, DateTime $deletedAt): array {
		if ($this->windowService === null) {
			return $deletionData;
		}

		return array_merge(
			$deletionData,
			$this->windowService->openWindow(
				schema: $target->schema,
				deletedAt: DateTimeImmutable::createFromMutable($deletedAt)
			)
		);
	}//end withRecoveryWindow()

	/**
	 * When the recovery window of an object of this schema, deleted now, ends.
	 *
	 * The end of the window the delete is about to open, computed the same way
	 * {@see self::deletedMetadata()} states it. A cascade uses it so the
	 * evidence of a reference it clears outlives the window in which the
	 * reference can be put back.
	 *
	 * @param \OCA\OpenRegister\Db\Schema|null $schema The deleted object's schema.
	 *
	 * @return DateTimeImmutable|null The window's end, or null when no window is administered.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-the-cascade-evidence-is-findable-and-lasts-as-long-as-the-recovery-window
	 */
	public function recoveryWindowEnd(?\OCA\OpenRegister\Db\Schema $schema): ?DateTimeImmutable {
		if ($this->windowService === null) {
			return null;
		}

		$window = $this->windowService->openWindow(schema: $schema, deletedAt: new DateTimeImmutable());
		$end = DateTimeImmutable::createFromFormat(DATE_ATOM, (string)($window['destroyableFrom'] ?? ''));
		if ($end === false) {
			return null;
		}

		return $end;
	}//end recoveryWindowEnd()

	/**
	 * The current user id ('system' without a session user) and the user's active organisation.
	 *
	 * @return array{0: string, 1: mixed} [userId, activeOrganisation]
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function actingUser(): array {
		$user = $this->userSession->getUser();
		$userId = 'system';
		$org = null;

		if ($user !== null) {
			$userId = $user->getUID();
			try {
				$org = $this->organisationMapper->getActiveOrganisationWithFallback($user->getUID());
			} catch (\Exception $e) {
				$org = null;
			}
		}

		return [$userId, $org];
	}//end actingUser()
}//end class
