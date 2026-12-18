# flow-code-runner: runs the authored JavaScript of an OpenRegister flow code step.
# isolated-vm is a native module, so it is built in a stage with a compiler and
# copied into a slim image that runs as the unprivileged node user, with no volumes.
FROM node:26-bookworm-slim@sha256:4a5807762790d6e489c993634938788d597859e636be4c5219f4f3690119ba2f AS build
RUN apt-get update \
	&& apt-get install -y --no-install-recommends python3 make g++ \
	&& rm -rf /var/lib/apt/lists/*
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --omit=dev

FROM node:26-bookworm-slim@sha256:4a5807762790d6e489c993634938788d597859e636be4c5219f4f3690119ba2f
WORKDIR /app
COPY --from=build /app/node_modules ./node_modules
COPY package.json ./
COPY lib ./lib
USER node
ENV APP_HOST=0.0.0.0 \
	APP_PORT=23000 \
	RUNNER_MAX_TIMEOUT_MS=30000 \
	RUNNER_MAX_MEMORY_MB=256
EXPOSE 23000
HEALTHCHECK --interval=30s --timeout=3s CMD node -e "fetch('http://127.0.0.1:'+process.env.APP_PORT+'/heartbeat').then(r=>process.exit(r.ok?0:1)).catch(()=>process.exit(1))"
CMD ["node", "--no-node-snapshot", "lib/server.js"]
