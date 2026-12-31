<?php

/**
 * Icon controller.
 *
 * Serves curated Material Design Icon glyphs as standalone SVG images so they
 * can be referenced by a real, same-origin URL — used by the unified search
 * provider to render a schema's icon (Nextcloud search renders a thumbnail only
 * from a URL, not from a data: URI or a bare icon-class name).
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\Core\MdiIconSvgInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\IRequest;

/**
 * Renders curated MDI glyphs as SVG images.
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */
class IconController extends Controller {
	/**
	 * Constructor for the IconController.
	 *
	 * @param IRequest $request The HTTP request object
	 * @param MdiIconSvgInterface $iconSvg Renders a curated MDI glyph to SVG
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly MdiIconSvgInterface $iconSvg,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Serve a curated Material Design Icon as an SVG image.
	 *
	 * Public, cacheable, and read-only: it returns nothing but static glyph
	 * geometry from a curated allow-list, so it is safe without authentication.
	 * Unknown icon names return 404 so the caller falls back to its own icon.
	 *
	 * Icons are fetched many-per-page, so the action carries no OpenRegister
	 * rate limit of its own (Nextcloud core's limits and brute-force
	 * protection still apply).
	 *
	 * @param string $name The MDI icon reference (e.g. "Dog", "mdi-dog").
	 *
	 * @return DataDisplayResponse The SVG image, or a 404 for an unknown icon.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[UserRateLimit(limit: 1200, period: 60)]
	#[AnonRateLimit(limit: 240, period: 60)]
	public function mdi(string $name): DataDisplayResponse {
		$svg = $this->iconSvg->svg(icon: $name);
		if ($svg === null) {
			return new DataDisplayResponse(data: '', statusCode: Http::STATUS_NOT_FOUND);
		}

		$response = new DataDisplayResponse(data: $svg, statusCode: Http::STATUS_OK, headers: ['Content-Type' => 'image/svg+xml']);
		// Glyph geometry is immutable for a given name — cache hard.
		$response->cacheFor(86400, false, true);

		return $response;
	}//end mdi()
}//end class
