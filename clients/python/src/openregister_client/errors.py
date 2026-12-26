"""Errors raised by the client."""

from __future__ import annotations

from typing import Any


class OpenRegisterError(Exception):
    """Base class of every error the client raises."""

    def __init__(self, message: str, status: int | None = None) -> None:
        super().__init__(message)
        self.status = status


class ApiError(OpenRegisterError):
    """The server answered with a non-success status."""

    def __init__(self, status: int, message: str, body: Any) -> None:
        super().__init__(message, status)
        self.body = body


class UnsupportedContractVersion(OpenRegisterError):
    """The instance does not serve this library's contract version."""

    def __init__(self, contract_version: str, served: list[str]) -> None:
        super().__init__(
            f"The instance does not serve contract {contract_version}; it serves: {', '.join(served) or 'none'}"
        )
        self.contract_version = contract_version
        self.served = served


class ContractWithdrawn(OpenRegisterError):
    """The contract version was withdrawn (HTTP 410)."""

    def __init__(self, successor_version: str | None = None) -> None:
        suffix = f"; move to version {successor_version}" if successor_version else ""
        super().__init__(f"This contract version was withdrawn{suffix}", 410)
        self.successor_version = successor_version
