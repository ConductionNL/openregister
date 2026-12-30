<?php

/**
 * The parent object of the email link an entity relation hangs off.
 *
 * Moved out of RelationSubjectWriteAccess, which checks update rights on that object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\EmailLinkParentInterface;
use Psr\Log\LoggerInterface;

/**
 * Finds the parent object of an email link through EmailLink, in its register when the link names one.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
class EmailParentObjectResolver {
	/**
	 * Email link parent reader.
	 *
	 * @var EmailLinkParentInterface
	 */
	private readonly EmailLinkParentInterface $emailLinkParents;

	/**
	 * ObjectEntity loader.
	 *
	 * @var MagicObjectFinderInterface
	 */
	private readonly MagicObjectFinderInterface $magicMapper;

	/**
	 * Register loader.
	 *
	 * @var RegisterSchemaCatalogInterface
	 */
	private readonly RegisterSchemaCatalogInterface $catalog;

	/**
	 * Structured log sink.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param EntityRelationsControllerServices $services The entity relations controller services.
	 */
	public function __construct(EntityRelationsControllerServices $services) {
		$this->emailLinkParents = $services->links->emailLinkParents;
		$this->catalog          = $services->mappers->catalog;
		$this->magicMapper      = $this->catalog->tables();
		$this->logger           = $services->platform->session->logger;
	}//end __construct()

	/**
	 * The email's parent object, or null (logged) when the link does not load, names no
	 * parent object, or the object does not resolve.
	 *
	 * @param int    $emailId EmailLink row id.
	 * @param string $userId  Acting user UID, for the log.
	 *
	 * @return ObjectEntity|null The parent object.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function resolve(int $emailId, string $userId): ?ObjectEntity {
		$parent = $this->parentWithObject(emailId: $emailId, userId: $userId);
		if ($parent === null) {
			return null;
		}

		return $this->resolveEmailParent(emailId: $emailId, parent: $parent);
	}//end resolve()

	/**
	 * The email's EmailLink parent, or null (logged) when it cannot be
	 * loaded or names no parent object.
	 *
	 * @param int    $emailId EmailLink row id.
	 * @param string $userId  Acting user UID.
	 *
	 * @return array<string, mixed>|null The parent: objectUuid, registerId.
	 */
	private function parentWithObject(int $emailId, string $userId): ?array {
		$parent = $this->loadEmailParent(emailId: $emailId);
		// The column is `?string`. Guard via empty() so we catch both null
		// and empty-string parents.
		if ($parent !== null && empty($parent['objectUuid']) === true) {
			$this->noteDenial(
				message: '[EntityRelationsController] Email-bound PATCH denied — EmailLink has no parent object',
				context: ['email_id' => $emailId, 'actor' => $userId]
			);
			return null;
		}

		return $parent;
	}//end parentWithObject()

	/**
	 * Load the parent of the email link a relation hangs off.
	 *
	 * @param int $emailId EmailLink row id.
	 *
	 * @return array{objectUuid: string|null, registerId: int|null}|null The parent, or null (logged) when the link does not load.
	 */
	private function loadEmailParent(int $emailId): ?array {
		try {
			return $this->emailLinkParents->parentOf(emailLinkId: $emailId);
		} catch (\Throwable $e) {
			$this->warnDenial(
				message: '[EntityRelationsController] Email-bound auth check could not load EmailLink, denying',
				context: ['email_id' => $emailId, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end loadEmailParent()

	/**
	 * Resolve the email's parent object, in its register when the link names one.
	 *
	 * @param int   $emailId EmailLink row id.
	 * @param array{objectUuid: string|null, registerId: int|null} $parent The link's parent, with a non-empty object uuid.
	 *
	 * @return ObjectEntity|null The parent, or null (logged) when it does not resolve.
	 */
	private function resolveEmailParent(int $emailId, array $parent): ?ObjectEntity {
		$parentObjectUuid = (string)$parent['objectUuid'];
		try {
			return $this->magicMapper->find(identifier: $parentObjectUuid, register: $this->emailParentRegister(parent: $parent));
		} catch (\Throwable $e) {
			$this->warnDenial(
				message: '[EntityRelationsController] Email-bound auth check could not resolve parent object, denying',
				context: ['email_id' => $emailId, 'object_uuid' => $parentObjectUuid, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end resolveEmailParent()

	/**
	 * The register an email link names, or null when it names none.
	 *
	 * @param array<string, mixed> $parent The link's parent: objectUuid, registerId.
	 *
	 * @return Register|null The register.
	 */
	private function emailParentRegister(array $parent): ?Register {
		// Defensively coerce via empty(): the register id may be null
		// or 0 when the link names no register.
		if (empty($parent['registerId']) === true) {
			return null;
		}

		return $this->catalog->registers()->find((string)$parent['registerId']);
	}//end emailParentRegister()

	/**
	 * Log an expected denial (info), with this file and line first.
	 *
	 * @param string               $message The log message.
	 * @param array<string, mixed> $context The denial's context.
	 *
	 * @return void
	 */
	private function noteDenial(string $message, array $context): void {
		$this->logger->info(message: $message, context: array_merge(['file' => __FILE__, 'line' => __LINE__], $context));
	}//end noteDenial()

	/**
	 * Log a denial caused by a failed lookup (warning), with this file and line first.
	 *
	 * @param string               $message The log message.
	 * @param array<string, mixed> $context The denial's context.
	 *
	 * @return void
	 */
	private function warnDenial(string $message, array $context): void {
		$this->logger->warning(message: $message, context: array_merge(['file' => __FILE__, 'line' => __LINE__], $context));
	}//end warnDenial()
}//end class
