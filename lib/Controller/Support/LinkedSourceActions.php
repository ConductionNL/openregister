<?php

/**
 * OpenRegister linked source actions
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Closure;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The link steps the Tier-2 link controllers run on a resolved object, and the picker params they read.
 *
 * Every step is a closure for ObjectLinkActionsTrait::onLinkedObject(), which resolves the object first;
 * the step reads its params only then.
 *
 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
 */
final class LinkedSourceActions implements LinkedSourceActionsInterface {

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The HTTP request the steps read their params from.
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The optional `search` param of a picker, as a string.
	 *
	 * @return string|null The search, or null when absent.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	#[\Override]
	public function search(): ?string {
		return $this->optionalString(param: 'search');
	}//end search()

	/**
	 * The page of a free-text search: the query from `q`, else `search`, and the `limit` (default 25) and `offset`
	 * (default 0) params as given; the service clamps them.
	 *
	 * @return ListQuery The page.
	 *
	 * @spec openspec/specs/integration-xwiki/spec.md
	 */
	#[\Override]
	public function searchPage(): ListQuery {
		$query = ($this->optionalString(param: 'q') ?? $this->search());

		return new ListQuery(
			limit: (int)$this->request->getParam('limit', 25),
			offset: (int)$this->request->getParam('offset', 0),
			search: $query
		);
	}//end searchPage()

	/**
	 * An optional request param, as a string.
	 *
	 * @param string $param The param's name.
	 *
	 * @return string|null The value, or null when absent.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	#[\Override]
	public function optionalString(string $param): ?string {
		$value = $this->request->getParam($param);
		if ($value === null) {
			return null;
		}

		return (string)$value;
	}//end optionalString()

	/**
	 * A step that links the item a required numeric id param names: 400 without it, 201 with the link.
	 *
	 * @param string  $param The id param's name.
	 * @param Closure $link  Given the object and the id, links the item; returns the link.
	 *
	 * @return Closure The step.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	#[\Override]
	public function linkById(string $param, Closure $link): Closure {
		$request = $this->request;

		return static function (ObjectEntity $object) use ($request, $param, $link): JSONResponse {
			$itemId = (int)$request->getParam($param, 0);
			if ($itemId === 0) {
				return LinkedSourceResponses::required(param: $param);
			}

			return LinkedSourceResponses::created(link: $link($object, $itemId));
		};
	}//end linkById()

	/**
	 * A step that links with required text params, read and checked in order: 400 for the first blank one, else 201.
	 *
	 * @param string[] $params The text params' names.
	 * @param Closure  $link   Given the object and the texts (untrimmed), links the item; returns the link.
	 *
	 * @return Closure The step.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	#[\Override]
	public function linkByTexts(array $params, Closure $link): Closure {
		$request = $this->request;

		return static function (ObjectEntity $object) use ($request, $params, $link): JSONResponse {
			$texts = [];
			foreach ($params as $param) {
				$texts[] = (string)$request->getParam($param, '');
				if (trim(end($texts)) === '') {
					return LinkedSourceResponses::required(param: $param);
				}
			}

			return LinkedSourceResponses::created(link: $link($object, ...$texts));
		};
	}//end linkByTexts()

	/**
	 * A step that removes a link of the object.
	 *
	 * @param Closure $unlink Given the object's uuid, removes the link.
	 *
	 * @return Closure The step.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	#[\Override]
	public function unlink(Closure $unlink): Closure {
		return static function (ObjectEntity $object) use ($unlink): JSONResponse {
			$unlink($object->getUuid());

			return LinkedSourceResponses::unlinked();
		};
	}//end unlink()
}//end class
