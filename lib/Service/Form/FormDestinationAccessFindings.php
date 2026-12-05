<?php

/**
 * Findings about a form's destination itself: staging, or closed to the form's audience.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-openregister-must-judge-a-forms-mapping-against-its-destination-schema
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

use OCA\OpenRegister\Db\Schema;
use OCP\IL10N;

/**
 * The destination family of FormDestinationValidator's findings.
 *
 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-openregister-must-judge-a-forms-mapping-against-its-destination-schema
 */
final class FormDestinationAccessFindings {

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translations, for findings an author reads.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {

	}//end __construct()

	/**
	 * Findings about the destination itself: staging, or closed to the form's audience.
	 *
	 * A `portal-system` audience skips the create check: the portal writes for
	 * the organisation, so the schema's create rule is not what admits it.
	 *
	 * @param Schema $schema   The destination schema.
	 * @param string $audience `public`, `authenticated`, `portal-system`, or empty for an internal form.
	 *
	 * @return array<int, array{property: string, code: string, message: string}>
	 *
	 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-openregister-must-judge-a-forms-mapping-against-its-destination-schema
	 */
	public function findings(Schema $schema, string $audience): array {
		$findings = [];
		if (($schema->getConfiguration()['staging'] ?? false) === true) {
			$findings[] = $this->stagingFinding(slug: (string)$schema->getSlug());
		}

		if ($audience === '' || $audience === FormDestinationValidator::AUDIENCE_PORTAL_SYSTEM) {
			return $findings;
		}

		if ($this->grantsCreateTo(schema: $schema, audience: $audience) === false) {
			$findings[] = $this->closedFinding(slug: (string)$schema->getSlug(), audience: $audience);
		}

		return $findings;
	}//end findings()

	/**
	 * The finding for a staging schema used as a destination.
	 *
	 * @param string $slug The schema's slug.
	 *
	 * @return array{property: string, code: string, message: string}
	 */
	private function stagingFinding(string $slug): array {
		return (new FormFinding(
			property: '',
			code: FormDestinationValidator::DESTINATION_IS_STAGING,
			message: $this->l10n->t(
				'Schema "%1$s" is marked as a staging object. A form submits into the object a person works on, not into a layer before it.',
				[$slug]
			)
		))->toArray();
	}//end stagingFinding()

	/**
	 * The finding for a destination that does not let the form's audience create.
	 *
	 * @param string $slug     The schema's slug.
	 * @param string $audience `public` or `authenticated`.
	 *
	 * @return array{property: string, code: string, message: string}
	 */
	private function closedFinding(string $slug, string $audience): array {
		return (new FormFinding(
			property: '',
			code: FormDestinationValidator::DESTINATION_NOT_PUBLIC,
			message: $this->l10n->t('Schema "%1$s" does not let a %2$s visitor create objects, so this form could never be submitted.', [$slug, $audience])
		))->toArray();
	}//end closedFinding()

	/**
	 * Whether the schema lets the audience create objects.
	 *
	 * An empty authorization block is open to everyone; a non-empty one is
	 * default-deny per action, the same rule the save path applies.
	 *
	 * @param Schema $schema   The destination schema.
	 * @param string $audience `public` or `authenticated`.
	 *
	 * @return bool True when granted.
	 */
	private function grantsCreateTo(Schema $schema, string $audience): bool {
		$authorization = ($schema->getAuthorization() ?? []);
		if ($authorization === []) {
			return true;
		}

		$accepted = $this->acceptedGroups(audience: $audience);
		foreach ((array)($authorization['create'] ?? []) as $entry) {
			if (in_array($this->groupOf(entry: $entry), $accepted, true) === true) {
				return true;
			}
		}

		return false;
	}//end grantsCreateTo()

	/**
	 * The create grants that serve an audience: `public`, and for an authenticated audience also `authenticated`.
	 *
	 * @param string $audience `public` or `authenticated`.
	 *
	 * @return array<int, string> The groups.
	 */
	private function acceptedGroups(string $audience): array {
		$accepted = ['public'];
		if ($audience === 'authenticated') {
			$accepted[] = 'authenticated';
		}

		return $accepted;
	}//end acceptedGroups()

	/**
	 * The group a create grant names: the entry itself, or its `group`; null when that is not a string.
	 *
	 * @param mixed $entry The grant entry.
	 *
	 * @return string|null The group.
	 */
	private function groupOf(mixed $entry): ?string {
		$group = $entry;
		if (is_array($entry) === true) {
			$group = ($entry['group'] ?? null);
		}

		if (is_string($group) === true) {
			return $group;
		}

		return null;
	}//end groupOf()
}//end class
