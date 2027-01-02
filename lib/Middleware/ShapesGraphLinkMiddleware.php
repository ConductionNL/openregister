<?php

/**
 * OpenRegister Shapes Graph Link Middleware
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware;

use OCA\OpenRegister\Kernel\Contracts\Core\ShapesGraphAdvertisingControllerInterface;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;
use OCP\IRequest;
use OCP\IURLGenerator;
use Throwable;

/**
 * A successful object read, object list or schema context names the schema's
 * shapes document: `Link: <…/api/shapes/{register}/{schema}>; rel="http://www.w3.org/ns/shacl#shapesGraph"`.
 * A Link the response already carries is kept, the shapes link is appended.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */
class ShapesGraphLinkMiddleware extends Middleware {
	/**
	 * The relation type of the link.
	 */
	public const REL = 'http://www.w3.org/ns/shacl#shapesGraph';

	/**
	 * Constructor.
	 *
	 * @param IRequest      $request The request, for its register and schema parameters.
	 * @param IURLGenerator $urls    Builds the shapes URL.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly IURLGenerator $urls,
	) {
	}//end __construct()

	/**
	 * Add the shapes link to a successful response of an advertising action.
	 *
	 * @param mixed    $controller The controller.
	 * @param string   $methodName The action.
	 * @param Response $response   The response.
	 *
	 * @return Response The response.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	#[\Override]
	public function afterController($controller, $methodName, Response $response): Response {
		if (self::advertises(controller: $controller, methodName: (string) $methodName) === false || $response->getStatus() >= 300) {
			return $response;
		}

		$link = $this->shapesLink();
		if ($link === null) {
			return $response;
		}

		$existing = self::existingLink(response: $response);
		if ($existing !== '') {
			$link = $existing.', '.$link;
		}

		$response->addHeader('Link', $link);

		return $response;
	}//end afterController()

	/**
	 * The shapes link for the request's register and schema, or null when either is missing.
	 *
	 * @return string|null The Link header value.
	 */
	private function shapesLink(): ?string {
		$register = $this->request->getParam('register');
		$schema   = $this->request->getParam('schema');
		if (is_string($register) === false || $register === '' || is_string($schema) === false || $schema === '') {
			return null;
		}

		$url = $this->urls->linkToRoute('openregister.shapes.show', ['register' => $register, 'schema' => $schema]);

		return sprintf('<%s>; rel="%s"', $url, self::REL);
	}//end shapesLink()

	/**
	 * Whether the action is one that names the schema's shapes.
	 *
	 * @param mixed  $controller The controller.
	 * @param string $methodName The action.
	 *
	 * @return bool True for an action its controller names (objects#index, objects#show, contexts#schema).
	 */
	private static function advertises(mixed $controller, string $methodName): bool {
		if (($controller instanceof ShapesGraphAdvertisingControllerInterface) === false) {
			return false;
		}

		return in_array($methodName, $controller->shapesGraphActions(), true);
	}//end advertises()

	/**
	 * The Link header the response already carries, empty when none or unreadable.
	 *
	 * @param Response $response The response.
	 *
	 * @return string The header value.
	 */
	private static function existingLink(Response $response): string {
		try {
			$link = ($response->getHeaders()['Link'] ?? '');
		} catch (Throwable $e) {
			return '';
		}

		if (is_string($link) === false) {
			return '';
		}

		return $link;
	}//end existingLink()
}//end class
