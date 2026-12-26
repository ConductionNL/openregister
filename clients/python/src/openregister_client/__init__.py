# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2
"""The official OpenRegister client for Python.

A small hand-written client over the fixed platform surface of design D-2 in
openspec/changes/api-client-libraries: the register and schema are arguments,
so one package serves every register. Library major N speaks contract N (D-3)
and sends ``API-Version: N`` on every call. Credentials stay with the caller (D-7).
"""

from __future__ import annotations

import re
import warnings
from collections.abc import Mapping
from typing import Any, Self
from urllib.parse import quote

import httpx

__all__ = [
    "CONTRACT_VERSION",
    "LIBRARY_VERSION",
    "ContractWithdrawn",
    "OpenRegisterClient",
    "OpenRegisterError",
    "UnsupportedContractVersion",
    "successor_from_link",
]

CONTRACT_VERSION = "1"
LIBRARY_VERSION = "1.0.0"

_deprecation_given = False


def reset_deprecation_notice() -> None:
    """Start a fresh process' worth of deprecation state (for tests)."""
    global _deprecation_given
    _deprecation_given = False


class OpenRegisterError(Exception):
    """Any answer that is not a success. Never carries the Authorization header."""

    def __init__(self, message: str, status: int, body: Any) -> None:
        super().__init__(message)
        self.status = status
        self.body = body


class ContractWithdrawn(OpenRegisterError):
    """The instance withdrew the contract this library speaks: a 410 naming its successor."""

    def __init__(self, successor_version: str | None, body: Any) -> None:
        message = f"OpenRegister withdrew API contract {CONTRACT_VERSION}"
        if successor_version is not None:
            message += f"; move to contract {successor_version}"
        super().__init__(message, 410, body)
        self.successor_version = successor_version


class UnsupportedContractVersion(Exception):
    """The instance does not serve the contract this library speaks."""

    def __init__(self, served: list[str]) -> None:
        super().__init__(
            f"OpenRegister does not serve API contract {CONTRACT_VERSION}; it serves {', '.join(served) or 'none'}"
        )
        self.served = served


def successor_from_link(link: str | None) -> str | None:
    """Read the successor version from a ``Link`` header with rel="successor-version"."""
    if link is None:
        return None
    for part in link.split(","):
        if re.search(r'rel="?successor-version"?', part) is None:
            continue
        match = re.search(r"versions/(\d+)", part)
        if match is not None:
            return match.group(1)
    return None


def _seg(value: str) -> str:
    return quote(str(value), safe="")


def _base(register: str, schema: str) -> str:
    return f"/api/objects/{_seg(register)}/{_seg(schema)}"


class _Objects:
    def __init__(self, client: OpenRegisterClient) -> None:
        self._c = client

    def list(self, register: str, schema: str, query: Mapping[str, Any] | None = None) -> Any:
        return self._c._call("GET", _base(register, schema), params=query)

    def get(self, register: str, schema: str, object_id: str) -> Any:
        return self._c._call("GET", f"{_base(register, schema)}/{_seg(object_id)}")

    def create(self, register: str, schema: str, data: Mapping[str, Any]) -> Any:
        return self._c._call("POST", _base(register, schema), json=data)

    def update(self, register: str, schema: str, object_id: str, data: Mapping[str, Any]) -> Any:
        return self._c._call("PUT", f"{_base(register, schema)}/{_seg(object_id)}", json=data)

    def patch(self, register: str, schema: str, object_id: str, data: Mapping[str, Any]) -> Any:
        return self._c._call("PATCH", f"{_base(register, schema)}/{_seg(object_id)}", json=data)

    def delete(self, register: str, schema: str, object_id: str) -> Any:
        return self._c._call("DELETE", f"{_base(register, schema)}/{_seg(object_id)}")

    def search(self, query: Mapping[str, Any] | None = None) -> Any:
        return self._c._call("GET", "/api/objects", params=query)


class _Files:
    def __init__(self, client: OpenRegisterClient) -> None:
        self._c = client

    def list(self, register: str, schema: str, object_id: str) -> Any:
        return self._c._call("GET", f"{_base(register, schema)}/{_seg(object_id)}/files")

    def upload(self, register: str, schema: str, object_id: str, content: bytes, name: str) -> Any:
        return self._c._call(
            "POST", f"{_base(register, schema)}/{_seg(object_id)}/files", files={"file": (name, content)}
        )

    def download(self, file_id: str | int) -> bytes:
        content: bytes = self._c._call("GET", f"/api/files/{_seg(str(file_id))}/download", binary=True)
        return content


