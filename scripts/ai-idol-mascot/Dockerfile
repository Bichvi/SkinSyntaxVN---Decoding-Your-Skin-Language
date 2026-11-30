FROM node:22-bookworm-slim

RUN apt-get update \
    && apt-get install -y --no-install-recommends chromium ffmpeg fonts-liberation \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app
RUN npm install --no-audit --no-fund --ignore-scripts --save-exact playwright@1.62.1 \
    && npm cache clean --force \
    && install -d -o node -g node /app/.runtime/syna-render

COPY scripts/ai-idol-mascot/syna-render-server.cjs scripts/ai-idol-mascot/
COPY frontend/public/ai-idol-mascot-3d/ frontend/public/ai-idol-mascot-3d/

ENV SYNA_CHROMIUM_EXECUTABLE=/usr/bin/chromium
USER node
CMD ["node", "scripts/ai-idol-mascot/syna-render-server.cjs"]
