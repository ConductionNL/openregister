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
	 * The release's separate arguments of a flow listing after its first two slots, in positional order,
	 * with their defaults; `app` and `applicationSlug` were its first two and are also taken by name.
	 *
	 * @var array<string,mixed>
	 */
	public const RELEASED_DEFAULTS = [
		'organisation'    => null,
		'enabled'         => null,
		'limit'           => 100,
		'offset'          => 0,
		'app'             => null,
		'applicationSlug' => null,
	];

	/**
	 * The selection and page of a listing called the way main or the last release called it.
	 *
	 * Main passes a FlowSelection and a ListQuery. The release passed `$app` and `$applicationSlug` as strings
	 * in those two slots, followed by separate filters and a page, by name or by position. A released filter
	 * or page that was given replaces main's object; otherwise main's object is used as it is.
	 *
	 * @param array{0: FlowSelection|string|null, 1: ListQuery|string|null} $mainSlots The first two arguments: main's
	 *                                                                                selection and page, or the release's
	 *                                                                                `$app` and `$applicationSlug`.
	 * @param array<int|string,mixed>                                       $released  The release's arguments after the
	 *                                                                                first two, by name or position.
	 *
	 * @return array{selection: FlowSelection, query: ListQuery} The selection to apply and the page to read.
	 *
	 * @throws \Error When a released argument is named that the release did not take.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReleasedArguments::read() is the named constructor of the released arguments.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public static function fromRelease(array $mainSlots, array $released): array {
		[$selection, $query] = $mainSlots;
		$values = ReleasedArguments::read(given: $released, defaults: self::RELEASED_DEFAULTS)->all();
		$values['app']             ??= self::positional(slot: $selection);
		$values['applicationSlug'] ??= self::positional(slot: $query);

		return [
			'selection' => self::releasedSelection(selection: $selection, values: $values),
			'query'     => self::releasedQuery(query: $query, values: $values),
		];
	}//end fromRelease()

	/**
	 * The release's positional string in one of the first two slots, null when main's object stands there.
	 *
	 * @param mixed $slot The argument in the slot.
	 *
	 * @return string|null The release's string.
	 */
	private static function positional(mixed $slot): ?string {
		if (is_string($slot) === true) {
			return $slot;
		}

		return null;
	}//end positional()

	/**
	 * Main's selection, unless it was not given or the release's separate filters were.
	 *
	 * @param mixed               $selection The first slot: main's selection, a release string or null.
	 * @param array<string,mixed> $values    The release's arguments (RELEASED_DEFAULTS's keys).
	 *
	 * @return FlowSelection The selection to apply.
	 */
	private static function releasedSelection(mixed $selection, array $values): FlowSelection {
		$filters = [
			'app'             => $values['app'],
			'applicationSlug' => $values['applicationSlug'],
			'organisation'    => $values['organisation'],
			'enabled'         => $values['enabled'],
		];
		if ($selection instanceof self && $filters === array_fill_keys(array_keys($filters), null)) {
			return $selection;
		}

		return new self(...$filters);
	}//end releasedSelection()

	/**
	 * Main's page, unless it was not given or the release's separate page was.
	 *
	 * @param mixed               $query  The second slot: main's page, a release string or null.
	 * @param array<string,mixed> $values The release's arguments (RELEASED_DEFAULTS's keys).
	 *
	 * @return ListQuery The page to read.
	 */
	private static function releasedQuery(mixed $query, array $values): ListQuery {
		if ($query instanceof ListQuery && [$values['limit'], $values['offset']] === [100, 0]) {
			return $query;
		}

		return new ListQuery(limit: $values['limit'], offset: $values['offset']);
	}//end releasedQuery()
}//end class
