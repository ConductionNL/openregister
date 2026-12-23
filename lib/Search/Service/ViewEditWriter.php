<?php

/**
 * OpenRegister ViewEditWriter
 *
 * Builds and revises saved-view entities from an edit, and logs a failed write.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/saved-search-views/spec.md#requirement-views-persist-a-validated-presentation-config-req-view-pres-01
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service;

use Exception;
use OCA\OpenRegister\Search\Db\View;
use Psr\Log\LoggerInterface;

/**
 * Applies an edit to a view entity.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @spec openspec/specs/saved-search-views/spec.md#requirement-views-persist-a-validated-presentation-config-req-view-pres-01
 */
class ViewEditWriter {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger for error tracking
	 *
	 * @return void
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * A new, unsaved view entity carrying an edit's definition and audience; nobody favours it yet.
	 *
	 * @param ViewEdit $edit The definition and audience of the new view.
	 *
	 * @return View
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-views-persist-a-validated-presentation-config-req-view-pres-01
	 */
	public function newView(ViewEdit $edit): View {
		$definition = $edit->definition;
		$audience = $edit->audience;

		$view = new View();
		$view->setName($definition->name);
		$view->setDescription($definition->description);
		$view->setOwner($audience->owner);
		$view->setIsPublic($audience->isPublic);
		$view->setIsDefault($audience->isDefault);
		$view->setQuery($definition->query);
		$view->setPresentation($definition->presentation);
		$view->setFavoredBy([]);
		$view->setSharedWith(array_values($audience->sharedWith ?? []));
		return $view;
	}//end newView()

	/**
	 * Write an edit onto a stored view.
	 *
	 * A null presentation, sharedWith or favoredBy leaves the stored value, so a PATCH that
	 * does not mention it cannot silently wipe it. The owner is not written: it only selects
	 * the view. The group shares are validated by the caller.
	 *
	 * @param View     $view The stored view.
	 * @param ViewEdit $edit The edit.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-views-persist-a-validated-presentation-config-req-view-pres-01
	 */
	public function revise(View $view, ViewEdit $edit): void {
		$definition = $edit->definition;
		$view->setName($definition->name);
		$view->setDescription($definition->description);
		$view->setQuery($definition->query);
		if ($definition->presentation !== null) {
			$view->setPresentation($definition->presentation);
		}

		$view->setIsPublic($edit->audience->isPublic);
		$view->setIsDefault($edit->audience->isDefault);
		if ($edit->audience->sharedWith !== null) {
			$view->setSharedWith(array_values($edit->audience->sharedWith));
		}

		if ($edit->favoredBy !== null) {
			$view->setFavoredBy($edit->favoredBy);
		}
	}//end revise()

	/**
	 * Run a write, logging and rethrowing whatever it throws.
	 *
	 * @param string   $what What the write does, for the log line (e.g. "creating view").
	 * @param callable $work The write.
	 *
	 * @return mixed What the write returns.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-views-persist-a-validated-presentation-config-req-view-pres-01
	 */
	public function logged(string $what, callable $work): mixed {
		try {
			return $work();
		} catch (Exception $e) {
			// Log error for debugging and monitoring.
			$this->logger->error(
				message: '[ViewService] Error ' . $what . ': ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			throw $e;
		}
	}//end logged()
}//end class
