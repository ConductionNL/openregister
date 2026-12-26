/** Base class of every error the client raises. */
export class OpenRegisterError extends Error {
  readonly status?: number

  constructor(message: string, status?: number) {
    super(message)
    this.name = new.target.name
    this.status = status
  }
}

/** The server answered with a non-success status. */
export class ApiError extends OpenRegisterError {
  readonly body: unknown

  constructor(status: number, message: string, body: unknown) {
    super(message, status)
    this.body = body
  }
}

/** The instance does not serve this library's contract version. */
export class UnsupportedContractVersion extends OpenRegisterError {
  readonly contractVersion: string
  readonly served: string[]

  constructor(contractVersion: string, served: string[]) {
    super(`The instance does not serve contract ${contractVersion}; it serves: ${served.join(', ') || 'none'}`)
    this.contractVersion = contractVersion
    this.served = served
  }
}

/** The contract version was withdrawn (HTTP 410). */
export class ContractWithdrawn extends OpenRegisterError {
  readonly successorVersion?: string

  constructor(successorVersion?: string) {
    super(
      successorVersion
        ? `This contract version was withdrawn; move to version ${successorVersion}`
        : 'This contract version was withdrawn',
      410,
    )
    this.successorVersion = successorVersion
  }
}
