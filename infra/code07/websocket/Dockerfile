FROM node:24.15.0-alpine@sha256:d1b3b4da11eefd5941e7f0b9cf17783fc99d9c6fc34884a665f40a06dbdfc94f

WORKDIR /app
# Dùng lockfile để các máy cài cùng phiên bản thư viện WebSocket.
COPY package.json package-lock.json ./
RUN npm ci --omit=dev --ignore-scripts
COPY server.mjs smoke.mjs ./
USER node
EXPOSE 8081
CMD ["node", "server.mjs"]
