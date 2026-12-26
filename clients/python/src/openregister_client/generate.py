"""Write pydantic models for one register from the instance's OpenAPI document."""

from __future__ import annotations

import base64
from pathlib import Path

import httpx

from .version import CONTRACT_VERSION


def generate_models(
    base_url: str, register: str, out: Path, *, username: str = "", password: str = "", token: str = ""
) -> None:
    url = f"{base_url.rstrip('/')}/index.php/apps/openregister/api/versions/{CONTRACT_VERSION}/oas"
    headers = (
        {"Authorization": f"Bearer {token}"}
        if token
        else {"Authorization": "Basic " + base64.b64encode(f"{username}:{password}".encode()).decode()}
    )
    response = httpx.get(url, params={"register": register}, headers=headers)
    response.raise_for_status()
    from datamodel_code_generator import InputFileType, generate

    generate(response.text, input_file_type=InputFileType.OpenAPI, output=out)
