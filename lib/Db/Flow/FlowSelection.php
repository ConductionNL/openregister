<?php

/**
 * FlowSelection: which stored flows a listing or a count covers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Flow;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ReleasedArguments;

/**
 * Which flows a listing or count covers. A null or empty field does not restrict.
 *
 * @spec openspec/specs/flow-storage/spec.md
 */
final class FlowSelection {

	/**
	 * Constructor.
	 *
	 * @param string|null $app             Restrict to one owning app id.
	 * @param string|null $applicationSlug Restrict to one OpenBuild virtual-app slug.
	 * @param string|null $organisation    Restrict to one organisation uuid.
	 * @param bool|null   $enabled         Restrict to enabled or disabled flows.
	 * @param FlowViewer|null $viewer       Restrict to the flows this caller may see; null for no restriction.
	 * @param bool        $sharedOnly      Only flows shared with the viewer, not their own.
	 * @param string|null $slug            Restrict to one flow slug.
	 * @param string|null $configuration   Restrict to the flows of one configuration.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Parameter object: each flag is a named readonly field, the remedy this rule asks for.
	 */
	public function __construct(
		public readonly ?string $app = null,
		public readonly ?string $applicationSlug = null,
		public readonly ?string $organisation = null,
		public readonly ?bool $enabled = null,
		public readonly ?FlowViewer $viewer = null,
		public readonly bool $sharedOnly = false,
		public readonly ?string $slug = null,
		public readonly ?string $configuration = null,
	) {
	}//end __construct()

	/**
	 * The non-empty column restrictions, in the order the queries apply them.
	 *
	 * @return array<string, string> Column to value.
	 *
	 * @spec openspec/specs/flow-storage/spec.md
	 */
	public function columnValues(): array {
		$values = [
			'app' => $this->app,
			'application_slug' => $this->applicationSlug,
			'organisation' => $this->organisation,
			'slug' => $this->slug,
			'configuration' => $this->configuration,
		];

		return array_filter($values, static fn (?string $value): bool => $value !== null && $value !== '');
	}//end columnValues()
	/**
	 * The selection and page of a listing called the way main or the last release called it.
	 *
	 * Main passes a FlowSelection and a ListQuery. The release passed `$app` and `$applicationSlug` as strings
	 * in those two slots, followed by separate filters and a page, by name or by position. A released filter
	 * or page that was given replaces main's object; otherwise main's object is used as it is.
	 *
	 * @param FlowSelection|string|null $selection Main's selection, or the release's positional `$app`.
	 * @param ListQuery|string|null     $query     Main's page, or the release's positional `$applicationSlug`.
	 * @param array<int|string,mixed>   $released  The release's arguments after the first two, by name or position.
	 * @param array<string,mixed>       $defaults  The release's argument names in positional order, with their defaults
	 *                                             (`organisation`, `enabled`, `limit`, `offset`, `app`, `applicationSlug`).
	 *
	 * @return array{selection: FlowSelection, query: ListQuery} The selection to apply and the page to read.
	 *
	 * @throws \Error When a released argument is named that the release did not take.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReleasedArguments::read() is the named constructor of the released arguments.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public static function fromRelease(
		FlowSelection|string|null $selection,
		ListQuery|string|null $query,
		array $released,
		array $defaults,
	): array {
		$values = ReleasedArguments::read(given: $released, defaults: $defaults)->all();
		if (is_string($selection) === true || $selection === null) {
			$values['app'] ??= $selection;
			$selection       = null;
		}

		if (is_string($query) === true || $query === null) {
			$values['applicationSlug'] ??= $query;
			$query                       = null;
		}

		$filters = [
			'app'             => $values['app'],
			'applicationSlug' => $values['applicationSlug'],
			'organisation'    => $values['organisation'],
			'enabled'         => $values['enabled'],
		];
		if ($selection === null || $filters !== array_fill_keys(array_keys($filters), null)) {
			$selection = new self(...$filters);
		}

		if ($query === null || [$values['limit'], $values['offset']] !== [100, 0]) {
			$query = new ListQuery(limit: $values['limit'], offset: $values['offset']);
		}

		return ['selection' => $selection, 'query' => $query];
	}//end fromRelease()
}//end class
