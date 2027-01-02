<?php

/**
 * Carries the shares and system tags of moved documents to their copies.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCP\Files\Node;
use OCP\Share\IShare;
use RuntimeException;

/**
 * The share and tag step of a document store move: every user, group and link share is
 * recreated on the copy (a link keeps its token) and the system tags are copied.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class DocumentShareCarrier {

	/**
	 * The share types the move recreates.
	 */
	private const SHARE_TYPES = [IShare::TYPE_USER, IShare::TYPE_GROUP, IShare::TYPE_LINK];

	/**
	 * The system tag object type of a file.
	 */
	private const TAG_TYPE = 'files';

	/**
	 * Constructor.
	 *
	 * @param DocumentStoreMovePlatform $platform Shares and system tags.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		private readonly DocumentStoreMovePlatform $platform,
	) {
	}//end __construct()

	/**
	 * Recreate every user, group and link share and copy the system tags.
	 *
	 * Every share is read first: a password-protected link share refuses the
	 * register before anything is created. A link share keeps its token, so the
	 * public link a reader holds serves the copy.
	 *
	 * @param list<array{0: Node, 1: Node}> $pairs   Old node => its verified copy.
	 * @param DocumentMoveOutcome           $outcome Counts and refusals.
	 *
	 * @return int The shares recreated.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function recreateShares(array $pairs, DocumentMoveOutcome $outcome): int {
		$plans = $this->planShares(pairs: $pairs, outcome: $outcome);
		if ($outcome->isRefused() === true) {
			return 0;
		}

		$created = $this->createShares(plans: $plans, outcome: $outcome);
		foreach ($pairs as [$old, $new]) {
			$this->copyTags(oldId: (int)$old->getId(), newId: (int)$new->getId());
		}

		return $created;
	}//end recreateShares()

	/**
	 * Read every share of the old nodes; a password-protected link refuses the register.
	 *
	 * @param list<array{0: Node, 1: Node}> $pairs   Old node => its verified copy.
	 * @param DocumentMoveOutcome           $outcome Refused on a password-protected link.
	 *
	 * @return list<array{0: IShare, 1: Node, 2: Node}> Share, its new node, its old node.
	 */
	private function planShares(array $pairs, DocumentMoveOutcome $outcome): array {
		$plans = [];
		foreach ($pairs as $pair) {
			array_push($plans, ...$this->planNodeShares(pair: $pair, outcome: $outcome));
		}

		return $plans;
	}//end planShares()

	/**
	 * Read the shares of one old node; a password-protected link refuses the register.
	 *
	 * @param array{0: Node, 1: Node} $pair    Old node and its verified copy.
	 * @param DocumentMoveOutcome     $outcome Refused on a password-protected link.
	 *
	 * @return list<array{0: IShare, 1: Node, 2: Node}> Share, its new node, its old node.
	 */
	private function planNodeShares(array $pair, DocumentMoveOutcome $outcome): array {
		[$old, $new] = $pair;
		$plans = [];
		foreach ($this->sharesOf(node: $old) as $share) {
			if ($this->isPasswordLink(share: $share) === true) {
				$outcome->refuse(reason: sprintf(
					'%s: published through a password-protected link, whose password cannot be carried over.',
					$old->getPath()
				));
				continue;
			}

			$plans[] = [$share, $new, $old];
		}

		return $plans;
	}//end planNodeShares()

	/**
	 * Recreate the planned shares; one that fails refuses the register.
	 *
	 * @param list<array{0: IShare, 1: Node, 2: Node}> $plans   Share, its new node, its old node.
	 * @param DocumentMoveOutcome                      $outcome Refused when a share fails.
	 *
	 * @return int The shares recreated.
	 */
	private function createShares(array $plans, DocumentMoveOutcome $outcome): int {
		$created = 0;
		foreach ($plans as [$share, $new, $old]) {
			try {
				$this->recreateShare(share: $share, node: $new);
				$created++;
			} catch (\Throwable $e) {
				$outcome->refuse(reason: sprintf('%s: the share could not be recreated: %s', $old->getPath(), $e->getMessage()));
			}
		}

		return $created;
	}//end createShares()

	/**
	 * Whether a share is a link share protected by a password.
	 *
	 * @param IShare $share The share.
	 *
	 * @return bool
	 */
	private function isPasswordLink(IShare $share): bool {
		return (int)$share->getShareType() === IShare::TYPE_LINK && (string)$share->getPassword() !== '';
	}//end isPasswordLink()

	/**
	 * Count a node's shares in a dry run and name a password-protected link.
	 *
	 * @param Node                $node    The node.
	 * @param DocumentMoveOutcome $outcome Counts and refusals.
	 *
	 * @return void
	 */
	public function surveyShares(Node $node, DocumentMoveOutcome $outcome): void {
		foreach ($this->sharesOf(node: $node) as $share) {
			$outcome->shares++;
			if ($this->isPasswordLink(share: $share) === true) {
				$outcome->refuse(reason: sprintf('%s: published through a password-protected link.', $node->getPath()));
			}
		}
	}//end surveyShares()

	/**
	 * The user, group and link shares of a node.
	 *
	 * @param Node $node The node.
	 *
	 * @return list<IShare>
	 */
	private function sharesOf(Node $node): array {
		$found = [];
		foreach (self::SHARE_TYPES as $type) {
			foreach ($this->platform->sharing->shares->getSharesBy(DocumentStore::ACCOUNT, $type, $node, true, -1) as $share) {
				$found[] = $share;
			}
		}

		return $found;
	}//end sharesOf()

	/**
	 * Recreate one share on the copy, then remove the old one; a link keeps its token.
	 *
	 * @param IShare $share The old share.
	 * @param Node   $node  The copy.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When a link share cannot keep its token.
	 */
	private function recreateShare(IShare $share, Node $node): void {
		$created = $this->platform->sharing->shares->createShare($this->shareLike(share: $share, node: $node));
		$this->platform->sharing->shares->deleteShare($share);
		if ((int)$share->getShareType() === IShare::TYPE_LINK) {
			$this->keepToken(share: $share, created: $created);
		}
	}//end recreateShare()

	/**
	 * A new, unsaved share on the copy with the old share's type, people, permissions and settings.
	 *
	 * @param IShare $share The old share.
	 * @param Node   $node  The copy.
	 *
	 * @return IShare
	 */
	private function shareLike(IShare $share, Node $node): IShare {
		$new = $this->platform->sharing->shares->newShare();
		$new->setNode($node);
		$new->setShareType($share->getShareType());
		$new->setSharedBy($share->getSharedBy());
		$new->setShareOwner($share->getShareOwner());
		$new->setPermissions($share->getPermissions());
		if ($share->getSharedWith() !== null) {
			$new->setSharedWith($share->getSharedWith());
		}

		self::copySettings(from: $share, to: $new);
		return $new;
	}//end shareLike()

	/**
	 * Copy a share's expiry, label, note and download setting onto another share.
	 *
	 * @param IShare $from The old share.
	 * @param IShare $to   The new share.
	 *
	 * @return void
	 */
	private static function copySettings(IShare $from, IShare $to): void {
		$to->setExpirationDate($from->getExpirationDate());
		$to->setLabel($from->getLabel());
		$to->setNote($from->getNote());
		$to->setHideDownload($from->getHideDownload());
	}//end copySettings()

	/**
	 * Give a recreated link share the old share's token, so a reader's public link keeps working.
	 *
	 * @param IShare $share   The old link share.
	 * @param IShare $created The recreated link share.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the link cannot keep its token.
	 */
	private function keepToken(IShare $share, IShare $created): void {
		$token = (string)$share->getToken();
		if ((string)$created->getToken() !== $token) {
			$created->setToken($token);
			$created = $this->platform->sharing->shares->updateShare($created);
		}

		if ((string)$created->getToken() !== $token) {
			throw new RuntimeException(sprintf('the link could not keep its token; it is now %s', (string)$created->getToken()));
		}
	}//end keepToken()

	/**
	 * Copy a node's system tags to its copy.
	 *
	 * @param int $oldId The node.
	 * @param int $newId Its copy.
	 *
	 * @return void
	 */
	private function copyTags(int $oldId, int $newId): void {
		$tags = $this->platform->sharing->tags->getTagIdsForObjects([(string)$oldId], self::TAG_TYPE);
		$tagIds = ($tags[(string)$oldId] ?? ($tags[$oldId] ?? []));
		if ($tagIds !== []) {
			$this->platform->sharing->tags->assignTags((string)$newId, self::TAG_TYPE, $tagIds);
		}
	}//end copyTags()
}//end class
