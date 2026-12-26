/** Library version. Its major is the API contract version the client speaks. */
export const LIBRARY_VERSION = '1.0.0'

/** Contract version sent as `API-Version` on every request. */
export const CONTRACT_VERSION = LIBRARY_VERSION.split('.')[0]
