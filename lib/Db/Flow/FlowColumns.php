<?php

/**
 * FlowColumns: the column restrictions of a flow selection.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Flow;

/**
 * The owning app, virtual-app slug, organisation, flow slug and configuration a selection is limited to.
 * A null or empty field does not restrict.
 *
 * @spec openspec/specs/flow-storage/spec.md
 */
final class FlowColumns {

	/**
	 * Constructor.
	 *
	 * @param string|null $app             Restrict to one owning app id.
	 * @param string|null $applicationSlug Restrict to one OpenBuild virtual-app slug.
	 * @param string|null $organisation    Restrict to one organisation uuid.
	 * @param string|null $slug            Restrict to one flow slug.
	 * @param string|null $configuration   Restrict to the flows of one configuration.
	 */
	public function __construct(
		public readonly string|null $app = null,
		public readonly string|null $applicationSlug = null,
		public readonly string|null $organisation = null,
		public readonly string|null $slug = null,
		public readonly string|null $configuration = null,
	) {
	}//end __construct()

	/**
	 * The non-empty column restrictions, in the order the queries apply them.
	 *
	 * @return array<string, string> Column to value.
	 *
	 * @spec openspec/specs/flow-storage/spec.md
	 */
	public function values(): array {
		$values = [
			'app' => $this->app,
			'application_slug' => $this->applicationSlug,
			'organisation' => $this->organisation,
			'slug' => $this->slug,
			'configuration' => $this->configuration,
		];

		return array_filter($values, static fn (?string $value): bool => $value !== null && $value !== '');
	}//end values()
}//end class
