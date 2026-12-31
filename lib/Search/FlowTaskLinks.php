<?php

/**
 * OpenRegister FlowTaskLinks
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-11-30-flow-task-search-provider/tasks.md#task-2.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search;

use OCA\OpenRegister\Kernel\Contracts\Core\AppDeepLinksInterface;
use OCP\IURLGenerator;
use Throwable;

/**
 * Where a flow task search result opens: the subject app's own task route, else the task page.
 *
 * Split out of FlowTasksProvider (unit interfacing: its constructor took six parameters).
 *
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
 */
final class FlowTaskLinks {
	/**
	 * Constructor.
	 *
	 * @param IURLGenerator              $urlGenerator The task page link.
	 * @param AppDeepLinksInterface|null $deepLinks    The subject app's own task route, when it registered one (design D-3).
	 */
	public function __construct(
		private readonly IURLGenerator $urlGenerator,
		private readonly ?AppDeepLinksInterface $deepLinks = null,
	) {
	}//end __construct()

	/**
	 * The subject app's own task route when it registered one, else OpenRegister's task page (design D-3).
	 *
	 * A registry that cannot answer falls back to the task page: the link only
	 * decides where the task opens, and the task page checks access itself.
	 *
	 * @param array<string, mixed> $row An inbox row.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
	 */
	public function forRow(array $row): string {
		$url = $this->deepLink(row: $row);
		if ($url !== null && $url !== '') {
			return $url;
		}

		return $this->urlGenerator->linkToRoute('openregister.task.open', ['uuid' => (string) ($row['uuid'] ?? '')]);
	}//end forRow()

	/**
	 * The app's own deep link for a task row, when a resolver is there and the row names its register and schema.
	 *
	 * @param array<string, mixed> $row An inbox row.
	 *
	 * @return string|null The link, or null when there is none.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
	 */
	private function deepLink(array $row): ?string {
		if ($this->deepLinks === null || self::namesNumericIds(row: $row) === false) {
			return null;
		}

		try {
			return $this->deepLinks->resolveTaskUrl(registerId: (int) $row['registerId'], schemaId: (int) $row['schemaId'], taskData: $row);
		} catch (Throwable) {
			return null;
		}
	}//end deepLink()

	/**
	 * Whether a task row names a numeric register id and schema id.
	 *
	 * @param array<string, mixed> $row An inbox row.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
	 */
	private static function namesNumericIds(array $row): bool {
		return is_numeric($row['registerId'] ?? null) === true && is_numeric($row['schemaId'] ?? null) === true;
	}//end namesNumericIds()
}//end class
