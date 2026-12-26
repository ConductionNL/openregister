"""The Open Register client."""

from __future__ import annotations

import platform
import re
import warnings
from collections.abc import Mapping
from typing import Any, BinaryIO, Self

import httpx

from .errors import ApiError, ContractWithdrawn, UnsupportedContractVersion
from .version import CONTRACT_VERSION, LIBRARY_VERSION

Query = Mapping[str, str | int | float | bool | None]
_SUCCESSOR = re.compile(r'/(\d+)/oas>;\s*rel="successor-version"')


def _seg(value: object) -> str:
    return httpx.URL(f"/{value}").path.lstrip("/").replace("/", "%2F")


class OpenRegisterClient:
    """Client over a fixed platform surface; register and schema are arguments."""

    def __init__(
        self,
        base_url: str,
        *,
        username: str | None = None,
        password: str | None = None,
        token: str | None = None,
        transport: httpx.BaseTransport | None = None,
    ) -> None:
        if token is None and (username is None or password is None):
            raise ValueError("Give a token, or a username and an app password")
        self._root = f"{base_url.rstrip('/')}/index.php/apps/openregister/api"
        self._auth: httpx.Auth | None = None if token else httpx.BasicAuth(str(username), str(password))
        self._headers = {
            "API-Version": CONTRACT_VERSION,
            "Accept": "application/json",
            "User-Agent": f"openregister-client-python/{LIBRARY_VERSION} python/{platform.python_version()}",
        }
        if token:
            self._headers["Authorization"] = f"Bearer {token}"
        self._http = httpx.Client(transport=transport, auth=self._auth, headers=self._headers)
        self._contract_checked = False
        self._warned = False
        self.objects = Objects(self)
        self.files = Files(self)
        self.audit = Audit(self)

    def close(self) -> None:
        self._http.close()

    def __enter__(self) -> Self:
        return self

    def __exit__(self, *_: object) -> None:
        self.close()

    def versions(self) -> Any:
        """The contract versions the instance serves."""
        return self._send("GET", "/versions", check=False)

    def capabilities(self) -> Any:
        """What the instance can do."""
        return self._send("GET", "/capabilities")

    def graphql_url(self) -> str:
        """URL of the GraphQL endpoint; use any GraphQL client against it."""
        return f"{self._root}/graphql"

    def _send(
        self,
        method: str,
        path: str,
        *,
        query: Query | None = None,
        body: Any = None,
        files: Mapping[str, Any] | None = None,
        raw: bool = False,
        check: bool = True,
    ) -> Any:
        if check:
            self._check_contract()
        params = {k: v for k, v in (query or {}).items() if v is not None}
        response = self._http.request(
            method, f"{self._root}{path}", params=params or None, json=body, files=files
        )
        self._note_deprecation(response)
        if response.status_code == 410:
            successor = _json(response)
            value = successor.get("successorVersion") if isinstance(successor, dict) else None
            raise ContractWithdrawn(None if value is None else str(value))
        if not response.is_success:
            data = _json(response)
            detail = data.get("message") or data.get("error") if isinstance(data, dict) else None
            raise ApiError(
                response.status_code,
                f"{method} {path} failed with {response.status_code}" + (f": {detail}" if detail else ""),
                data,
            )
        if raw:
            return response.content
        if response.status_code == 204:
            return None
        return response.json()

    def _check_contract(self) -> None:
        if self._contract_checked:
            return
        data = self.versions()
        listed = data.get("versions", []) if isinstance(data, dict) else []
        served = [str(v["version"]) for v in listed if v.get("status") in ("supported", "deprecated")]
        if CONTRACT_VERSION not in served:
            raise UnsupportedContractVersion(CONTRACT_VERSION, served)
        self._contract_checked = True

    def _note_deprecation(self, response: httpx.Response) -> None:
        if self._warned or "Deprecation" not in response.headers:
            return
        self._warned = True
        parts = [f"Open Register contract {CONTRACT_VERSION} is deprecated"]
        if "Sunset" in response.headers:
            parts.append(f"sunset {response.headers['Sunset']}")
        match = _SUCCESSOR.search(response.headers.get("Link", ""))
        if match:
            parts.append(f"move to version {match.group(1)}")
        warnings.warn(", ".join(parts), DeprecationWarning, stacklevel=4)


def _json(response: httpx.Response) -> Any:
    try:
        return response.json()
    except ValueError:
        return None


class Objects:
    def __init__(self, client: OpenRegisterClient) -> None:
        self._c = client

    def list(self, register: str, schema: str, query: Query | None = None) -> Any:
        return self._c._send("GET", f"/objects/{_seg(register)}/{_seg(schema)}", query=query)

    def get(self, register: str, schema: str, id: str) -> Any:
        return self._c._send("GET", f"/objects/{_seg(register)}/{_seg(schema)}/{_seg(id)}")

    def create(self, register: str, schema: str, data: Mapping[str, Any]) -> Any:
        return self._c._send("POST", f"/objects/{_seg(register)}/{_seg(schema)}", body=data)

    def update(self, register: str, schema: str, id: str, data: Mapping[str, Any]) -> Any:
        return self._c._send("PUT", f"/objects/{_seg(register)}/{_seg(schema)}/{_seg(id)}", body=data)

    def patch(self, register: str, schema: str, id: str, data: Mapping[str, Any]) -> Any:
        return self._c._send("PATCH", f"/objects/{_seg(register)}/{_seg(schema)}/{_seg(id)}", body=data)

    def delete(self, register: str, schema: str, id: str) -> None:
        self._c._send("DELETE", f"/objects/{_seg(register)}/{_seg(schema)}/{_seg(id)}")

    def search(self, query: Query) -> Any:
        return self._c._send("GET", "/objects", query=query)


class Files:
    def __init__(self, client: OpenRegisterClient) -> None:
        self._c = client

    def list(self, register: str, schema: str, id: str) -> Any:
        return self._c._send("GET", f"/objects/{_seg(register)}/{_seg(schema)}/{_seg(id)}/files")

    def upload(self, register: str, schema: str, id: str, name: str, content: bytes | BinaryIO) -> Any:
        return self._c._send(
            "POST",
            f"/objects/{_seg(register)}/{_seg(schema)}/{_seg(id)}/files",
            files={"file": (name, content)},
        )

    def download(self, file_id: str | int) -> bytes:
        data: bytes = self._c._send("GET", f"/files/{_seg(file_id)}/download", raw=True)
        return data


class Audit:
    """Read-only: the audit log can be read and never written."""

    def __init__(self, client: OpenRegisterClient) -> None:
        self._c = client

    def for_object(self, register: str, schema: str, id: str, query: Query | None = None) -> Any:
        return self._c._send(
            "GET", f"/objects/{_seg(register)}/{_seg(schema)}/{_seg(id)}/audit-trails", query=query
        )
