<?php

/**
 * Destruction list review
 *
 * Rejecting a destruction list, extending the archive action date of its entries and
 * the dual approval rule, moved out of RetentionController.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use DateTime;
use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use Closure;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * What a destruction list review does besides approving.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
final class DestructionListReview {
	/**
	 * Statuses in which a destruction list can be approved or rejected.
	 *
	 * @var list<string>
	 */
	public const REVIEWABLE_STATUSES = ['in_review', 'awaiting_second_approval'];

	/**
	 * Schema mapper.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * User session.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param RetentionControllerServices $services   The retention controller services.
	 * @param Closure                     $extendDate Extends the archive action date of the object with a uuid, and stores it.
	 */
	public function __construct(
		RetentionControllerServices $services,
		private readonly Closure $extendDate,
	) {
		$this->schemaMapper = $services->mappers->schemaMapper;
		$this->userSession  = $services->platform->userSession;
		$this->logger       = $services->platform->logger;
	}//end __construct()

	/**
	 * Why a rejection cannot proceed: no reason given, or a list that is not under review.
	 *
	 * @param ObjectEntity $listObject The destruction list object
	 * @param mixed        $reason     The rejection reason from the request
	 *
	 * @return JSONResponse|null The refusal, or null when the rejection may proceed
	 */
	public function rejectionRefusal(ObjectEntity $listObject, mixed $reason): ?JSONResponse {
		if (empty($reason) === true) {
			return new JSONResponse(['error' => 'Rejection reason is required'], 400);
		}

		$listData = $listObject->getObject();
		if (in_array($listData['status'] ?? '', self::REVIEWABLE_STATUSES, true) === false) {
			return new JSONResponse(['error' => 'Destruction list is not in reviewable status'], 409);
		}

		return null;
	}//end rejectionRefusal()

	/**
	 * The list data rejected by the current user, after the archive action date of every entry is extended.
	 *
	 * @param ObjectEntity $listObject The stored destruction list
	 * @param mixed        $reason     The rejection reason
	 *
	 * @return array The rejected list data, ready to store
	 */
	public function rejected(ObjectEntity $listObject, mixed $reason): array {
		$listData = $this->markRejected(listData: $listObject->getObject(), reason: $reason);
		$this->extendEntries(objects: $listData['objects'] ?? []);

		return $listData;
	}//end rejected()

	/**
	 * The list data marked as rejected by the current user, with the reason and the moment.
	 *
	 * @param array $listData The destruction list data
	 * @param mixed $reason   The rejection reason
	 *
	 * @return array The rejected list data
	 */
	private function markRejected(array $listData, mixed $reason): array {
		$listData['status'] = 'rejected';
		$listData['rejectedBy'] = $this->currentUserId();
		$listData['rejectionReason'] = $reason;
		$listData['rejectedAt'] = (new DateTime())->format('c');

		return $listData;
	}//end markRejected()

	/**
	 * Extend the archive action date of every list entry that names a uuid.
	 *
	 * @param array $objects The list entries
	 *
	 * @return void
	 */
	private function extendEntries(array $objects): void {
		foreach ($objects as $objRef) {
			$uuid = $objRef['uuid'] ?? null;
			if ($uuid !== null) {
				$this->extendArchiveDate(uuid: $uuid, kind: 'rejected');
			}
		}
	}//end extendEntries()

	/**
	 * Extend one object's archive action date; a failure is logged, not raised.
	 *
	 * @param string $uuid The object uuid
	 * @param string $kind Why it is extended, for the log line
	 *
	 * @return void
	 */
	public function extendArchiveDate(string $uuid, string $kind): void {
		try {
			// The lookup throws rather than returning null; the catch handles a missing object.
			($this->extendDate)($uuid);
		} catch (Exception $e) {
			$this->logger->warning('[RetentionController] Failed to extend ' . $kind . ' object: ' . $e->getMessage());
		}
	}//end extendArchiveDate()

	/**
	 * The session user's id, or 'unknown' without a session user.
	 *
	 * @return string The user id
	 */
	public function currentUserId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return 'unknown';
		}

		return $user->getUID();
	}//end currentUserId()

	/**
	 * Check if any objects in the destruction list require dual approval.
	 *
	 * @param array $listData The destruction list data
	 *
	 * @return bool True if dual approval is required
	 */
	public function requiresDualApproval(array $listData): bool {
		$schemaIds = array_unique(
			array_column($listData['objects'] ?? [], 'schema')
		);

		foreach ($schemaIds as $schemaId) {
			if ($schemaId !== null && $this->schemaRequiresDualApproval(schemaId: $schemaId) === true) {
				return true;
			}
		}

		return false;
	}//end requiresDualApproval()

	/**
	 * Whether a schema's archive settings require dual approval; an unreadable schema does not.
	 *
	 * @param mixed $schemaId The schema id
	 *
	 * @return bool True if dual approval is required
	 */
	private function schemaRequiresDualApproval(mixed $schemaId): bool {
		try {
			// System read: dual approval must be read whoever reviews, or a reviewer without schema read skips it (register-schema-read-rbac).
			$archive = $this->schemaMapper->find(id: (int)$schemaId, _rbac: false)->getArchive();
		} catch (Exception $e) {
			return false;
		}

		return ($archive['requireDualApproval'] ?? false) === true;
	}//end schemaRequiresDualApproval()
}//end class
