<?php

/**
 * Serves what a view link opens: the view's live objects, as its minter sees them.
 *
 * Split out of AccessLinkReader. The search runs as the account that minted
 * the link, so the view never shows more than that account could see, and
 * every object it finds is projected through the same AccessLinkProjector as a
 * single-object link.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/public-access-links/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\Sharing;

use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AccessLinkInterface;
use OCP\IUser;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads a view link's results as its minter.
 *
 * @spec openspec/specs/public-access-links/spec.md#requirement-a-publication-link-opens-one-object-view-or-file-as-its-own-principal-req-abl-001
 */
class AccessLinkViewReader {

	/**
	 * The most objects a view link serves in one answer.
	 *
	 * @var int
	 */
	private const MAX_VIEW_OBJECTS = 200;


	/**
	 * Constructor.
	 *
	 * @param AccessLinkReaderSources $sources   The object search path and the optional user manager.
	 * @param AccessLinkProjector     $projector Reduces each found object to what a link may publish.
	 * @param LoggerInterface         $logger    PSR logger.
	 */
	public function __construct(
		private readonly AccessLinkReaderSources $sources,
		private readonly AccessLinkProjector $projector,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()
	/**
	 * The objects a view link serves, each filtered.
	 *
	 * @param AccessLinkInterface $link The link.
	 *
	 * @return array<string, mixed>|null The body, or null when the view is gone.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-publication-link-opens-one-object-view-or-file-as-its-own-principal-req-abl-001
	 */
	public function read(AccessLinkInterface $link): ?array {
		$results = $this->viewResultsOf(link: $link);
		if ($results === null) {
			return null;
		}

		$rows = $this->projectLive(candidates: $results);

		return ['results' => $rows, 'total' => count($rows)];
	}//end read()

	/**
	 * The rows of a view link's view, or null when the view or its minter is gone.
	 *
	 * @param AccessLinkInterface $link The link.
	 *
	 * @return array<int|string, mixed>|null The search results, or null.
	 */
	private function viewResultsOf(AccessLinkInterface $link): ?array {
		$viewId = trim((string)$link->getSubjectId());
		if ($viewId === '') {
			return null;
		}

		$minter = $this->minterOf(link: $link);
		if ($minter === null) {
			return null;
		}

		return $this->viewResults(minter: $minter, viewId: $viewId);
	}//end viewResultsOf()

	/**
	 * The rows of a view, read as the account that minted the link, or null when it no longer resolves.
	 *
	 * @param IUser  $minter The account that minted the link.
	 * @param string $viewId The view.
	 *
	 * @return array<int|string, mixed>|null The search results, or null.
	 */
	private function viewResults(IUser $minter, string $viewId): ?array {
		try {
			$results = $this->searchAsMinter(minter: $minter, viewId: $viewId);
		} catch (Throwable $missing) {
			$this->logger->info(
				'[AccessLinkReader] Access-link view no longer resolves: ' . $missing->getMessage()
			);
			return null;
		}

		if (is_array($results) === false) {
			return null;
		}

		return $results;
	}//end viewResults()

	/**
	 * Search a view as the account that minted the link.
	 *
	 * The rows are resolved as the account that minted the link, with its own
	 * read rules and organisation, so a link never serves more than its minter
	 * may read. `viewScopeRequired: true` keeps the view a hard bound: every
	 * way of failing to apply it throws, which the caller turns into "this
	 * link no longer resolves".
	 *
	 * @param IUser  $minter The account that minted the link.
	 * @param string $viewId The view.
	 *
	 * @return mixed The search results.
	 */
	private function searchAsMinter(IUser $minter, string $viewId): mixed {
		return $this->sources->objects->runAs(
			$minter,
			fn () => $this->sources->objects->searchObjects(
				query: ['_limit' => self::MAX_VIEW_OBJECTS],
				_rbac: true,
				_multitenancy: true,
				options: new SearchOptions(views: [$viewId], viewScopeRequired: true)
			)
		);
	}//end searchAsMinter()

	/**
	 * The published projection of every live object among the candidates.
	 *
	 * @param array<int|string, mixed> $candidates The search results.
	 *
	 * @return array<int, array<string, mixed>> The projections.
	 */
	private function projectLive(array $candidates): array {
		$rows = [];
		foreach ($candidates as $candidate) {
			if ($candidate instanceof ObjectEntity === false || $candidate->isSoftDeleted() === true) {
				continue;
			}

			$rows[] = $this->projector->project(object: $candidate);
		}

		return $rows;
	}//end projectLive()

	/**
	 * The enabled account that minted a link, or null when it no longer resolves.
	 *
	 * @param AccessLinkInterface $link The link.
	 *
	 * @return IUser|null
	 */
	private function minterOf(AccessLinkInterface $link): ?IUser {
		$uid = trim((string)$link->getCreatedBy());

		$minter = null;
		if ($uid !== '') {
			$minter = $this->sources->users?->get($uid);
		}

		if ($minter === null || $minter->isEnabled() === false) {
			$this->logger->info('[AccessLinkReader] The account that minted a view link no longer resolves; serving nothing.');
			return null;
		}

		return $minter;
	}//end minterOf()

}//end class
