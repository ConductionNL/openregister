/**
 * Routes kept only so old links keep working: each one sends the visitor to
 * the page that replaced it.
 */

/**
 * `/integrations/:register/:schema/:objectId` was a standalone integrations
 * page. The integrations tab of the object detail page shows the same widget.
 *
 * @param {object} to The route being left.
 * @return {object} The object detail location for the same record.
 */
export function integrationsToObjectDetail(to) {
	const { register, schema, objectId } = to.params
	return { name: 'objectDetail', params: { register, schema, id: objectId } }
}

export const redirectRoutes = [
	{
		path: '/integrations/:register/:schema/:objectId',
		redirect: integrationsToObjectDetail,
	},
]
