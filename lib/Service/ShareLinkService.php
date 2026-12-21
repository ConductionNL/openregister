<?php

/**
 * ShareLinkService — Tier-2 shares integration service.
 *
 * Composes `OCP\Share\IManager` (NC core sharing — the single source of
 * truth) with the OR `MagicMapper` + `FileService`
 * so the registry "Shares" leaf can list, create and revoke shares on
 * the files inside an object's NC folder.
 *
 * NO CACHE / NO LINK TABLE: `IShare` is first-class NC core state and
 * mutates outside OpenRegister (users open the Files share panel
 * directly). Any OR-side snapshot table would desync immediately, so
 * every read/write goes straight through `IManager`. This is the
 * deliberate divergence from the polls/flow/talk Tier-2 services, which
 * own a private link table because their upstream apps expose no
 * per-object query surface.
 *
 * Surface:
 *   - getLinkedShares(objectUuid)                       — list (H-1 folder-resolve)
 *   - createShare(objectUuid, registerId, schemaId,
 *                 fileId, shareType, shareWith?,
 *                 permissions, password?, expiration?)  — IManager::createShare
 *   - revokeShare(objectUuid, shareId)                  — IManager::deleteShare (ownership-checked)
 *   - getShareableFiles(objectUuid)                     — files in the object's folder
 *
 * Lazy-resolution policy mirrors {@see SharesProvider}: `IManager`,
 * `FileService`, `MagicMapper` and `IUserSession`
 * are pulled from the server container on demand so the ctor stays a
 * plain `(IL10N, LoggerInterface, ?ContainerInterface)` and unit tests
 * inject a mock container.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-shares/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Exception;
use OCA\OpenRegister\Kernel\Contracts\Core\FileAccountInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileReadRestrictionInterface;
use OCA\OpenRegister\Service\Sharing\ObjectShareLookup;
use OCA\OpenRegister\Service\Sharing\ShareChangeAudit;
use OCA\OpenRegister\Service\Sharing\ShareLeafRows;
use OCP\Files\Folder;
use OCP\Files\Node;
use OCP\IL10N;
use OCP\Share\IManager;
use OCP\Share\IShare;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * ShareLinkService.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Service references IManager, IShare, Folder, Node,
 * IL10N, LoggerInterface, ContainerInterface, ObjectShareLookup, DateTimeInterface, and Throwable —
 * every type is required for the share list/create/revoke contract or the lazy-resolution policy.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Service exposes
 * getLinkedShares/createShare/revokeShare/getShareableFiles plus internal resolution helpers
 * (getShareManager, resolveNodeInFolder, normaliseShare, shareIsInFolder); each is a required step
 * of a distinct public flow.
 */
class ShareLinkService implements ShareLinkServiceInterface {

	/**
	 * Share types the service surfaces when listing: the
	 * {@see ObjectShareLookup::SHARE_TYPES} the registry tab lists too, so
	 * both agree on which shares belong to the object.
	 *
	 * @var int[]
	 */
	private const SHARE_TYPES = ObjectShareLookup::SHARE_TYPES;

	/**
	 * Maximum nodes inside the object's folder to walk when listing or
	 * collecting shareable files. Matches the provider's bound so deep
	 * object folders don't hammer the share manager.
	 *
	 * @var int
	 */
	private const MAX_NODES = ObjectShareLookup::MAX_NODES;

	/**
	 * Container-backed lookups of the share manager, object folder, entity and user.
	 *
	 * @var ObjectShareLookup
	 */
	private readonly ObjectShareLookup $shares;

	/**
	 * The update-right check and the audit-trail entries of a share change.
	 *
	 * @var ShareChangeAudit
	 */
	private readonly ShareChangeAudit $audit;