class _Audit:
    """Read only: the audit log is never written through this library."""

    __slots__ = ("_c",)

    def __init__(self, client: OpenRegisterClient) -> None:
        self._c = client

    def for_object(self, register: str, schema: str, object_id: str) -> Any:
        return self._c._call("GET", f"{_base(register, schema)}/{_seg(object_id)}/audit-trails")


class OpenRegisterClient:
    """The OpenRegister client.

    Pass an app password (``user`` and ``password``) or a bearer ``token``.
    """

    def __init__(
        self,
        base_url: str,
        *,
        user: str | None = None,
        password: str | None = None,
        token: str | None = None,
        transport: httpx.BaseTransport | None = None,
    ) -> None:
        self._root = base_url.rstrip("/") + "/index.php/apps/openregister"
        headers = {
            "API-Version": CONTRACT_VERSION,
            "Accept": "application/json",
            "OCS-APIRequest": "true",
            "User-Agent": f"openregister-client-python/{LIBRARY_VERSION}",
        }
        if token is not None:
            headers["Authorization"] = f"Bearer {token}"
        auth = httpx.BasicAuth(user, password) if user is not None and password is not None else None
        self._http = httpx.Client(headers=headers, auth=auth, transport=transport)
        self._checked = False
        self.objects = _Objects(self)
        self.files = _Files(self)
        self.audit = _Audit(self)

    def versions(self) -> Any:
        return self._request("GET", "/api/versions")

    def capabilities(self) -> Any:
        return self._call("GET", "/api/capabilities")

    def graphql_url(self) -> str:
        return f"{self._root}/api/graphql"

    def close(self) -> None:
        self._http.close()

    def __enter__(self) -> Self:
        return self

    def __exit__(self, *exc: object) -> None:
        self.close()

    def _call(self, method: str, path: str, **kwargs: Any) -> Any:
        if self._checked is False:
            self._check_contract()
            self._checked = True
        return self._request(method, path, **kwargs)

    def _check_contract(self) -> None:
        answer = self._request("GET", "/api/versions")
        entries = answer if isinstance(answer, list) else (answer or {}).get("versions") if isinstance(answer, dict) else None
        if not isinstance(entries, list):
            return
        served = [str(e.get("version", "")) for e in entries if isinstance(e, dict)]
        ours = any(
            isinstance(e, dict) and str(e.get("version")) == CONTRACT_VERSION and e.get("status") in ("supported", "deprecated")
            for e in entries
        )
        if not ours:
            raise UnsupportedContractVersion(served)

    def _request(
        self, method: str, path: str, *, params: Mapping[str, Any] | None = None, json: Any = None,
        files: Any = None, binary: bool = False,
    ) -> Any:
        query = None if params is None else {k: v for k, v in params.items() if v is not None}
        response = self._http.request(method, self._root + path, params=query, json=json, files=files)
        self._notice_deprecation(response)
        if binary and response.is_success:
            return response.content
        try:
            body: Any = response.json() if response.content else None
        except ValueError:
            body = response.text
        if response.status_code == 410:
            successor = body.get("successorVersion") if isinstance(body, dict) else None
            raise ContractWithdrawn(None if successor is None else str(successor), body)
        if not response.is_success:
            raise OpenRegisterError(f"OpenRegister answered {response.status_code} on {method} {path}", response.status_code, body)
        return body

    def _notice_deprecation(self, response: httpx.Response) -> None:
        global _deprecation_given
        if _deprecation_given or response.headers.get("Deprecation") is None:
            return
        _deprecation_given = True
        sunset = response.headers.get("Sunset")
        successor = successor_from_link(response.headers.get("Link"))
        message = f"OpenRegister API contract {CONTRACT_VERSION} is deprecated"
        if sunset:
            message += f", sunset {sunset}"
        if successor:
            message += f"; move to contract {successor}"
        warnings.warn(message, DeprecationWarning, stacklevel=4)
