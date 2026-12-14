<?php

/**
 * One object a cascade restore looked at, and what it would do with it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deletion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

/**
 * One classified entry of a cascade restore plan.
 *
 * The class is one of {@see CascadeRestoreService::CLASSES}. A relink carries
 * the property and the value it would write back; every other class carries
 * only the reason it is in that class.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
final class CascadeRestoreItem {
	/**
	 * Constructor.
	 *
	 * @param string                $class   Restore, relink, changed, gone, already or forbidden.
	 * @param string                $reason  Why it is in that class, in words.
	 * @param CascadeRestoreSubject $subject The object, as the caller may be shown it.
	 * @param CascadeRelink         $relink  The reference and the write that would put it back; empty for an object that is gone.
	 */
	public function __construct(
		public readonly string $class,
		public readonly string $reason,
		public readonly CascadeRestoreSubject $subject,
		public readonly CascadeRelink $relink=new CascadeRelink(),
	) {
	}//end __construct()

	/**
	 * The item as the preview and restore responses show it.
	 *
	 * The uuid is left out for an object the caller may not read, so the
	 * response never confirms the existence of an object they cannot see.
	 *
	 * @return array<string, mixed> The public shape.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function toArray(): array {
		$item = [
			'reason' => $this->reason,
			'schema' => $this->subject->schema,
		];
		if ($this->subject->visible === true) {
			$item = ['uuid' => $this->subject->uuid] + $item;
		}

		if ($this->relink->property !== null) {
			$item['property'] = $this->relink->property;
		}

		return $item;
	}//end toArray()
}//end class