	/**
	 * Normalises shares into leaf rows.
	 *
	 * @var ShareLeafRows
	 */
	private readonly ShareLeafRows $leafRows;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger.
	 * @param ContainerInterface|null $container Optional server-container override (tests only).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		?ContainerInterface $container = null,
	) {
		$this->shares   = new ObjectShareLookup(container: $container);
		$this->audit    = new ShareChangeAudit(shares: $this->shares, logger: $logger);
		$this->leafRows = new ShareLeafRows();
	}//end __construct()

	/**
	 * List shares linked to an OR object.
	 *
	 * Walks the object's NC folder (resolved via the H-1 entity-input
	 * branch of {@see FileService::getObjectFolder()}) and
	 * unions shares across the object's files for every relevant share
	 * type, deduplicated by share id.
	 *
	 * @param string $objectUuid Owning object uuid.
	 *
	 * @return array<int,array<string,mixed>> Normalised share rows.
	 *
	 * @throws Exception When the share subsystem is unreachable (503).
	 *
	 * @spec exclude ADR-019 Tier-2 integration link-service facade; the shares-listing contract is owned by the
	 *              integration-shares / generic-integrations capability.
	 *
	 */
	#[\Override]
	public function getLinkedShares(string $objectUuid): array {
		$shareManager = $this->getShareManager();
		$userId       = $this->requireUserId();

		$folder = $this->shares->objectFolder(objectUuid: $objectUuid);
		if ($folder === null) {
			return [];
		}

		$run = new ShareListingRun(manager: $shareManager, sharers: $this->sharersOf(userId: $userId, objectUuid: $objectUuid));

		return $this->rowsIn(run: $run, folder: $folder);
	}//end getLinkedShares()

	/**
	 * The normalised, deduplicated share rows of a folder's first MAX_NODES readable children.
	 *
	 * @param ShareListingRun $run    The share manager, the sharers and the share ids already listed (extended).
	 * @param Folder          $folder The object's folder.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function rowsIn(ShareListingRun $run, Folder $folder): array {
		$rows = [];
		foreach ($this->boundedChildren(folder: $folder) as $node) {
			$rows = array_merge(
				$rows,
				$this->newRowsForNode(run: $run, node: $node)
			);
		}

		return $rows;
	}//end rowsIn()

	/**
	 * The uid of the caller, refused when nobody is logged in.
	 *
	 * @return string The uid.
	 *
	 * @throws Exception 401 when no user is logged in.
	 */
	private function requireUserId(): string {
		$userId = $this->shares->currentUserId();
		if ($userId === null) {
			throw new Exception('No user logged in', 401);
		}

		return $userId;
	}//end requireUserId()

	/**
	 * The first MAX_NODES readable children of a folder.
	 *
	 * @param Folder $folder The object's folder.
	 *
	 * @return array<int, Node> The nodes.
	 */
	private function boundedChildren(Folder $folder): array {
		return array_slice($this->readableChildren(folder: $folder), 0, self::MAX_NODES);
	}//end boundedChildren()

	/**
	 * Whose shares are listed: the caller's, and the app account's when the caller may update the object.
	 *
	 * @param string $userId     The caller's uid.
	 * @param string $objectUuid Owning object uuid.
	 *
	 * @return array<int, string> The sharers' uids.
	 */
	private function sharersOf(string $userId, string $objectUuid): array {
		$sharers = [$userId];
		$systemUserId = $this->systemUserId();
		if ($systemUserId !== null && $this->audit->mayUpdateObject(entity: $this->shares->objectEntity(objectUuid: $objectUuid)) === true) {
			$sharers[] = $systemUserId;
		}

		return $sharers;
	}//end sharersOf()

	/**
	 * The normalised rows of one node's shares not seen before, marking them seen.
	 *
	 * @param ShareListingRun $run  The share manager, the sharers and the share ids already listed (extended).
	 * @param Node            $node The node.
	 *
	 * @return array<int, array<string, mixed>> The new rows.
	 */
	private function newRowsForNode(ShareListingRun $run, Node $node): array {
		$rows = [];
		foreach ($this->sharesOn(run: $run, node: $node) as [$sharer, $share]) {
			$row = $this->leafRows->normalise(share: $share, userId: $sharer);
			if ($row === null || isset($run->seen[$row['shareId']]) === true) {
				continue;
			}

			$run->seen[$row['shareId']] = true;
			$rows[] = $row;
		}

		return $rows;
	}//end newRowsForNode()

	/**
	 * The shares each sharer made of a node, across the supported types, in sharer order.
	 *
	 * A type the share manager fails on is skipped.
	 *
	 * @param ShareListingRun $run  The share manager and the sharers.
	 * @param Node            $node The node.
	 *
	 * @return array<int, array{0: string, 1: IShare}> Each share with the uid of its sharer.
	 */
	private function sharesOn(ShareListingRun $run, Node $node): array {
		$found = [];
		foreach ($run->sharers as $sharer) {
			foreach (self::SHARE_TYPES as $type) {
				foreach ($this->sharesOrNone(fetch: fn (): array => $run->manager->getSharesBy($sharer, $type, $node)) as $share) {
					$found[] = [$sharer, $share];
				}
			}
		}

		return $found;
	}//end sharesOn()

	/**
	 * The shares a lookup returns, or none when the share manager fails on it.
	 *
	 * @param callable(): array<int, IShare> $fetch The lookup.
	 *
	 * @return array<int, IShare> The shares.
	 */
	private function sharesOrNone(callable $fetch): array {
		try {
			return $fetch();
		} catch (Throwable $e) {
			return [];
		}
	}//end sharesOrNone()

	/**
	 * The uid of the app's account, which holds the objects' files and shares them.
	 *
	 * @return string|null The uid, or null when the account cannot be reached.
	 */
	private function systemUserId(): ?string {
		try {
			return $this->shares->lookup(serviceName: FileAccountInterface::class)?->getUser()->getUID();
		} catch (Throwable $e) {
			return null;
		}
	}//end systemUserId()

	/**
	 * Create a share on a file inside the object's folder.
	 *
	 * The target `fileId` MUST resolve to a node within the object's
	 * folder — this is the ownership boundary that keeps OR from
	 * minting shares on arbitrary files. `IManager::newShare()` builds
	 * the prototype, which is then populated and handed to
	 * `IManager::createShare()`.
	 *
	 * @param string     $objectUuid Owning object uuid.
	 * @param ShareDraft $draft      File (must be in the object's folder), share type, recipient,
	 *                               permissions and optional password and expiration.
	 *
	 * @return IShare The created share.
	 *
	 * @throws Exception On missing user (401), file-not-in-folder (404),
	 *                   invalid recipient (400) or share-manager failure.
	 *
	 * @spec exclude ADR-019 Tier-2 integration link-service facade; the create-share contract is owned by the
	 *              integration-shares / generic-integrations capability.
	 */
	#[\Override]
	public function createShare(string $objectUuid, ShareDraft $draft): IShare {
		$shareManager = $this->getShareManager();
		$this->requireUserId();

		$target = $this->shareTarget(objectUuid: $objectUuid, draft: $draft);
		$entity = $this->updatableEntity(objectUuid: $objectUuid);
		$share  = $this->buildShare(request: $target, sharer: $this->requireSystemUserId());

		try {
			$created = $shareManager->createShare($share);
			$this->audit->auditGrant(entity: $entity, share: $created);
			return $created;
		} catch (Throwable $e) {
			throw $this->shareCreationFailed(error: $e);
		}
	}//end createShare()

	/**
	 * The object, refused unless the caller may update it.
	 *
	 * @param string $objectUuid Owning object uuid.
	 *
	 * @return object|null The object entity.
	 *
	 * @throws Exception 403 when the caller may not change the object.
	 */
	private function updatableEntity(string $objectUuid): ?object {
		$entity = $this->shares->objectEntity(objectUuid: $objectUuid);
		if ($this->audit->mayUpdateObject(entity: $entity) === false) {
			throw new Exception('You may not change this object, so you cannot share its files.', 403);
		}

		return $entity;
	}//end updatableEntity()

	/**
	 * The uid of the app's account, refused when it is not available.
	 *
	 * @return string The uid.
	 *
	 * @throws Exception 503 when the account is not available.
	 */
	private function requireSystemUserId(): string {
		$sharer = $this->systemUserId();
		if ($sharer === null) {
			throw new Exception('The OpenRegister account is not available', 503);
		}

		return $sharer;
	}//end requireSystemUserId()

	/**
	 * Log a share manager failure and turn it into a 400.
	 *
	 * @param Throwable $error The failure.
	 *
	 * @return Exception The 400.
	 */
	private function shareCreationFailed(Throwable $error): Exception {
		$this->logger->warning(
			'ShareLinkService::createShare failed: ' . $error->getMessage(),
			['app' => 'openregister']
		);

		return new Exception($error->getMessage(), 400);
	}//end shareCreationFailed()

	/**
	 * The node and share type a draft targets, refused unless the node is in the object's folder and the draft is complete.
	 *
	 * @param string     $objectUuid Owning object uuid.
	 * @param ShareDraft $draft      The draft.
	 *
	 * @return ShareRequest The node to share, the supported type and the draft.
	 *
	 * @throws Exception On file-not-in-folder (404), unsupported type or missing recipient (400).
	 */
	private function shareTarget(string $objectUuid, ShareDraft $draft): ShareRequest {
		$node = $this->resolveNodeInFolder(objectUuid: $objectUuid, fileId: $draft->fileId);
		if ($node === null) {
			throw new Exception('File does not belong to this object', 404);
		}

		$shareType = $this->supportedShareType(draft: $draft);

		if ($draft->lacksRecipient() === true) {
			throw new Exception('shareWith is required for this share type', 400);
		}

		return new ShareRequest(node: $node, shareType: $shareType, draft: $draft);
	}//end shareTarget()

	/**
	 * The draft's share type, when it is one of SHARE_TYPES.
	 *
	 * @param ShareDraft $draft The draft.
	 *
	 * @return value-of<self::SHARE_TYPES> The supported type.
	 *
	 * @throws Exception On an unsupported type (400).
	 */
	private function supportedShareType(ShareDraft $draft): int {
		foreach (self::SHARE_TYPES as $type) {
			if ($type === $draft->shareType) {
				return $type;
			}
		}

		throw new Exception('Unsupported share type', 400);
	}//end supportedShareType()

	/**
	 * Build the share prototype from the draft, made by the app's account.
	 *
	 * @param ShareRequest $request The node, type and draft from shareTarget().
	 * @param string       $sharer  The app account's uid.
	 *
	 * @return IShare The populated, not yet created, share.
	 *
	 * @throws Exception When the expiration date cannot be parsed (400).
	 */
	private function buildShare(ShareRequest $request, string $sharer): IShare {
		$share = $this->getShareManager()->newShare();
		$share->setNode($request->node);
		$share->setShareType($request->shareType);
		$share->setSharedBy($sharer);
		$share->setPermissions($request->draft->permissions());

		$this->applyOptionalFields(share: $share, draft: $request->draft);

		return $share;
	}//end buildShare()

	/**
	 * Set the draft's recipient, password and expiration date on the share, each only when given.
	 *
	 * @param IShare     $share The share being built.
	 * @param ShareDraft $draft The draft.
	 *
	 * @return void
	 *
	 * @throws Exception When the expiration date cannot be parsed (400).
	 */
	private function applyOptionalFields(IShare $share, ShareDraft $draft): void {
		if ($draft->recipient() !== null) {
			$share->setSharedWith($draft->recipient());
		}

		if ($draft->password() !== null) {
			$share->setPassword($draft->password());
		}

		$expiresAt = $draft->expiresAt();
		if ($expiresAt !== null) {
			$share->setExpirationDate($expiresAt);
		}
	}//end applyOptionalFields()

	/**
	 * Revoke a share by id, ownership-checked.
	 *
	 * The share's backing node MUST live inside the object's folder,
	 * otherwise the request is rejected with 404 — this prevents
	 * revoking a share through an unrelated object's endpoint.
	 *
	 * @param string $objectUuid Owning object uuid.
	 * @param string $shareId Share id to revoke.
	 *
	 * @return void
	 *
	 * @throws Exception On missing user (401), or 404 when the share does not exist,
	 *                   lies outside the object's folder or is not the caller's.
	 *
	 * @spec exclude ADR-019 Tier-2 integration link-service facade; the revoke-share contract is owned by the
	 *              integration-shares / generic-integrations capability.
	 */
	#[\Override]
	public function revokeShare(string $objectUuid, string $shareId): void {
		$shareManager = $this->getShareManager();
		$this->requireUserId();

		$share = $this->shareInObjectFolder(objectUuid: $objectUuid, shareId: $shareId);

		$entity = $this->shares->objectEntity(objectUuid: $objectUuid);
		if ($this->mayRevoke(share: $share, entity: $entity) === false) {
			throw new Exception('Share not found', 404);
		}

		$shareManager->deleteShare($share);
		$this->audit->auditRevoke(entity: $entity, share: $share);
	}//end revokeShare()

	/**
	 * The share by id, refused unless its node lives inside the object's folder.
	 *
	 * @param string $objectUuid Owning object uuid.
	 * @param string $shareId    Share id.
	 *
	 * @return IShare The share.
	 *
	 * @throws Exception 404 when the share does not exist or lies outside the object's folder.
	 */
	private function shareInObjectFolder(string $objectUuid, string $shareId): IShare {
		try {
			$share = $this->getShareManager()->getShareById($shareId);
		} catch (Throwable $e) {
			throw new Exception('Share not found', 404);
		}

		$folder = $this->shares->objectFolder(objectUuid: $objectUuid);
		if ($folder === null || $this->shareIsInFolder(share: $share, folder: $folder) === false) {
			throw new Exception('Share not found', 404);
		}

		return $share;
	}//end shareInObjectFolder()

	/**
	 * Whether the caller may revoke the share: their own, or the app account's with the update right.
	 *
	 * Both questions are always asked, in this order. The caller is the session user.
	 *
	 * @param IShare      $share  The share.
	 * @param object|null $entity The object.
	 *
	 * @return bool True when the caller may revoke it.
	 */
	private function mayRevoke(IShare $share, ?object $entity): bool {
		$userId    = $this->shares->currentUserId();
		$isCallers = ($share->getSharedBy() === $userId || $share->getShareOwner() === $userId);
		$isManaged = ($share->getSharedBy() === $this->systemUserId() && $this->audit->mayUpdateObject(entity: $entity) === true);

		return $isCallers === true || $isManaged === true;
	}//end mayRevoke()

	/**
	 * List the files inside an object's folder that can be shared.
	 *
	 * @param string $objectUuid Owning object uuid.
	 *
	 * @return array<int,array<string,mixed>> File descriptors `{fileId, fileName, mimetype, size}`.
	 *
	 * @spec exclude ADR-019 Tier-2 integration link-service facade; the shareable-files listing contract is owned by
	 *              the integration-shares / generic-integrations capability.
	 */
	#[\Override]
	public function getShareableFiles(string $objectUuid): array {
		$folder = $this->shares->objectFolder(objectUuid: $objectUuid);
		if ($folder === null) {
			return [];
		}

		$files = [];
		foreach ($this->boundedChildren(folder: $folder) as $node) {
			if ($node->getType() === \OCP\Files\FileInfo::TYPE_FILE) {
				$files[] = $this->fileDescriptor(node: $node);
			}
		}

		return $files;
	}//end getShareableFiles()

	/**
	 * The descriptor of a shareable file.
	 *
	 * @param Node $node The file.
	 *
	 * @return array{fileId: int, fileName: string, mimetype: string, size: int} The descriptor.
	 */
	private function fileDescriptor(Node $node): array {
		return [
			'fileId' => (int)$node->getId(),
			'fileName' => (string)$node->getName(),
			'mimetype' => (string)$node->getMimetype(),
			'size' => (int)$node->getSize(),
		];
	}//end fileDescriptor()

	/**
	 * Resolve the NC share manager or throw a 503.
	 *
	 * @return IManager
	 *
	 * @throws Exception When the share subsystem is unreachable (503).
	 */
	private function getShareManager(): IManager {
		$manager = $this->shares->lookup(serviceName: 'OCP\\Share\\IManager');
		if (($manager instanceof IManager) === false) {
			throw new Exception('NC share manager is unreachable', 503);
		}

		return $manager;
	}//end getShareManager()

	/**
	 * The folder's children the caller may read, by the file restrictions.
	 *
	 * Fails closed: without the guard nothing is listed.
	 *
	 * @param Folder $folder The folder.
	 *
	 * @return array<int, Node> The readable children.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-every-openregister-file-path-honours-the-restriction-req-pfrr-003
	 */
	private function readableChildren(Folder $folder): array {
		$guard = $this->shares->lookup(serviceName: FileReadRestrictionInterface::class);
		if ($guard === null) {
			return [];
		}

		return $guard->readableNodes(nodes: $folder->getDirectoryListing());
	}//end readableChildren()

	/**
	 * Resolve a file node inside the object's folder by file id.
	 *
	 * @param string $objectUuid Owning object uuid.
	 * @param int $fileId Target file node id.
	 *
	 * @return Node|null Node when present in the folder, else null.
	 */
	private function resolveNodeInFolder(string $objectUuid, int $fileId): ?Node {
		$folder = $this->shares->objectFolder(objectUuid: $objectUuid);
		if ($folder === null) {
			return null;
		}

		return $this->firstNodeWithId(nodes: $this->readableChildren(folder: $folder), nodeId: $fileId);
	}//end resolveNodeInFolder()

	/**
	 * The node with the given id among the first MAX_NODES nodes.
	 *
	 * @param array<int, Node> $nodes  The nodes, in listing order.
	 * @param int              $nodeId The id to find.
	 *
	 * @return Node|null The node, or null when not among the first MAX_NODES.
	 */
	private function firstNodeWithId(array $nodes, int $nodeId): ?Node {
		$count = 0;
		foreach ($nodes as $node) {
			if ($count >= self::MAX_NODES) {
				break;
			}

			$count++;

			if ((int)$node->getId() === $nodeId) {
				return $node;
			}
		}

		return null;
	}//end firstNodeWithId()

	/**
	 * Whether a share's backing node lives inside the given folder.
	 *
	 * @param IShare $share Share to check.
	 * @param Folder $folder Object folder.
	 *
	 * @return bool
	 */
	private function shareIsInFolder(IShare $share, Folder $folder): bool {
		try {
			$node = $share->getNode();
		} catch (Throwable $e) {
			return false;
		}

		$nodeId = (int)$node->getId();
		return $this->firstNodeWithId(nodes: $folder->getDirectoryListing(), nodeId: $nodeId) !== null;
	}//end shareIsInFolder()

}//end class
