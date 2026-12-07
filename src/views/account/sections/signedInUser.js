import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * The read of the signed-in user still in flight, shared by the sections that
 * mount together on the account page; null once it has answered.
 *
 * @type {Promise<object>|null}
 */
let inFlight = null

/**
 * Ask the API who is signed in, with what the auth backend lets them change.
 *
 * The password, avatar and account sections each ask on mount, together: a
 * read already on its way answers all of them, so the page sends one. Once it
 * has answered the next call reads anew, so a change made since is seen.
 *
 * @spec openspec/specs/account-self-service/spec.md
 * @return {Promise<object>} The response; its data holds the user
 */
export function fetchSignedInUser() {
	if (inFlight === null) {
		inFlight = axios.get(generateUrl('/apps/openregister/api/v1/user/me'))
			.finally(() => {
				inFlight = null
			})
	}
	return inFlight
}
