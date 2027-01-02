<?php

/**
 * ObjectDetailSection: the named section an object-detail action link opens on.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Notification
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

/**
 * The one rule for the optional `section` of an `object-detail` action target,
 * shared by the schema save and the dispatcher.
 *
 * A section is the id of a part of the object page, such as `pub-tables`. The
 * link carries it as the `section` query parameter, so the page can scroll to
 * it after it has loaded.
 *
 * @spec openspec/changes/notification-link-section/specs/notificatie-engine/spec.md#requirement-an-object-detail-link-can-open-on-a-section
 */
final class ObjectDetailSection {

	/**
	 * The query parameter the link carries the section in.
	 */
	public const PARAMETER = 'section';

	/**
	 * A section id: lowercase letters, digits and dashes, starting with a letter or digit.
	 */
	private const PATTERN = '/^[a-z0-9][a-z0-9-]{0,63}\z/';

	/**
	 * Whether a declared section is a valid section id.
	 *
	 * @param mixed $section The declared `section` value.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/notification-link-section/specs/notificatie-engine/spec.md#requirement-an-object-detail-link-can-open-on-a-section
	 */
	public function accepts(mixed $section): bool {
		return is_string($section) === true && preg_match(self::PATTERN, $section) === 1;
	}//end accepts()

	/**
	 * Whether an action target is an object-detail target that names an invalid section.
	 *
	 * A target that names no section, or is not an object-detail target, is never refused here.
	 *
	 * @param array<string, mixed> $target The action target, already known to have a valid kind.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/notification-link-section/specs/notificatie-engine/spec.md#requirement-an-object-detail-link-can-open-on-a-section
	 */
	public function refuses(array $target): bool {
		if (($target['kind'] ?? null) !== 'object-detail' || array_key_exists(self::PARAMETER, $target) === false) {
			return false;
		}

		return $this->accepts(section: $target[self::PARAMETER]) === false;
	}//end refuses()

	/**
	 * The schema-save errors for a target that names an invalid section; none otherwise.
	 *
	 * @param array<string, mixed> $target The action target, already known to have a valid kind.
	 * @param string               $where  Diagnostic prefix naming the rule and the action index.
	 *
	 * @return array<int, array{code: string, message: string}>
	 *
	 * @spec openspec/changes/notification-link-section/specs/notificatie-engine/spec.md#requirement-an-object-detail-link-can-open-on-a-section
	 */
	public function targetErrors(array $target, string $where): array {
		if ($this->refuses(target: $target) === false) {
			return [];
		}

		return [
			[
				'code'    => 'notification-action-bad-target',
				'message' => $where.' target.section must be a section id of lowercase letters, digits and dashes.',
			],
		];
	}//end targetErrors()

	/**
	 * The link with the target's section added, or the link unchanged when the target names none.
	 *
	 * The parameter goes into the part of the link the page's router reads: after
	 * the `#` for a hash route, else into the query.
	 *
	 * @param string               $url    The object page link.
	 * @param array<string, mixed> $target The action target.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/notification-link-section/specs/notificatie-engine/spec.md#requirement-an-object-detail-link-can-open-on-a-section
	 */
	public function addTo(string $url, array $target): string {
		$section = ($target[self::PARAMETER] ?? null);
		if ($this->accepts(section: $section) === false) {
			return $url;
		}

		$routed = strstr($url, '#');
		if ($routed === false) {
			$routed = $url;
		}

		$separator = '?';
		if (str_contains($routed, '?') === true) {
			$separator = '&';
		}

		return $url.$separator.self::PARAMETER.'='.$section;
	}//end addTo()
}//end class
