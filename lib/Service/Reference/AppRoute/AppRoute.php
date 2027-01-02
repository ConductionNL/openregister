<?php

/**
 * OpenRegister App Route
 *
 * One reversible route an app declares: a deep link template, a detail page
 * route or a page route, compiled to an anchored pattern.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Reference\AppRoute
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Reference\AppRoute;


/**
 * One compiled app route.
 *
 * An object route names the object through its `identifier` placeholder and
 * binds register and schema either to literal slugs or to path parameters.
 * A page route names no object and yields a page card.
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
 */
final class AppRoute {

	public const KIND_OBJECT = 'object';
	public const KIND_PAGE   = 'page';

	public const SOURCE_DEEP_LINK = 'deepLink';
	public const SOURCE_DETAIL    = 'detail';
	public const SOURCE_PAGE      = 'page';

	/**
	 * Constructor.
	 *
	 * @param string             $appId        The app that declares the route.
	 * @param string             $kind         KIND_OBJECT or KIND_PAGE.
	 * @param string             $source       Which declaration produced it.
	 * @param string             $pattern      Anchored regex over the path below the web root.
	 * @param array<int, string> $params       Placeholder names, in capture-group order.
	 * @param string|null        $identifier   The placeholder that names the object.
	 * @param string|null        $registerSlug Literal register slug, when not a path parameter.
	 * @param string|null        $schemaSlug   Literal schema slug, when not a path parameter.
	 * @param string|null        $pageId       The manifest page id, for page and detail routes.
	 * @param string|null        $title        The page's title as the manifest declares it, for a page card.
	 * @param string|null        $icon         The page's icon as the manifest declares it, for a page card.
	 * @param string|null        $permission   The permission the page declares, for a page card.
	 *
	 * @SuppressWarnings(PHPMD.ExcessiveParameterList) A readonly value object: each parameter is one named, optional field of the cached route.
	 */
	public function __construct(
		public readonly string $appId,
		public readonly string $kind,
		public readonly string $source,
		public readonly string $pattern,
		public readonly array $params,
		public readonly ?string $identifier=null,
		public readonly ?string $registerSlug=null,
		public readonly ?string $schemaSlug=null,
		public readonly ?string $pageId=null,
		public readonly ?string $title=null,
		public readonly ?string $icon=null,
		public readonly ?string $permission=null,
	) {
	}//end __construct()

	/**
	 * The route as a plain array, for the distributed cache.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
	 */
	public function toArray(): array {
		return get_object_vars($this);
	}//end toArray()

	/**
	 * A route read back from its cached array.
	 *
	 * @param array<string, mixed> $data The array toArray() wrote.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
	 */
	public static function fromArray(array $data): self {
		return new self(
			appId: (string)$data['appId'],
			kind: (string)$data['kind'],
			source: (string)$data['source'],
			pattern: (string)$data['pattern'],
			params: array_values(array_map('strval', (array)$data['params'])),
			identifier: self::optional(data: $data, key: 'identifier'),
			registerSlug: self::optional(data: $data, key: 'registerSlug'),
			schemaSlug: self::optional(data: $data, key: 'schemaSlug'),
			pageId: self::optional(data: $data, key: 'pageId'),
			title: self::optional(data: $data, key: 'title'),
			icon: self::optional(data: $data, key: 'icon'),
			permission: self::optional(data: $data, key: 'permission'),
		);
	}//end fromArray()

	/**
	 * An optional string field of the cached array.
	 *
	 * @param array<string, mixed> $data The cached array.
	 * @param string               $key  The field.
	 *
	 * @return string|null
	 */
	private static function optional(array $data, string $key): ?string {
		if (isset($data[$key]) === false) {
			return null;
		}

		return (string)$data[$key];
	}//end optional()
}//end class
