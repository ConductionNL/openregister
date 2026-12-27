<?php

/**
 * Who may render a report template: the groups it names, and the organisations it is switched off for.
 *
 * A template may declare
 * `audience: {"groups": ["controllers"], "disabledFor": ["<organisation uuid>"]}`.
 * Without `groups` everyone who can read the template may render it; a user outside every named group
 * may not. A user whose active organisation is in `disabledFor` may not render it either.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * Decides, for the signed-in user, whether a template may be rendered.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
class ReportTemplateAudience {
	/**
	 * Constructor.
	 *
	 * @param IUserSession                      $userSession  The signed-in user.
	 * @param IGroupManager                     $groupManager The user's groups.
	 * @param ActiveOrganisationReaderInterface $organisation The user's active organisation.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly ActiveOrganisationReaderInterface $organisation,
	) {
	}//end __construct()

	/**
	 * Whether the signed-in user may render the template.
	 *
	 * @param array<string, mixed> $template The template.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function allows(array $template): bool {
		$audience = ($template['audience'] ?? null);
		if (in_array(needle: $audience, haystack: [null, [], ''], strict: true) === true) {
			return true;
		}

		// An audience that is not a readable list is refused: it cannot be told who it names, and a typo must not open a sensitive report.
		if (is_array($audience) === false || self::isReadable(audience: $audience) === false) {
			return false;
		}

		return ($this->outsideDisabled(audience: $audience) === true && $this->inGroups(audience: $audience) === true);
	}//end allows()

	/**
	 * Whether the user's active organisation is not among those the audience is disabled for.
	 *
	 * @param array<string, mixed> $audience The audience.
	 *
	 * @return bool
	 */
	private function outsideDisabled(array $audience): bool {
		$disabled = self::names(audience: $audience, key: 'disabledFor');
		return ($disabled === [] || in_array(needle: $this->organisation->activeOrganisationUuid(), haystack: $disabled, strict: true) === false);
	}//end outsideDisabled()

	/**
	 * Whether the audience names no group, or the user is in one of the groups it names.
	 *
	 * @param array<string, mixed> $audience The audience.
	 *
	 * @return bool
	 */
	private function inGroups(array $audience): bool {
		$groups = self::names(audience: $audience, key: 'groups');
		if ($groups === []) {
			return true;
		}

		$user = $this->userSession->getUser();
		return ($user !== null && array_intersect($groups, $this->groupManager->getUserGroupIds($user)) !== []);
	}//end inGroups()

	/**
	 * Refuse the render when the signed-in user is outside the template's audience.
	 *
	 * @param array<string, mixed> $template The template.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the user may not render the template.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function assertAllowed(array $template): void {
		if ($this->allows(template: $template) === false) {
			throw new NotAuthorizedException(message: 'You may not render this report template.');
		}
	}//end assertAllowed()

	/**
	 * Whether `groups` and `disabledFor`, where given, are lists of text.
	 *
	 * @param array<string, mixed> $audience The audience.
	 *
	 * @return bool
	 */
	private static function isReadable(array $audience): bool {
		foreach (['groups', 'disabledFor'] as $key) {
			if (self::isTextList(value: ($audience[$key] ?? null)) === false) {
				return false;
			}
		}

		return true;
	}//end isReadable()

	/**
	 * Whether a value is absent or a list of text.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private static function isTextList(mixed $value): bool {
		return ($value === null || (is_array($value) === true && count(array_filter($value, 'is_string')) === count($value)));
	}//end isTextList()

	/**
	 * The non-empty names listed under a key of the audience.
	 *
	 * @param array<string, mixed> $audience The audience.
	 * @param string               $key      `groups` or `disabledFor`.
	 *
	 * @return array<int, string>
	 */
	private static function names(array $audience, string $key): array {
		$listed = ($audience[$key] ?? []);
		if (is_array($listed) === false) {
			return [];
		}

		return array_values(array_filter(array_map('strval', array_filter($listed, 'is_scalar')), static fn (string $name): bool => $name !== ''));
	}//end names()
}//end class
