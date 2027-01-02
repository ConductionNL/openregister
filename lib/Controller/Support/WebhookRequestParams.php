<?php

/**
 * What a webhooks request asks for: the log page, the log filters and the names of the sent fields.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\IRequest;

/**
 * Reads the paging, log filters and field names of a request to the webhooks controller.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */
final class WebhookRequestParams {

	/**
	 * Parameters of this request.
	 *
	 * @param IRequest $request The request.
	 */
	public function __construct(private readonly IRequest $request) {
	}//end __construct()

	/**
	 * The page of delivery logs the request asks for.
	 *
	 * @return ListQuery The limit (default 50) and offset (default 0).
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	public function page(): ListQuery {
		return new ListQuery(limit: (int)($this->request->getParam('limit') ?? 50), offset: (int)($this->request->getParam('offset') ?? 0));
	}//end page()

	/**
	 * Read the webhook, page and outcome filters of a log listing.
	 *
	 * A webhook id of null, '' or '0' lists every webhook; an outcome other
	 * than 'true', '1', 'false' or '0' lists both outcomes.
	 *
	 * @return WebhookLogQuery The query.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	public function logQuery(): WebhookLogQuery {
		$query     = new WebhookLogQuery();
		$webhookId = $this->request->getParam('webhook_id');
		if (in_array($webhookId, [null, '', '0'], true) === false) {
			$query->webhookId = (int)$webhookId;
		}

		$query->limit  = (int)($this->request->getParam('limit') ?? 50);
		$query->offset = (int)($this->request->getParam('offset') ?? 0);
		$success       = $this->request->getParam('success');
		if (in_array($success, ['true', '1', 'false', '0'], true) === true) {
			$query->success = $success === 'true' || $success === '1';
		}

		return $query;
	}//end logQuery()

	/**
	 * A log label naming the request's field names, never their values.
	 *
	 * A failed create or update logs which fields were sent so the failure can
	 * be diagnosed, without writing a signing secret or URL into the log.
	 *
	 * @param string $label The log label.
	 *
	 * @return string The label followed by the sent field names.
	 *
	 * @spec openspec/specs/apphost-settings-plane/spec.md#requirement-exception-to-http-translation-consumable
	 */
	public function withFieldNames(string $label): string {
		return $label . ' (fields: ' . implode(', ', array_keys($this->request->getParams())) . ')';
	}//end withFieldNames()
}//end class
