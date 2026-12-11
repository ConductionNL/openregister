# Dockerfile for ByteDance Dolphin Document Parser
# This creates a REST API for Dolphin document parsing.
# For demos and local development only, not a production image.

FROM nvidia/cuda:13.5.0-runtime-ubuntu22.04@sha256:a69a11a11011db340c0c4572e7decb923f4bbbcd129f2b3cae878d48eeb4536a

ENV DEBIAN_FRONTEND=noninteractive
ENV PYTHONUNBUFFERED=1

# Install system dependencies
RUN apt-get update && apt-get install -y \
    python3.10 \
    python3-pip \
    git \
    curl \
    wget \
    libgl1-mesa-glx \
    libglib2.0-0 \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

# Clone Dolphin at a fixed commit; requirements.in names the same commit
ARG DOLPHIN_COMMIT=befa5dad986f86396b73cbd8c37e557b5770c902
RUN git clone https://github.com/bytedance/Dolphin.git /app/dolphin && \
    git -C /app/dolphin checkout --detach "${DOLPHIN_COMMIT}"

# Install Dolphin's and the API server's Python dependencies, hash-checked
WORKDIR /app/dolphin
COPY requirements.lock /app/requirements.lock
RUN pip3 install --no-cache-dir --require-hashes -r /app/requirements.lock
RUN apt-get update && apt-get install -y poppler-utils && rm -rf /var/lib/apt/lists/*

# Download the model at a fixed revision of its Hugging Face repository
ARG DOLPHIN_MODEL_REVISION=0fe42a93fa2a8f7b537606710ea45ad8b2b0f349
RUN python3 -c "import sys; from huggingface_hub import snapshot_download; \
    snapshot_download(repo_id='ByteDance/Dolphin-1.5', revision=sys.argv[1], local_dir='/app/models')" \
    "${DOLPHIN_MODEL_REVISION}"

# Copy API server
COPY api_server.py /app/api_server.py

WORKDIR /app

# Serve as an unprivileged user that cannot change the code or the model
RUN useradd --system --create-home --uid 10001 --user-group dolphin
USER dolphin

EXPOSE 5000

HEALTHCHECK --interval=30s --timeout=10s --start-period=120s --retries=3 \
    CMD curl -f http://localhost:5000/health || exit 1

CMD ["python3", "api_server.py"]

